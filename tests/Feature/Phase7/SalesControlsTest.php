<?php

use App\Models\User;
use App\Services\Businesses\BusinessProvisioner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function scSetup(): array
{
    Storage::fake('local');
    $user = User::factory()->create();
    $business = app(BusinessProvisioner::class)->create($user, ['name' => 'Controls '.$user->id]);
    Sanctum::actingAs($user);
    $api = "/api/v1/businesses/{$business->ulid}";
    $contact = test()->postJson("{$api}/contacts", ['name' => 'Nyasha'])->assertCreated()->json('data.id');
    $send = fn (string $kind = 'invoice') => test()->postJson("{$api}/sales", [
        'kind' => $kind, 'contact_id' => $contact, 'issue_date' => now()->toDateString(), 'items' => [['description' => 'Paint', 'quantity' => '1', 'unit_price' => '20']],
    ], ['Idempotency-Key' => (string) Str::uuid()]);

    return [$business, $api, $send];
}

it('switches a customer link off, back on, and replaces it', function () {
    [, $api, $send] = scSetup();
    $doc = $send()->assertCreated()->json('data');
    $public = fn (string $token) => $this->getJson("/api/v1/public/documents/{$token}");
    $link = fn (string $action) => $this->postJson("{$api}/sales/{$doc['id']}/link", ['action' => $action])->assertOk();

    $link('off')->assertJsonPath('data.share_enabled', false);
    $public($doc['share_token'])->assertNotFound();
    $this->get("/api/v1/public/documents/{$doc['share_token']}/pdf")->assertNotFound();
    // The owner can still print it.
    $this->get("{$api}/sales/{$doc['id']}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');

    $link('on');
    $public($doc['share_token'])->assertOk();

    $fresh = $link('new')->json('data.share_token');
    expect($fresh)->not->toBe($doc['share_token']);
    $public($doc['share_token'])->assertNotFound();
    $public($fresh)->assertOk();
});

it('puts the business logo on documents as a small picture of its own', function () {
    [, $api, $send] = scSetup();
    $token = $send()->json('data.share_token');

    $this->post("{$api}/logo", ['logo' => UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;')], ['Accept' => 'application/json'])->assertUnprocessable();
    $logo = $this->post("{$api}/logo", ['logo' => UploadedFile::fake()->image('logo.jpg', 1200, 400)], ['Accept' => 'application/json'])->assertOk()->json('data.logo');
    expect($logo)->toStartWith('data:image/png;base64,');
    [$width, $height] = getimagesizefromstring((string) base64_decode(Str::after($logo, ',')));
    expect([$width, $height])->toBe([480, 160]);

    $this->getJson("/api/v1/public/documents/{$token}")->assertJsonPath('data.business.logo', $logo);
    $this->get("/api/v1/public/documents/{$token}/pdf")->assertOk();

    $this->deleteJson("{$api}/logo")->assertOk()->assertJsonPath('data.logo', null);
    expect(Storage::disk('local')->allFiles('logos'))->toBe([]);
});

