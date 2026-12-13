<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Profile\UnregisterDeviceTokenRequest;
use Illuminate\Http\Response;

class UnregisterDeviceTokenController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * A no-op if the token doesn't belong to the authenticated user,
     * matching the sessions endpoint's convention (RevokeSessionController).
     */
    public function __invoke(UnregisterDeviceTokenRequest $request): Response
    {
        $request->user()->deviceTokens()->where('token', $request->string('token')->toString())->delete();

        return response()->noContent();
    }
}
