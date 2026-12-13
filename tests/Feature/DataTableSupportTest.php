<?php

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\UserStatus;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => null]);
    $this->admin->assignRole('super-admin');
});

test('tables default to 25 rows per page and the sizes are shared with the frontend', function () {
    $this->actingAs($this->admin)->get('/dashboard')
        ->assertInertia(fn ($page) => $page
            ->where('tableDefaults.pageSize', 25)
            ->where('tableDefaults.pageSizes', [10, 25, 50, 100]));
});

test('the default rows-per-page setting saves and is shared with every page', function () {
    $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system', ['tables' => ['default_page_size' => '50']])
        ->assertOk();

    $this->actingAs($this->admin)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('tableDefaults.pageSize', 50));
});

test('a page size that is not on the allowed list is rejected', function () {
    $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system', ['tables' => ['default_page_size' => '7']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tables.default_page_size');

    expect(Setting::get('tables.default_page_size'))->toBeNull();
});

test('a stored size that is no longer allowed falls back to 25', function () {
    Setting::set('tables.default_page_size', '7');

    $this->actingAs($this->admin)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('tableDefaults.pageSize', 25));
});

test('the users list can be filtered by status and role and paged with per_page', function () {
    User::factory()->count(3)->create(['status' => UserStatus::Suspended]);
    User::factory()->count(2)->create(['status' => UserStatus::Active])->each->assignRole('level2');

    $suspended = $this->actingAs($this->admin)->getJson('/api/v1/admin/users?status=suspended')->assertOk();
    expect($suspended->json('data'))->toHaveCount(3);

    $level2 = $this->actingAs($this->admin)->getJson('/api/v1/admin/users?role=level2')->assertOk();
    expect($level2->json('data'))->toHaveCount(2);

    $paged = $this->actingAs($this->admin)->getJson('/api/v1/admin/users?per_page=2&page=2')->assertOk();
    expect($paged->json('data'))->toHaveCount(2)
        ->and($paged->json('meta.total'))->toBe(6);
});

test('the audit log can be searched across event, people and ip', function () {
    AuditLog::create(['event' => 'admin.user.suspended', 'causer_name' => 'Alice Admin', 'causer_email' => 'alice@example.com', 'ip_address' => '203.0.113.9']);
    AuditLog::create(['event' => 'admin.role.created', 'causer_name' => 'Bob Builder', 'causer_email' => 'bob@example.com', 'ip_address' => '198.51.100.1']);

    $byEvent = $this->actingAs($this->admin)->getJson('/api/v1/admin/audit-log?search=suspended')->json('data');
    expect($byEvent)->toHaveCount(1)->and($byEvent[0]['event'])->toBe('admin.user.suspended');

    expect($this->actingAs($this->admin)->getJson('/api/v1/admin/audit-log?search=Bob')->json('data'))->toHaveCount(1);
    expect($this->actingAs($this->admin)->getJson('/api/v1/admin/audit-log?search=198.51')->json('data'))->toHaveCount(1);
});
