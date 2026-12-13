<?php

use App\Models\AuditLog;
use App\Models\SiteScript;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function ssStaff(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function ssAdmin(User $as, string $method, string $uri, array $body = [], bool $confirmed = true): TestResponse
{
    $session = $confirmed ? ['auth.password_confirmed_at' => now()->unix()] : [];

    return test()->actingAs($as)->withSession($session)->json($method, $uri, $body, ['Referer' => 'http://localhost']);
}

it('adds pasted code to the website, and takes it away when switched off or deleted', function () {
    $admin = ssStaff('super-admin');
    $code = '<script src="https://chat.example.test/widget.js" data-id="abc" async></script>';

    $this->getJson('/api/v1/site-scripts')->assertOk()->assertJsonCount(0, 'data');

    ssAdmin($admin, 'POST', '/api/v1/admin/site-scripts', ['name' => 'Chat'])->assertUnprocessable()->assertJsonValidationErrors(['code']);
    ssAdmin($admin, 'POST', '/api/v1/admin/site-scripts', ['name' => 'Chat', 'code' => $code, 'pages' => 'nowhere'])->assertUnprocessable()->assertJsonValidationErrors(['pages']);

    $id = ssAdmin($admin, 'POST', '/api/v1/admin/site-scripts', ['name' => 'Chat', 'code' => $code])
        ->assertCreated()->assertJsonPath('data.pages', 'home')->assertJsonPath('data.needs_consent', true)->json('data.id');

    // the website gets the code exactly as pasted, with where and when to load it, but not who changed it
    $public = $this->getJson('/api/v1/site-scripts')->assertOk();
    expect($public->json('data'))->toHaveCount(1)
        ->and($public->json('data.0'))->toBe(['id' => $id, 'code' => $code, 'placement' => 'body', 'pages' => 'home', 'needs_consent' => true]);

    ssAdmin($admin, 'PATCH', "/api/v1/admin/site-scripts/{$id}", ['is_enabled' => false])->assertOk();
    $this->getJson('/api/v1/site-scripts')->assertJsonCount(0, 'data');

    ssAdmin($admin, 'PATCH', "/api/v1/admin/site-scripts/{$id}", ['is_enabled' => true, 'pages' => 'website'])->assertOk()->assertJsonPath('data.updated_by', $admin->name);
    expect($this->getJson('/api/v1/site-scripts')->json('data.0.pages'))->toBe('website');

    ssAdmin($admin, 'DELETE', "/api/v1/admin/site-scripts/{$id}")->assertNoContent();
    expect(SiteScript::query()->count())->toBe(0);

    // every change is in the audit log, with a fingerprint of the code that ran
    expect(AuditLog::query()->where('event', 'like', 'site.script.%')->orderBy('id')->pluck('event')->all())
        ->toBe(['site.script.created', 'site.script.updated', 'site.script.updated', 'site.script.deleted']);
});

it('keeps the scripts to staff trusted with them, and asks for a fresh password to save one', function () {
    $admin = ssStaff('super-admin');
    $body = ['name' => 'Chat', 'code' => '<script>console.log(1)</script>'];

    // a stale password confirmation is refused, so a left-open admin tab cannot be used to plant code
    ssAdmin($admin, 'POST', '/api/v1/admin/site-scripts', $body, confirmed: false)->assertStatus(423);

    $id = ssAdmin($admin, 'POST', '/api/v1/admin/site-scripts', $body)->assertCreated()->json('data.id');

    foreach (['support', 'finance', 'level1'] as $role) {
        $staff = ssStaff($role);
        ssAdmin($staff, 'GET', '/api/v1/admin/site-scripts')->assertForbidden();
        ssAdmin($staff, 'POST', '/api/v1/admin/site-scripts', $body)->assertForbidden();
        ssAdmin($staff, 'PATCH', "/api/v1/admin/site-scripts/{$id}", ['code' => '<script>steal()</script>'])->assertForbidden();
        $this->actingAs($staff)->get('/admin/site-scripts')->assertForbidden();
    }

    expect(SiteScript::query()->sole()->code)->toBe('<script>console.log(1)</script>');
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->unix()])->get('/admin/site-scripts')->assertOk();
});
