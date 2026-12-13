<?php

use App\Models\Attachment;
use App\Models\Setting;
use App\Models\User;
use App\Services\ModuleManager;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('the media module is enabled by default', function () {
    expect(app(ModuleManager::class)->isEnabled('media'))->toBeTrue();
});

test('only someone with media.attachments.upload can upload a file', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->postJson('/api/v1/media', ['file' => UploadedFile::fake()->create('doc.pdf', 100)])
        ->assertForbidden();
});

test('an authorized user can upload a file, unattached to anything', function () {
    $file = UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf');

    $response = $this->actingAs($this->admin)->postJson('/api/v1/media', ['file' => $file])->assertCreated();

    expect($response->json('data.original_name'))->toBe('doc.pdf');

    $attachment = Attachment::first();
    Storage::disk('public')->assertExists($attachment->path);
});

test('an upload larger than the configured max size is rejected', function () {
    Setting::set('media.max_file_size_kb', '50');

    $file = UploadedFile::fake()->create('big.pdf', 100, 'application/pdf');

    $this->actingAs($this->admin)->postJson('/api/v1/media', ['file' => $file])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});

test('an upload of a disallowed type is rejected, wildcards included', function () {
    Setting::set('media.allowed_mime_types', 'image/*');

    $file = UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf');

    $this->actingAs($this->admin)->postJson('/api/v1/media', ['file' => $file])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    $image = UploadedFile::fake()->image('photo.jpg');

    $this->actingAs($this->admin)->postJson('/api/v1/media', ['file' => $image])->assertCreated();
});

test('only someone with media.library.view can browse the library', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->getJson('/api/v1/admin/media')->assertForbidden();
    $this->actingAs($this->admin)->getJson('/api/v1/admin/media')->assertOk();
});

test('only someone with media.attachments.delete can delete an attachment', function () {
    $attachment = Attachment::factory()->create();
    Storage::disk('public')->put($attachment->path, 'x');

    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->deleteJson("/api/v1/admin/media/{$attachment->ulid}")->assertForbidden();

    $this->actingAs($this->admin)->deleteJson("/api/v1/admin/media/{$attachment->ulid}")->assertOk();

    expect(Attachment::find($attachment->id))->toBeNull();
    Storage::disk('public')->assertMissing($attachment->path);
});

test('the media module\'s routes 404 while it is disabled', function () {
    app(ModuleManager::class)->setEnabled('media', false);

    $this->actingAs($this->admin)->getJson('/api/v1/admin/media')->assertNotFound();
});
