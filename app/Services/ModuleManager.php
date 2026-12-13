<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Single source of truth for which modules exist (config/modules.php) and
 * which are switched on. State lives in the settings table, so toggling a
 * module is an ordinary audited settings change — nothing is deployed or
 * migrated, and no other module is touched.
 */
class ModuleManager
{
    public function __construct(private readonly AuditLogService $auditLog) {}

    /**
     * @return array<string, array{label: string, description: string, always_on: bool, enabled: bool, provider: string|null}>
     */
    public function all(): array
    {
        $modules = [];

        /** @var array<string, array<string, mixed>> $registry */
        $registry = config('modules.modules');

        foreach ($registry as $key => $definition) {
            $modules[$key] = [
                'label' => (string) ($definition['label'] ?? $key),
                'description' => (string) ($definition['description'] ?? ''),
                'always_on' => (bool) ($definition['always_on'] ?? false),
                'enabled' => $this->isEnabled($key),
                'provider' => isset($definition['provider']) ? (string) $definition['provider'] : null,
            ];
        }

        return $modules;
    }

    public function exists(string $key): bool
    {
        return array_key_exists($key, (array) config('modules.modules'));
    }

    public function isEnabled(string $key): bool
    {
        if (! $this->exists($key)) {
            return false;
        }

        if (config("modules.modules.{$key}.always_on")) {
            return true;
        }

        $stored = Setting::get("modules.{$key}.enabled");

        if ($stored !== null) {
            return $stored === '1';
        }

        return (bool) config("modules.modules.{$key}.default_enabled", true);
    }

    /**
     * @return list<string>
     */
    public function enabledKeys(): array
    {
        return array_keys(array_filter($this->all(), fn (array $module): bool => $module['enabled']));
    }

    /**
     * The module an ability belongs to, from its `<module>.` prefix — or
     * null if that prefix isn't a registered module (an unrelated gate).
     */
    public function moduleForAbility(string $ability): ?string
    {
        $prefix = strstr($ability, '.', true);

        return $prefix !== false && $this->exists($prefix) ? $prefix : null;
    }

    /**
     * @throws ValidationException If the module is unknown or can't be disabled.
     */
    public function setEnabled(string $key, bool $enabled, ?User $admin = null): void
    {
        if (! $this->exists($key)) {
            throw ValidationException::withMessages(['module' => ["Unknown module: {$key}."]]);
        }

        if (! $enabled && config("modules.modules.{$key}.always_on")) {
            throw ValidationException::withMessages(['module' => ['The core module is always on and cannot be disabled.']]);
        }

        if ($this->isEnabled($key) === $enabled) {
            return;
        }

        Setting::set("modules.{$key}.enabled", $enabled ? '1' : '0');

        $this->auditLog->record($enabled ? 'admin.module.enabled' : 'admin.module.disabled', $admin, null, ['module' => $key]);
    }
}
