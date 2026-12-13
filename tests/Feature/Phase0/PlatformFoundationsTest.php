<?php

use App\Models\User;
use App\Services\FxService;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

it('adds the SaaS columns to users and casts them', function () {
    expect(Schema::hasColumns('users', ['country', 'locale', 'last_seen_at', 'onboarding_completed_at', 'last_business_id', 'signup_source']))->toBeTrue()
        // staff vs client is deliberately NOT a column (see the migration docblock)
        ->and(Schema::hasColumn('users', 'account_type'))->toBeFalse();

    $user = User::factory()->create();
    $user->forceFill(['country' => 'ZW', 'locale' => 'en', 'last_seen_at' => now(), 'signup_source' => ['utm_source' => 'x']])->save();
    $user->refresh();

    expect($user->country)->toBe('ZW')
        ->and($user->last_seen_at)->toBeInstanceOf(DateTimeInterface::class)
        ->and($user->signup_source)->toBe(['utm_source' => 'x'])
        ->and($user->onboarding_completed_at)->toBeNull()
        ->and($user->last_business_id)->toBeNull();
});

it('registers the SaaS rate limiters', function (string $name) {
    expect(RateLimiter::limiter($name))->not->toBeNull();
})->with(['entries.write', 'imports', 'exports', 'coach', 'invitations']);

it('resolves the FX service from the container', function () {
    expect(app(FxService::class)->rate('USD', 'USD'))->toBe('1');
});

it('keeps the template demo modules off unless an environment opts in', function () {
    // phpunit.xml opts in so the kit's own tests stay valid; production defaults are false.
    $source = file_get_contents(config_path('modules.php'));

    expect($source)->toContain("env('MODULE_NOTES_DEFAULT_ENABLED', false)")
        ->and($source)->toContain("env('MODULE_TODOS_DEFAULT_ENABLED', false)");
});

it('defines the platform currencies and defaults', function () {
    expect(config('platform.default_currency'))->toBe('USD')
        ->and(config('platform.default_timezone'))->toBe('Africa/Harare')
        ->and(config('platform.currencies'))->toHaveKeys(['USD', 'ZWG', 'ZAR'])
        ->and(config('platform.max_amount_minor'))->toBe(10_000_000_000_000);
});
