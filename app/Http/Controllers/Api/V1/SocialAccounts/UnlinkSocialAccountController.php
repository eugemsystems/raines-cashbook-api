<?php

namespace App\Http\Controllers\Api\V1\SocialAccounts;

use App\Http\Controllers\Controller;
use App\Services\SocialAuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnlinkSocialAccountController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, SocialAuthenticationService $social, int $id): JsonResponse
    {
        $social->unlink($request->user(), $id);

        return response()->json(['message' => 'Account unlinked.']);
    }
}
