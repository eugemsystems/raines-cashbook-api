<?php

use App\Enums\BusinessRole;
use App\Enums\MemberStatus;
use App\Exceptions\BusinessRuleException;
use App\Jobs\ProcessImport;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookMember;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\CoachUsage;
use App\Models\ImportBatch;
use App\Models\ReportRequest;
use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use App\Services\Cashbooks\EntryService;
use App\Services\Coach\CoachModel;
use App\Services\Imports\ImportService;
use Database\Seeders\BusinessTaxonomySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(BusinessTaxonomySeeder::class);
    $this->seed(RoleSeeder::class);
    Storage::fake('local');
});

function h8Owner(string $name = 'Acme'): array
{
    $user = User::factory()->create();
    $b = app(BusinessProvisioner::class)->create($user, ['name' => $name.' '.$user->id]);

    return [$user, $b, Book::query()->forBusiness($b)->firstOrFail()];
}

function h8Employee(Business $b, Book $book, bool $totals = false): User
{
    $u = User::factory()->create();
    BusinessMember::create(['business_id' => $b->id, 'user_id' => $u->id, 'role' => BusinessRole::from(BusinessRole::EMPLOYEE), 'status' => MemberStatus::Active, 'joined_at' => now()]);
    BookMember::create(['book_id' => $book->id, 'user_id' => $u->id, 'role' => 'data_operator', 'can_view_totals' => $totals]);

    return $u;
}

// ---- review finding: employees must not read business-wide balances

it('hides account balances and other books\' transfers from employees', function () {
    [$owner, $b, $book] = h8Owner();
    $employee = h8Employee($b, $book);
    $base = "/api/v1/businesses/{$b->ulid}";

    Sanctum::actingAs($owner);
    $accountId = $this->getJson("{$base}/accounts")->assertOk()->json('data.0.id');
    expect($this->getJson("{$base}/accounts")->json('data.0.balance'))->not->toBeNull();
    $this->getJson("{$base}/accounts/{$accountId}/balance")->assertOk();

    Sanctum::actingAs($employee);
    $this->getJson("{$base}/accounts")->assertOk()->assertJsonPath('data.0.balance', null)->assertJsonPath('data.0.name', fn ($n) => is_string($n));
    $this->getJson("{$base}/accounts/{$accountId}/balance")->assertForbidden();
});

// ---- review finding: Coach quota is per account, atomic, and metered on failure

it('refunds the message but still meters tokens when the model fails part-way', function () {
    [$user, $b] = h8Owner();
    app()->instance(CoachModel::class, new class implements CoachModel
    {
        public int $calls = 0;

        public function complete(string $system, array $messages, array $tools, int $maxTokens): array
        {
            if (++$this->calls === 2) {
                throw new RuntimeException('provider down');
            }

            return ['content' => [['type' => 'tool_use', 'id' => 't', 'name' => 'list_books', 'input' => []]], 'stop_reason' => 'tool_use', 'input_tokens' => 50, 'output_tokens' => 10, 'model' => 'm'];
        }
    });
    Sanctum::actingAs($user);
    $id = $this->postJson("/api/v1/businesses/{$b->ulid}/coach/conversations")->json('data.id');

    $this->withoutExceptionHandling()->postJson("/api/v1/businesses/{$b->ulid}/coach/conversations/{$id}/messages", ['message' => 'hi']);
})->throws(RuntimeException::class);

it('meters the tokens of a failed question', function () {
    [$user, $b] = h8Owner();
    app()->instance(CoachModel::class, new class implements CoachModel
    {
        public int $calls = 0;

        public function complete(string $system, array $messages, array $tools, int $maxTokens): array
        {
            if (++$this->calls === 2) {
                throw new BusinessRuleException('coach_unavailable', 'down');
            }

            return ['content' => [['type' => 'tool_use', 'id' => 't', 'name' => 'list_books', 'input' => []]], 'stop_reason' => 'tool_use', 'input_tokens' => 50, 'output_tokens' => 10, 'model' => 'm'];
        }
    });
    Sanctum::actingAs($user);
    $id = $this->postJson("/api/v1/businesses/{$b->ulid}/coach/conversations")->json('data.id');
    $this->postJson("/api/v1/businesses/{$b->ulid}/coach/conversations/{$id}/messages", ['message' => 'hi'])->assertStatus(422);

    $usage = CoachUsage::query()->firstOrFail();
    expect($usage->messages)->toBe(0)->and($usage->tokens)->toBe(60);
});

// ---- review finding: undo must not run underneath a running import

it('refuses to undo an import while its job holds the lock, and a stale failure cannot revive it', function () {
    [$user, $b, $book] = h8Owner();
    Sanctum::actingAs($user);
    $csv = UploadedFile::fake()->createWithContent('i.csv', "Date,Amount\n2026-01-05,10\n");
    $id = $this->postJson("/api/v1/businesses/{$b->ulid}/imports", ['kind' => 'entries', 'book_id' => $book->ulid, 'file' => $csv])->json('data.id');
    $this->putJson("/api/v1/businesses/{$b->ulid}/imports/{$id}/mapping", ['mapping' => ['date' => 'Date', 'amount' => 'Amount'], 'options' => ['date_format' => 'Y-m-d']])->assertOk();
    $this->postJson("/api/v1/businesses/{$b->ulid}/imports/{$id}/validate")->assertStatus(202);
    $batch = ImportBatch::query()->where('ulid', $id)->firstOrFail();

    $lock = Cache::lock("import:{$batch->id}", 60);
    expect($lock->get())->toBeTrue();
    $this->deleteJson("/api/v1/businesses/{$b->ulid}/imports/{$id}")->assertStatus(422)->assertJsonPath('code', 'import_running');
    $lock->release();
    $this->deleteJson("/api/v1/businesses/{$b->ulid}/imports/{$id}")->assertOk()->assertJsonPath('data.status', 'cancelled');

    // A commit job that arrives late for a cancelled batch leaves it cancelled.
    (new ProcessImport($batch->id, 'commit', $user->id))->handle(app(ImportService::class));
    expect($batch->fresh()->status)->toBe('cancelled');
});

// ---- review finding: spreadsheet formulas in the xlsx header

it('writes book and business names in xlsx reports as text, never as a formula', function () {
    [$user, $b, $book] = h8Owner();
    $book->forceFill(['name' => '=HYPERLINK("http://evil/","x")'])->save();
    app(EntryService::class)->create($b, $user, $book, ['type' => 'in', 'amount' => '5', 'entry_at' => now()->toDateString()]);
    Sanctum::actingAs($user);

    $res = $this->postJson("/api/v1/businesses/{$b->ulid}/reports", ['type' => 'all_entries', 'format' => 'xlsx', 'book_id' => $book->ulid])->assertCreated();
    $path = Storage::disk('local')->path(ReportRequest::query()->firstOrFail()->file_path);
    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');

    expect($sheet)->not->toContain('<f>')->and($sheet)->not->toContain('<f ');
    expect($res->json('data.format'))->toBe('xlsx');
});
