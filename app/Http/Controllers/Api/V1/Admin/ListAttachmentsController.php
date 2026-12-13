<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Media\AttachmentResource;
use App\Models\Attachment;
use App\Models\Entry;
use App\Models\SupportMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListAttachmentsController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Every attachment across every module — storage oversight, not a
     * per-record upload widget (build plan's "browsable, searchable list").
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $attachments = Attachment::query()
            ->with('uploader')
            // Support ticket files are managed from the support inbox, and customers' bills are theirs alone.
            ->where(fn ($query) => $query->whereNull('attachable_type')->orWhereNotIn('attachable_type', [(new SupportMessage)->getMorphClass(), (new Entry)->getMorphClass()]))
            ->when($request->string('search')->trim()->isNotEmpty(), function ($query) use ($request) {
                $term = '%'.$request->string('search')->trim()->toString().'%';

                $query->whereLike('original_name', $term);
            })
            ->when($request->filled('disk'), fn ($query) => $query->where('disk', $request->string('disk')->toString()))
            ->latest('created_at')
            ->paginate(min($request->integer('per_page', 25), 100));

        return AttachmentResource::collection($attachments);
    }
}
