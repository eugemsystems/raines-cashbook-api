<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\ElevatedRoleResource;
use App\Models\ElevatedRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListElevationsController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $elevations = ElevatedRole::query()
            ->with(['user', 'grantedBy', 'role'])
            ->when(
                $request->boolean('active_only'),
                fn ($query) => $query->whereNull('ended_at')->where('expires_at', '>', now()),
            )
            ->when(
                $request->filled('user_id'),
                fn ($query) => $query->where('user_id', $request->integer('user_id')),
            )
            ->latest()
            ->paginate(min($request->integer('per_page', 25), 100));

        return ElevatedRoleResource::collection($elevations);
    }
}
