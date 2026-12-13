<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Media\StoreAttachmentRequest;
use App\Http\Resources\Api\V1\Media\AttachmentResource;
use App\Services\MediaLibraryService;
use Illuminate\Http\JsonResponse;

class StoreAttachmentController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * `attachable_type` is a morph alias (config/media.php), never a raw
     * class name — StoreAttachmentRequest already restricts it to a
     * registered alias, so this resolves straight from that same map.
     */
    public function __invoke(StoreAttachmentRequest $request, MediaLibraryService $media): JsonResponse
    {
        $alias = $request->string('attachable_type')->toString() ?: null;

        $attachment = $media->store(
            $request->file('file'),
            $alias ? config("media.attachable_models.{$alias}") : null,
            $request->integer('attachable_id') ?: null,
            $request->user(),
        );

        return (new AttachmentResource($attachment))->response()->setStatusCode(201);
    }
}
