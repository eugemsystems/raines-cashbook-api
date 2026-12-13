<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Services\ProfileService;
use Illuminate\Http\Response;

class UpdatePasswordController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * The same self-service password change the web settings page uses
     * (Settings\SecurityController delegates to the same ProfileService
     * method) — Section 2's "one function used by both" applied to a flow
     * that, until now, only existed as a web-only route Flutter could
     * never reach.
     */
    public function __invoke(PasswordUpdateRequest $request, ProfileService $profile): Response
    {
        $profile->updatePassword($request->user(), $request->string('password')->toString(), $request);

        return response()->noContent();
    }
}
