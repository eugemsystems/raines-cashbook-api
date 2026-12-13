<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarkNotificationReadController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Scoped through the user's own `notifications()` relation rather than
     * route-model-binding on the bare DatabaseNotification model, so this
     * 404s instead of leaking (or mutating) another user's notification.
     */
    public function __invoke(Request $request, string $notification): JsonResponse
    {
        $model = $request->user()->notifications()->findOrFail($notification);
        $model->markAsRead();

        return response()->json(['data' => new NotificationResource($model)]);
    }
}
