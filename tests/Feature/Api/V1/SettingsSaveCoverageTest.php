<?php

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

/**
 * One case per registered setting: whatever the admin UI can edit must
 * actually persist, come back through the read endpoint, and (for secrets)
 * never be echoed. Guards against a setting being added to the registry but
 * silently not saving.
 */
function editableSettingDefinitions(): array
{
    // The app isn't booted yet when Pest resolves datasets, so config() and
    // base_path() aren't available — read the registry file directly.
    $definitions = (require __DIR__.'/../../../../config/settings.php')['definitions'];

    return collect($definitions)
        ->reject(fn (array $definition): bool => $definition['type'] === 'file')
        ->map(fn (array $definition, string $key): array => [$key, $definition])
        ->all();
}

function sampleValueFor(array $definition): mixed
{
    return match ($definition['type']) {
        'select' => $definition['options'][1] ?? $definition['options'][0],
        'number' => 42,
        'email' => 'ops@example.com',
        'boolean' => true,
        'password' => 'a-new-secret-value',
        default => 'sample-value',
    };
}

beforeEach(function () {
    Role::findOrCreate('super-admin');
    // 2FA confirmed so switching on global 2FA enforcement doesn't lock the
    // acting admin out of the very read-back the test does next.
    $this->admin = User::factory()->create(['two_factor_confirmed_at' => now(), 'two_factor_secret' => encrypt('secret')]);
    $this->admin->assignRole('super-admin');
});

test('every editable setting saves and reads back', function (string $key, array $definition) {
    $value = sampleValueFor($definition);

    $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system', Arr::undot([$key => $value]))
        ->assertOk();

    $stored = Setting::get($key);
    expect($stored)->toBe($definition['type'] === 'boolean' ? '1' : (string) $value);

    // Setting keys contain dots themselves, so index into the group rather
    // than using a dotted JSON path.
    $read = $this->actingAs($this->admin)->getJson('/api/v1/settings/system')->json('data.'.$definition['group'])[$key];

    expect($read['has_value'])->toBeTrue();
    expect($read['value'])->toBe($definition['secret'] ? null : $stored);
})->with(fn () => editableSettingDefinitions());

test('a boolean setting can be switched back off', function () {
    Setting::set('communications.slack_enabled', '1');

    $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system', ['communications' => ['slack_enabled' => false]])
        ->assertOk();

    expect(Setting::get('communications.slack_enabled'))->toBe('0');
});

test('saving is reflected immediately even when the settings cache was warm', function () {
    Setting::set('mail.host', 'old.example.com');
    Setting::allCached();
    expect(Cache::has(Setting::CACHE_KEY))->toBeTrue();

    $response = $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system', ['mail' => ['host' => 'new.example.com']])
        ->assertOk();

    // Setting keys contain dots themselves, so index the group directly
    // rather than using a dotted JSON path.
    expect($response->json('data.mail')['mail.host']['value'])->toBe('new.example.com');
});

test('an invalid value is rejected with a field error instead of silently dropped', function () {
    $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system', ['mail' => ['from_address' => 'not-an-email']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mail.from_address');

    expect(Setting::get('mail.from_address'))->toBeNull();
});

test('a blank secret keeps the stored secret', function () {
    Setting::set('mail.password', 'keep-me');

    $this->actingAs($this->admin)
        ->putJson('/api/v1/settings/system', ['mail' => ['password' => '']])
        ->assertOk();

    expect(Setting::get('mail.password'))->toBe('keep-me');
});
