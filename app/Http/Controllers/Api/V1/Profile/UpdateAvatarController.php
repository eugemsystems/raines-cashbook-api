<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Profile\UpdateAvatarRequest;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;

class UpdateAvatarController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateAvatarRequest $request, ProfileService $profile): JsonResponse
    {
        $url = $profile->updateAvatar($request->user(), $request->file('avatar'));

        return response()->json(['data' => ['avatar_url' => $url]]);
    }
}
