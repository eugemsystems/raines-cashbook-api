<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Profile\RegisterDeviceTokenRequest;
use App\Models\DeviceToken;
use Illuminate\Http\Response;

class RegisterDeviceTokenController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * A token is globally unique but can move accounts (e.g. a different
     * user signs into the app on the same physical device), so this is an
     * upsert keyed on the token itself rather than a plain insert.
     */
    public function __invoke(RegisterDeviceTokenRequest $request): Response
    {
        DeviceToken::updateOrCreate(
            ['token' => $request->string('token')->toString()],
            ['user_id' => $request->user()->id, 'platform' => $request->string('platform')->toString()],
        );

        return response()->noContent();
    }
}
