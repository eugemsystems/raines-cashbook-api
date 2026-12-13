<?php

namespace App\Http\Controllers\Api\V1\Sessions;

use App\Http\Controllers\Controller;
use App\Services\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RevokeSessionController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, SessionService $sessions, string $id): JsonResponse
    {
        $sessions->revoke($request->user(), $id);

        return response()->json(['message' => 'Session revoked.']);
    }
}
