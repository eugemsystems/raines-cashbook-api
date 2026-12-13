<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DestroyNotificationController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, string $notification): Response
    {
        $request->user()->notifications()->findOrFail($notification)->delete();

        return response()->noContent();
    }
}
