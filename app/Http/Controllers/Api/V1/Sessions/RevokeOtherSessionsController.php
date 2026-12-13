<?php

namespace App\Http\Controllers\Api\V1\Sessions;

use App\Http\Controllers\Api\V1\Sessions\Concerns\ResolvesCurrentSession;
use App\Http\Controllers\Controller;
use App\Services\SessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RevokeOtherSessionsController extends Controller
{
    use ResolvesCurrentSession;

    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, SessionService $sessions): JsonResponse
    {
        $sessions->revokeOthers(
            $request->user(),
            $this->currentSessionId($request),
            $this->currentTokenId($request),
        );

        return response()->json(['message' => 'Logged out of all other sessions.']);
    }
}
