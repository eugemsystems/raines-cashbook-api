<?php

namespace App\Http\Controllers\Api\V1\Notes;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notes\UpdateNoteRequest;
use App\Http\Resources\Api\V1\Notes\NoteResource;
use App\Models\Note;

class UpdateNoteController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(UpdateNoteRequest $request, Note $note): NoteResource
    {
        abort_unless($note->user_id === $request->user()->getKey(), 403);

        $note->update($request->validated());

        return new NoteResource($note);
    }
}
