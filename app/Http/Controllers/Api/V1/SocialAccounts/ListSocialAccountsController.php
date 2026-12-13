<?php

namespace App\Http\Controllers\Api\V1\SocialAccounts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\SocialAccountResource;
use App\Services\SocialAuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListSocialAccountsController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, SocialAuthenticationService $social): JsonResponse
    {
        return response()->json([
            'data' => SocialAccountResource::collection($social->linkedAccountsFor($request->user())),
        ]);
    }
}
