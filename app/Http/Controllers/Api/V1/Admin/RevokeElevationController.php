<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\ElevatedRole;
use App\Services\ElevationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RevokeElevationController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, ElevatedRole $elevation, ElevationService $elevationService): Response
    {
        $elevationService->revoke($request->user(), $elevation);

        return response()->noContent();
    }
}
