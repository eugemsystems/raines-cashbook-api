<?php

namespace App\Http\Controllers\Api\V1\Sessions\Concerns;

use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

trait ResolvesCurrentSession
{
    protected function currentSessionId(Request $request): ?string
    {
        return $request->hasSession() ? $request->session()->getId() : null;
    }

    protected function currentTokenId(Request $request): ?int
    {
        $token = $request->user()?->currentAccessToken();

        return $token instanceof PersonalAccessToken ? $token->id : null;
    }
}
