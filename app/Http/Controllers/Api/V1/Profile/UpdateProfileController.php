<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Profile\UpdateProfileRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;

class UpdateProfileController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateProfileRequest $request, ProfileService $profile): JsonResponse
    {
        $user = $profile->update($request->user(), $request->validated());

        return response()->json(['data' => new UserResource($user)]);
    }
}
