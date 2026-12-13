<?php

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Providers\ModuleServiceProvider;
use App\Services\ModuleManager;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * A stand-in module registered at runtime, the same way a real one is added
 * to config/modules.php.
 */
function registerBillingModule(bool $defaultEnabled = false): void
{
    config(['modules.modules.billing' => [
        'label' => 'Billing',
        'description' => 'Invoices.',
        'provider' => stdClass::class,
        'default_enabled' => $defaultEnabled,
        'permissions' => ['Billing' => ['billing.invoices.view' => 'View invoices']],
    ]]);

    test()->seed(PermissionSeeder::class);
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

test('the core module always exists and is always on', function () {
    $modules = app(ModuleManager::class);

    expect($modules->isEnabled('core'))->toBeTrue()
        ->and($modules->enabledKeys())->toContain('core');

    $response = $this->actingAs($this->admin)->getJson('/api/v1/settings/system/modules')->assertOk();

    expect($response->json('data.0'))->toMatchArray(['key' => 'core', 'always_on' => true, 'enabled' => true]);
});

test('the core module cannot be disabled', function () {
    $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system/modules/core', ['enabled' => false])
        ->assertUnprocessable();

    expect(app(ModuleManager::class)->isEnabled('core'))->toBeTrue();
});

test('an unknown module is rejected', function () {
    $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system/modules/nope', ['enabled' => true])
        ->assertUnprocessable();
});

test('toggling a module persists and is recorded in the audit log', function () {
    registerBillingModule();
    expect(app(ModuleManager::class)->isEnabled('billing'))->toBeFalse();

    $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system/modules/billing', ['enabled' => true])
        ->assertOk()
        ->assertJsonPath('message', 'Enabled Billing.');

    expect(app(ModuleManager::class)->isEnabled('billing'))->toBeTrue()
        ->and(AuditLog::where('event', 'admin.module.enabled')->first()->properties['module'])->toBe('billing');

    $this->actingAs($this->admin)->putJson('/api/v1/settings/system/modules/billing', ['enabled' => false])->assertOk();

    expect(app(ModuleManager::class)->isEnabled('billing'))->toBeFalse()
        ->and(AuditLog::where('event', 'admin.module.disabled')->exists())->toBeTrue();
});

test('only someone with core.modules.manage can toggle modules', function () {
    $level1 = User::factory()->create();
    $level1->assignRole('level1');

    $this->actingAs($level1)->getJson('/api/v1/settings/system/modules')->assertForbidden();
    $this->actingAs($level1)->putJson('/api/v1/settings/system/modules/core', ['enabled' => true])->assertForbidden();
});

test('a disabled module\'s permissions are hidden and denied — even for super-admin', function () {
    registerBillingModule();

    $groups = $this->actingAs($this->admin)->getJson('/api/v1/admin/permissions')->json('data');
    expect($groups)->not->toHaveKey('Billing');
    expect(Gate::forUser($this->admin)->allows('billing.invoices.view'))->toBeFalse();
    expect($this->actingAs($this->admin)->getJson('/api/v1/user')->json('data.permissions'))->not->toContain('billing.invoices.view');

    app(ModuleManager::class)->setEnabled('billing', true);

    $groups = $this->actingAs($this->admin)->getJson('/api/v1/admin/permissions')->json('data');
    expect($groups)->toHaveKey('Billing');
    expect(Gate::forUser($this->admin->fresh())->allows('billing.invoices.view'))->toBeTrue();
    expect($this->actingAs($this->admin)->getJson('/api/v1/user')->json('data.permissions'))->toContain('billing.invoices.view');
});

test('role assignments for a module survive switching it off and on again', function () {
    registerBillingModule();
    app(ModuleManager::class)->setEnabled('billing', true);

    $role = Role::create(['name' => 'acct-clerk', 'guard_name' => 'web']);
    $role->givePermissionTo('billing.invoices.view');
    $user = User::factory()->create();
    $user->assignRole('acct-clerk');

    expect(Gate::forUser($user)->allows('billing.invoices.view'))->toBeTrue();

    app(ModuleManager::class)->setEnabled('billing', false);
    expect(Gate::forUser($user->fresh())->allows('billing.invoices.view'))->toBeFalse();

    app(ModuleManager::class)->setEnabled('billing', true);
    expect(Gate::forUser($user->fresh())->allows('billing.invoices.view'))->toBeTrue();
});

test('switching a module off does not affect core functionality', function () {
    registerBillingModule();
    app(ModuleManager::class)->setEnabled('billing', false);

    $this->actingAs($this->admin)->getJson('/api/v1/admin/users')->assertOk();
    $this->actingAs($this->admin)->getJson('/api/v1/settings/system')->assertOk();
    expect(Gate::forUser($this->admin)->allows('core.users.view'))->toBeTrue();
});

test('the module middleware 404s a module\'s routes while it is off', function () {
    registerBillingModule();
    Route::middleware(['api', 'auth:sanctum', 'module:billing'])->get('/api/v1/billing-probe', fn () => ['ok' => true]);

    $this->actingAs($this->admin)->getJson('/api/v1/billing-probe')->assertNotFound();

    app(ModuleManager::class)->setEnabled('billing', true);

    $this->actingAs($this->admin)->getJson('/api/v1/billing-probe')->assertOk();
});

test('a module\'s service provider is only registered while it is enabled', function () {
    config(['modules.modules.billing' => ['label' => 'Billing', 'provider' => stdClass::class, 'default_enabled' => false]]);

    $enabledProviders = new ReflectionMethod(ModuleServiceProvider::class, 'enabledProviders');
    $provider = new ModuleServiceProvider(app());

    expect($enabledProviders->invoke($provider))->not->toContain(stdClass::class);

    app(ModuleManager::class)->setEnabled('billing', true);

    expect($enabledProviders->invoke($provider))->toContain(stdClass::class);
});

test('the enabled module keys are shared with the frontend', function () {
    $this->actingAs($this->admin)->get('/dashboard')->assertInertia(fn ($page) => $page->where('modules', ['core', 'businesses', 'cashbooks', 'reports', 'imports', 'content', 'support', 'coach', 'recurring', 'reconciliation', 'insights', 'rules', 'ai-assist', 'inbox', 'payments', 'notes', 'todos', 'health', 'maintenance', 'backups', 'schedule-monitoring', 'monitoring', 'queue-monitoring', 'media']));
});
