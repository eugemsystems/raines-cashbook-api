<?php

namespace App\Services;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Single source of truth for the DB-backed system settings (build plan,
 * Section 9): branding, mail, and the OAuth/reCAPTCHA credentials that
 * used to live only in .env. SettingsServiceProvider is what makes a
 * saved value actually take effect; this service is only the CRUD side.
 */
class SettingsService
{
    /**
     * The keys whose value is a stored file path rather than plain text —
     * uploaded/deleted through their own dedicated endpoints, resolved to a
     * public URL wherever they're read, and skipped by updateSettings().
     *
     * @var list<string>
     */
    private const IMAGE_KEYS = [
        'branding.logo_path',
        'branding.logo_dark_path',
        'branding.favicon_path',
    ];

    /**
     * The theme layouts an admin can assign as a role's default.
     *
     * @var list<string>
     */
    public const LAYOUTS = ['sideblock', 'main-layout'];

    private const DEFAULT_LAYOUT = 'sideblock';

    public function __construct(private readonly AuditLogService $auditLog) {}

    /**
     * The subset of settings safe to expose without authentication — the
     * guest auth pages need the logo and the reCAPTCHA site key (which is
     * meant to be embedded in public frontend JS; it's not a secret).
     *
     * @return array<string, string|null>
     */
    public function publicSettings(): array
    {
        $values = Setting::allCached();

        return [
            // APP_NAME from .env: the customer website shows it, for example in its footer.
            'app_name' => config('app.name'),
            'logo_url' => $this->assetUrl($values->get('branding.logo_path')),
            'logo_dark_url' => $this->assetUrl($values->get('branding.logo_dark_path')),
            'favicon_url' => $this->assetUrl($values->get('branding.favicon_path')),
            // From config, not the table alone: a key set in .env (RECAPTCHA_SITE_KEY) must reach the sign-in pages too,
            // or the API asks for a token that no page can send. Saved settings are already applied over config at boot.
            'recaptcha_site_key' => config('services.recaptcha.site_key') ?: $values->get('services.recaptcha.site_key'),
        ];
    }

    /**
     * Every definition, grouped, for the admin settings screen. A secret's
     * real value never comes back — only whether one is currently set —
     * so a saved credential can't leak back out through this endpoint.
     *
     * @return array<string, array<string, array{label: string, type: string, secret: bool, value: string|null, has_value: bool, options?: list<string>}>>
     */
    public function systemSettings(?User $for = null): array
    {
        $values = Setting::allCached();
        $groups = [];

        foreach (config('settings.definitions') as $key => $definition) {
            if ($for !== null && ! $this->mayManageGroup($for, $definition['group'])) {
                continue;
            }

            $rawValue = in_array($key, self::IMAGE_KEYS, true)
                ? $this->assetUrl($values->get($key))
                : $values->get($key);

            $groups[$definition['group']][$key] = [
                'label' => $definition['label'],
                'type' => $definition['type'],
                'secret' => $definition['secret'],
                'value' => $definition['secret'] ? null : $rawValue,
                'has_value' => filled($values->get($key)),
                ...(isset($definition['options']) ? ['options' => $definition['options']] : []),
            ];
        }

        return $groups;
    }

    public function mayManageGroup(User $user, string $group): bool
    {
        $permission = config('settings.group_permissions')[$group] ?? null;

        return $permission !== null && $user->can($permission);
    }

    /**
     * Refuses (403) an update that touches any group the user's permissions
     * don't cover — checked for the whole request before anything is saved,
     * so a partly-allowed request changes nothing.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws AuthorizationException
     */
    public function assertMayUpdate(array $input, User $user): void
    {
        $definitions = config('settings.definitions');

        foreach (array_keys(Arr::dot($input)) as $key) {
            $group = $definitions[$key]['group'] ?? null;

            if ($group !== null && ! $this->mayManageGroup($user, $group)) {
                throw new AuthorizationException("You don't have permission to change the {$group} settings.");
            }
        }
    }

    /**
     * Update settings, one key at a time. A key that's missing or blank in
     * $input is left untouched — this is how a secret field can be saved
     * once and never re-entered on every subsequent edit.
     *
     * $input is nested (e.g. `['mail' => ['host' => '...']]`) — that's the
     * shape Laravel's validator produces for dotted rule keys like
     * `mail.host` (see UpdateSettingsRequest) — so it's flattened back to
     * the flat `mail.host` keys settings are actually stored under.
     *
     * Every changed key is audit-logged individually — a secret's value is
     * never included (only that it changed), matching the "a saved secret
     * never leaks back out" rule the read side already follows.
     *
     * @param  array<string, mixed>  $input
     */
    public function updateSettings(array $input, ?User $admin = null): void
    {
        $definitions = config('settings.definitions');
        $values = Setting::allCached();

        foreach (Arr::dot($input) as $key => $value) {
            if (! isset($definitions[$key]) || in_array($key, self::IMAGE_KEYS, true)) {
                continue;
            }

            $definition = $definitions[$key];

            // A blank value clears a plain setting (the admin UI only ever sends
            // fields the admin actually edited). A blank secret is ignored instead —
            // its stored value is never sent back, so blank there means "keep it".
            if ($value === null || $value === '') {
                if ($definition['secret'] || ! filled($values->get($key))) {
                    continue;
                }

                Setting::set($key, null);

                $this->auditLog->record('admin.settings.updated', $admin, null, [
                    'key' => $key,
                    'from' => $values->get($key),
                    'to' => null,
                ]);

                continue;
            }

            // Normalize to '1'/'0' before comparing/storing — otherwise
            // `(string) false === ''` would make a false-to-false no-op
            // save look like a change against a stored '0'.
            if ($definition['type'] === 'boolean') {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
            }

            $previous = $values->get($key);

            if ((string) $previous === (string) $value) {
                continue;
            }

            Setting::set($key, $value);

            $this->auditLog->record('admin.settings.updated', $admin, null, [
                'key' => $key,
                'from' => $definition['secret'] ? '(hidden)' : $previous,
                'to' => $definition['secret'] ? '(hidden)' : $value,
            ]);
        }
    }

    public function updateLogo(UploadedFile $file): string
    {
        return $this->updateImage('branding.logo_path', $file);
    }

    public function resetLogo(): void
    {
        $this->resetImage('branding.logo_path');
    }

    public function updateDarkLogo(UploadedFile $file): string
    {
        return $this->updateImage('branding.logo_dark_path', $file);
    }

    public function resetDarkLogo(): void
    {
        $this->resetImage('branding.logo_dark_path');
    }

    public function updateFavicon(UploadedFile $file): string
    {
        return $this->updateImage('branding.favicon_path', $file);
    }

    public function resetFavicon(): void
    {
        $this->resetImage('branding.favicon_path');
    }

    private function updateImage(string $key, UploadedFile $file): string
    {
        $this->deleteStoredImage($key);

        $path = $file->store('branding', 'public');

        throw_if($path === false, RuntimeException::class, 'Could not store the uploaded file.');

        Setting::set($key, $path);

        return $this->assetUrl($path);
    }

    private function resetImage(string $key): void
    {
        $this->deleteStoredImage($key);
        Setting::set($key, null);
    }

    private function deleteStoredImage(string $key): void
    {
        $path = Setting::get($key);

        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    private function assetUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    /**
     * @return array{pageSize: int, pageSizes: list<int>}
     */
    public function tableDefaults(): array
    {
        $sizes = [];

        // Indexed directly: the definition key itself contains a dot, so a dotted
        // config() path would try to descend into it.
        foreach (config('settings.definitions')['tables.default_page_size']['options'] as $option) {
            $sizes[] = (int) $option;
        }

        $configured = (int) Setting::get('tables.default_page_size', '25');

        return [
            'pageSize' => in_array($configured, $sizes, true) ? $configured : 25,
            'pageSizes' => $sizes,
        ];
    }

    /**
     * Every role, alongside the theme layout its members land on by
     * default (build plan's "configurable per role" requirement) — read
     * on the Appearance settings screen's admin-only section.
     *
     * @return array<string, string>
     */
    public function roleLayoutDefaults(): array
    {
        $values = Setting::allCached();

        return Role::query()
            ->orderBy('name')
            ->pluck('name')
            ->mapWithKeys(fn (string $role): array => [
                $role => $values->get("layout.role.{$role}", self::DEFAULT_LAYOUT),
            ])
            ->all();
    }

    /**
     * @param  array<string, string>  $input  role name => layout
     */
    public function updateRoleLayoutDefaults(array $input): void
    {
        $roles = Role::query()->pluck('name');

        foreach ($input as $role => $layout) {
            if (! $roles->contains($role) || ! in_array($layout, self::LAYOUTS, true)) {
                continue;
            }

            Setting::set("layout.role.{$role}", $layout);
        }
    }

    /**
     * The theme layout a given user should land on — the first of their
     * roles (Spatie orders these by assignment) with an explicit default,
     * falling back to sideblock for a guest or an unconfigured role.
     */
    public function defaultLayoutForUser(?User $user): string
    {
        if (! $user) {
            return self::DEFAULT_LAYOUT;
        }

        $values = Setting::allCached();

        foreach ($user->getRoleNames() as $roleName) {
            $layout = $values->get("layout.role.{$roleName}");

            if ($layout) {
                return $layout;
            }
        }

        return self::DEFAULT_LAYOUT;
    }

    /**
     * Build plan Section 6.2's MFA enforcement policy — either
     * `security.require_2fa_globally` is on, or the user has one of the
     * roles listed in `security.require_2fa_for_roles` (comma-separated).
     */
    public function isTwoFactorRequiredFor(User $user): bool
    {
        $values = Setting::allCached();

        if ($values->get('security.require_2fa_globally') === '1') {
            return true;
        }

        $requiredRoles = array_filter(array_map(
            trim(...),
            explode(',', $values->get('security.require_2fa_for_roles') ?? ''),
        ));

        return $requiredRoles !== [] && $user->hasAnyRole($requiredRoles);
    }
}
