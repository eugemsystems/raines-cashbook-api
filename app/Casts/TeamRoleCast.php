<?php

namespace App\Casts;

use App\Enums\BusinessRole;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/** @implements CastsAttributes<BusinessRole, BusinessRole|string> */
class TeamRoleCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?BusinessRole
    {
        return is_string($value) ? BusinessRole::from($value) : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value instanceof BusinessRole ? $value->value : (is_string($value) ? $value : null);
    }
}
