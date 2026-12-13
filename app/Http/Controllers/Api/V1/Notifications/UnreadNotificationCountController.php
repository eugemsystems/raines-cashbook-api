<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UnreadNotificationCountController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Polled by the notification bell for its badge count.
     */
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'count' => $request->user()->unreadNotifications()->count(),
        ]);
    }
}
