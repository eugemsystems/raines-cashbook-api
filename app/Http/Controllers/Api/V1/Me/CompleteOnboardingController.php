<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CompleteOnboardingController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $user->onboarding_completed_at ??= now();
        $user->save();

        return response()->noContent();
    }
}
