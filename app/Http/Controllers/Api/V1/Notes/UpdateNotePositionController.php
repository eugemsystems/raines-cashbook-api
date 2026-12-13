<?php

namespace App\Http\Controllers\Api\V1\Notes;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notes\UpdateNotePositionRequest;
use App\Http\Resources\Api\V1\Notes\NoteResource;
use App\Models\Note;

class UpdateNotePositionController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Split from the general update endpoint since dragging fires far more
     * often than editing content — a small, frequent payload of its own.
     */
    public function __invoke(UpdateNotePositionRequest $request, Note $note): NoteResource
    {
        abort_unless($note->user_id === $request->user()->getKey(), 403);

        $note->update($request->validated());

        return new NoteResource($note);
    }
}
