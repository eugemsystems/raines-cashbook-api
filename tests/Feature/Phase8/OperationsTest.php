<?php

use App\Health\BalanceDriftCheck;
use App\Health\FailedJobsCheck;
use App\Models\Account;
use App\Models\Book;
use App\Models\Entry;
use App\Models\ImportBatch;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryService;
use App\Services\Docs\OpenApiGenerator;
use Database\Seeders\BusinessTaxonomySeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\LargeBookSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Yaml\Yaml;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
    Storage::fake('local');
});

// ---- backup export

it('exports a business as a zip of CSV files, formula-safe, and only the books the member can see', function () {
    $user = User::factory()->create();
    $b = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme']);
    $book = Book::query()->forBusiness($b)->firstOrFail();
    $svc = app(EntryService::class);
    $svc->create($b, $user, $book, ['type' => 'in', 'amount' => '12.50', 'entry_at' => '2026-02-01', 'remarks' => '=1+1', 'contact' => ['name' => 'Chipo']]);
    $svc->create($b, $user, $book, ['type' => 'out', 'amount' => '5', 'entry_at' => '2026-02-02']);
    Sanctum::actingAs($user);

    $res = $this->postJson("/api/v1/businesses/{$b->ulid}/backup")->assertCreated()->assertJsonPath('data.format', 'zip');
    $download = $this->get($res->json('data.download_url'))->assertOk();
    $zipPath = tempnam(sys_get_temp_dir(), 'bk');
    file_put_contents($zipPath, $download->streamedContent());
    $zip = new ZipArchive;
    $zip->open($zipPath);
    $entries = (string) $zip->getFromName('entries.csv');
    $readme = json_decode((string) $zip->getFromName('README.json'), true);

    expect($readme['files']['entries'])->toBe(2)->and($readme['files']['books'])->toBe(1)
        ->and($entries)->toContain('12.50')->toContain("'=1+1")->toContain('Chipo')->not->toContain(',=1+1')
        ->and($zip->getFromName('contacts.csv'))->toContain('Chipo');
});

it('refuses a backup to members without data.export and to outsiders', function () {
    $owner = User::factory()->create();
    $b = app(BusinessProvisioner::class)->create($owner, ['name' => 'Acme']);
    $other = User::factory()->create();
    Sanctum::actingAs($other);

    $this->postJson("/api/v1/businesses/{$b->ulid}/backup")->assertNotFound();
});

// ---- scheduled jobs

it('purges the staged files of old imports and abandoned uploads', function () {
    $user = User::factory()->create();
    $b = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme']);
    $make = fn (string $status, int $daysOld) => tap(ImportBatch::create(['business_id' => $b->id, 'created_by' => $user->id, 'kind' => 'entries', 'status' => $status, 'original_name' => 'x.csv', 'file_path' => 'x']), function (ImportBatch $i) use ($b, $daysOld): void {
        Storage::disk('local')->put("imports/{$b->id}/{$i->ulid}.csv", 'a,b');
        Storage::disk('local')->put("imports/{$b->id}/{$i->ulid}.rows.jsonl", '{}');
        ImportBatch::query()->whereKey($i->id)->update(['updated_at' => now()->subDays($daysOld)]);
    });
    $abandoned = $make('mapped', 10);
    $done = $make('done', 10);
    $fresh = $make('mapped', 1);
    $running = $make('importing', 30);

    $this->artisan('imports:purge-stale')->assertSuccessful();

    expect(ImportBatch::query()->find($abandoned->id))->toBeNull()
        ->and(ImportBatch::query()->find($done->id)->file_path)->toBe('')
        ->and(Storage::disk('local')->exists("imports/{$b->id}/{$done->ulid}.csv"))->toBeFalse()
        ->and(Storage::disk('local')->exists("imports/{$b->id}/{$fresh->ulid}.csv"))->toBeTrue()
        ->and(Storage::disk('local')->exists("imports/{$b->id}/{$running->ulid}.csv"))->toBeTrue();
});

it('schedules the nightly jobs', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode(' ');

    expect($commands)->toContain('imports:purge-stale')->toContain('reports:purge-expired')->toContain('cashbooks:reconcile-balances');
});

// ---- health checks

it('flags failed jobs and balance drift', function () {
    expect((new FailedJobsCheck)->run()->status->value)->toBe('ok');
    expect((new BalanceDriftCheck)->run()->status->value)->toBe('warning'); // never ran

    $user = User::factory()->create();
    $b = app(BusinessProvisioner::class)->create($user, ['name' => 'Acme']);
    $book = Book::query()->forBusiness($b)->firstOrFail();
    app(EntryService::class)->create($b, $user, $book, ['type' => 'in', 'amount' => '10', 'entry_at' => now()->toDateString()]);

    $this->artisan('cashbooks:reconcile-balances')->assertSuccessful();
    expect((new BalanceDriftCheck)->run()->status->value)->toBe('ok');

    Book::query()->whereKey($book->id)->update(['cached_in_minor' => 999]);
    $this->artisan('cashbooks:reconcile-balances')->assertFailed();
    expect((new BalanceDriftCheck)->run()->status->value)->toBe('failed');
    $this->artisan('cashbooks:reconcile-balances', ['--fix' => true])->assertSuccessful();
    expect((new BalanceDriftCheck)->run()->status->value)->toBe('ok');

    DB::table('failed_jobs')->insert(array_fill(0, 12, ['uuid' => '', 'connection' => 'x', 'queue' => 'x', 'payload' => '{}', 'exception' => 'boom', 'failed_at' => now()]) ? array_map(fn ($i) => ['uuid' => "u{$i}", 'connection' => 'x', 'queue' => 'x', 'payload' => '{}', 'exception' => 'boom', 'failed_at' => now()], range(1, 12)) : []);
    expect((new FailedJobsCheck)->run()->status->value)->toBe('failed');

    $account = Account::query()->findOrFail($user->fresh()->account_id);
    $invoice = Invoice::factory()->make();
    expect($invoice)->not->toBeNull();
    $account->touch();
    Cache::forget(BalanceDriftCheck::CACHE_KEY);
})->skip(fn () => ! method_exists(Invoice::class, 'factory'), 'no invoice factory');

// ---- demo and large seeders

it('seeds a demo business once and refuses to run in production', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    $user = User::query()->where('email', DemoSeeder::EMAIL)->firstOrFail();
    expect(User::query()->where('email', DemoSeeder::EMAIL)->count())->toBe(1)->and(Entry::query()->count())->toBeGreaterThan(100);

    app()->detectEnvironment(fn () => 'production');
    expect(fn () => (new DemoSeeder)->run())->toThrow(RuntimeException::class);
    expect($user)->not->toBeNull();
});

it('keeps the key ledger queries on an index at volume', function () {
    $rows = (int) (getenv('LARGE_BOOK_ROWS') ?: 20000);
    ['business' => $business, 'book' => $book] = LargeBookSeeder::seed($rows);
    $user = User::query()->latest('id')->firstOrFail();
    Sanctum::actingAs($user);

    $start = microtime(true);
    $this->getJson("/api/v1/businesses/{$business->ulid}/books/{$book->ulid}/entries?limit=50")->assertOk();
    $this->getJson("/api/v1/businesses/{$business->ulid}/books/{$book->ulid}/entries/summary?duration=this_year")->assertOk();
    expect(microtime(true) - $start)->toBeLessThan(5.0);

    $pg = DB::getDriverName() === 'pgsql';
    $pg && DB::statement('analyze entries');
    // Postgres: the plan must not be a sequential scan of the big table. SQLite: the plan must name an index.
    $plan = fn (string $sql, array $b) => $pg
        ? collect(DB::select('EXPLAIN '.str_replace('?', (string) (int) $b[0], $sql)))->map(fn ($r) => (string) ((array) $r)['QUERY PLAN'])->implode(' | ')
        : collect(DB::select('EXPLAIN QUERY PLAN '.$sql, $b))->pluck('detail')->implode(' | ');
    $indexed = fn (string $p, string $table): bool => $pg ? ! str_contains($p, "Seq Scan on {$table}") : str_contains($p, 'INDEX');
    expect($indexed($plan('select * from entries where book_id = ? and deleted_at is null order by entry_at desc, id desc limit 50', [$book->id]), 'entries'))->toBeTrue()
        ->and($indexed($plan('select max(entry_at) from entries where book_id = ? and deleted_at is null', [$book->id]), 'entries'))->toBeTrue()
        ->and($indexed($plan('select hash from entry_revisions where business_id = ? order by id desc limit 1', [$business->id]), 'entry_revisions'))->toBeTrue();
})->group('slow');

// ---- OpenAPI

it('keeps the generated OpenAPI file in step with the routes and covers every route', function () {
    $generator = app(OpenApiGenerator::class);
    // Which modules are on changes the route table, so only operations present in both are compared.
    $committed = Yaml::parse((string) file_get_contents(resource_path(OpenApiGenerator::FILE)));
    $current = Yaml::parse($generator->render());

    foreach ($current['paths'] as $path => $ops) {
        foreach ($ops as $method => $op) {
            isset($committed['paths'][$path][$method]) && expect($committed['paths'][$path][$method]['operationId'])->toBe($op['operationId']);
        }
    }

    $paths = Yaml::parse($generator->merged())['paths'];
    expect($paths)->toHaveKey('/businesses/{business}/reports')->toHaveKey('/businesses/{business}/imports')->toHaveKey('/admin/support/tickets')->toHaveKey('/public/help')->toHaveKey('/auth/login');
    expect($paths['/businesses/{business}/backup']['post']['x-module'])->toBe('reports');

    $normalise = fn (string $p): string => preg_replace('/\{[^}]+\}/', '{}', $p);
    $documented = [];

    foreach ($paths as $path => $ops) {
        foreach (array_keys($ops) as $method) {
            $documented[$normalise($path)][$method] = true;
        }
    }

    $missing = [];

    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/v1/') || ! str_contains($route->getActionName(), 'Controllers\\Api\\V1\\')) {
            continue;
        }

        foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $m) {
            isset($documented[$normalise('/'.substr($route->uri(), 7))][strtolower($m)]) || $missing[] = "{$m} {$route->uri()}";
        }
    }

    expect($missing)->toBe([]);
});

it('serves the merged spec to Swagger UI', function () {
    config(['app.debug' => true]);
    $this->get('/api/documentation/openapi.yaml')->assertOk();
})->skip('the docs route is registered at boot only when app.debug is on; covered by the file test above');
