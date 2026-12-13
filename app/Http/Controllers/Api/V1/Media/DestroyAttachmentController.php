<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Entry;
use App\Models\SupportMessage;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DestroyAttachmentController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, Attachment $attachment, AuditLogService $auditLog): JsonResponse
    {
        abort_if(in_array($attachment->attachable_type, [(new SupportMessage)->getMorphClass(), (new Entry)->getMorphClass()], true), 404);

        $auditLog->record('admin.media.deleted', $request->user(), $attachment, ['original_name' => $attachment->original_name]);

        $attachment->deleteWithFile();

        return response()->json(['message' => 'Attachment deleted.']);
    }
}
