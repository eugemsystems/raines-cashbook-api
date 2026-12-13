<?php

use App\Models\Attachment;
use App\Models\Book;
use App\Models\Entry;
use App\Models\User;
use App\Notifications\Auth\QueuedResetPassword;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function efSetup(): array
{
    Storage::fake('local');
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Files '.$user->id]);
    Sanctum::actingAs($user);
    $book = Book::query()->forBusiness($business)->firstOrFail();
    $api = "/api/v1/businesses/{$business->ulid}/books/{$book->ulid}";
    $entry = test()->postJson("{$api}/entries", ['type' => 'out', 'amount' => '10'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');

    return [$user, $business, $book, $api, "{$api}/entries/{$entry}/files"];
}

$png = fn (string $name = 'bill.png'): UploadedFile => UploadedFile::fake()->image($name, 20, 20);

it('attaches, lists, downloads and removes bills on an entry', function () use ($png) {
    [, $business, , $api, $files] = efSetup();

    $saved = $this->post($files, ['files' => [$png(), UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n%%EOF")]], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonCount(2, 'data')->json('data');

    $this->getJson("{$api}/entries")->assertJsonPath('data.0.files_count', 2);
    $this->get("{$files}/{$saved[0]['id']}")->assertOk()->assertHeader('content-disposition', 'attachment; filename=bill.png');

    $path = Attachment::query()->where('ulid', $saved[0]['id'])->value('path');
    $this->deleteJson("{$files}/{$saved[0]['id']}")->assertNoContent();
    Storage::disk('local')->assertMissing($path);
    $this->getJson($files)->assertJsonCount(1, 'data');

    // Someone from another business cannot reach them.
    $stranger = User::factory()->create();
    app(BusinessProvisioner::class)->create($stranger, ['name' => 'Other '.$stranger->id]);
    Sanctum::actingAs($stranger);
    $this->getJson($files)->assertNotFound();
    $this->getJson("{$files}/{$saved[1]['id']}")->assertNotFound();
});

it('refuses dangerous files and too many files', function () use ($png) {
    [, , , , $files] = efSetup();
    $send = fn (array $list) => $this->post($files, ['files' => $list], ['Accept' => 'application/json']);

    $send([UploadedFile::fake()->createWithContent('run.php', '<?php echo 1;')])->assertUnprocessable();
    // A real file, so its type is read from the content: a web page renamed to .pdf is refused.
    $path = tempnam(sys_get_temp_dir(), 'ef');
    file_put_contents($path, '<!DOCTYPE html><html><body><script></script></body></html>');
    $send([new UploadedFile($path, 'page.pdf', null, null, true)])->assertUnprocessable();
    $send([$png(), $png(), $png(), $png()])->assertCreated();
    $send([$png()])->assertStatus(422);
});

it('emails a reset link to whichever site asked for it', function () {
    Notification::fake();
    config(['platform.client_url' => 'https://shop.example.test']);
    $user = User::factory()->create();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email, 'site' => 'customer'])->assertOk();

    Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $n) use ($user): bool {
        return str_starts_with($n->toMail($user)->actionUrl, 'https://shop.example.test/reset-password?token=');
    });

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email, 'site' => 'https://evil.test'])->assertUnprocessable();
});
