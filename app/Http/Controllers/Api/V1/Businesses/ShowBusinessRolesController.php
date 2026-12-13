<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Enums\BusinessRole;
use App\Http\Controllers\Controller;
use App\Services\Businesses\TeamRoles;
use Illuminate\Http\JsonResponse;

class ShowBusinessRolesController extends Controller
{
    /** The static role → capability matrix behind "View roles & permissions". */
    public function __invoke(): JsonResponse
    {
        $roles = array_map(fn (string $name): array => [
            'role' => $name,
            'label' => TeamRoles::label($name),
            'assignable' => $name !== BusinessRole::PRIMARY_ADMIN,
            'capabilities' => TeamRoles::capabilities($name),
        ], TeamRoles::names());

        return response()->json(['data' => $roles]);
    }
}
