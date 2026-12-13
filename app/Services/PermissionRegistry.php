<?php

namespace App\Services;

/**
 * The full set of system permissions: the core group from
 * config/permissions.php plus every registered module's own groups
 * (config/modules.php). Permissions are only ever defined in code — never
 * created through the UI.
 */
class PermissionRegistry
{
    public function __construct(private readonly ModuleManager $modules) {}

    /**
     * Every permission group, for seeding — includes disabled modules so
     * role assignments survive toggling a module off and on again.
     *
     * @return array<string, array<string, string>>
     */
    public function allGroups(): array
    {
        /** @var array<string, array<string, string>> $groups */
        $groups = config('permissions.groups');

        /** @var array<string, array<string, mixed>> $modules */
        $modules = config('modules.modules');

        foreach ($modules as $module) {
            /** @var array<string, array<string, string>> $moduleGroups */
            $moduleGroups = $module['permissions'] ?? [];

            foreach ($moduleGroups as $label => $permissions) {
                $groups[$label] = [...($groups[$label] ?? []), ...$permissions];
            }
        }

        return $groups;
    }

    /**
     * Groups for the admin UI / effective-permission checks: a disabled
     * module's permissions are left out entirely.
     *
     * @return array<string, array<string, string>>
     */
    public function enabledGroups(): array
    {
        $enabled = [];

        foreach ($this->allGroups() as $label => $permissions) {
            $visible = array_filter(
                $permissions,
                fn (string $name): bool => ($module = $this->modules->moduleForAbility($name)) === null || $this->modules->isEnabled($module),
                ARRAY_FILTER_USE_KEY,
            );

            if ($visible !== []) {
                $enabled[$label] = $visible;
            }
        }

        return $enabled;
    }

    /**
     * @return list<string>
     */
    public function enabledNames(): array
    {
        $names = [];

        foreach ($this->enabledGroups() as $permissions) {
            array_push($names, ...array_keys($permissions));
        }

        return $names;
    }
}
