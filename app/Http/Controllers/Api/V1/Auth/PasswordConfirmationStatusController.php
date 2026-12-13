<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

class PasswordConfirmationStatusController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $lastConfirmation = $request->hasSession() ? $request->session()->get('auth.password_confirmed_at', 0) : 0;

        $secondsSinceConfirmed = Date::now()->unix() - $lastConfirmation;

        $confirmed = $secondsSinceConfirmed < $request->integer('seconds', config('auth.password_timeout', 900));

        return response()->json(['confirmed' => $confirmed]);
    }
}
