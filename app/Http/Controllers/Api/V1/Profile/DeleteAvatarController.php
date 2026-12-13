<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeleteAvatarController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, ProfileService $profile): JsonResponse
    {
        $profile->deleteAvatar($request->user());

        return response()->json(['message' => 'Avatar removed.']);
    }
}
