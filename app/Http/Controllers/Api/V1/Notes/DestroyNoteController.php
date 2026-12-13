<?php

namespace App\Http\Controllers\Api\V1\Notes;

use App\Http\Controllers\Controller;
use App\Models\Note;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DestroyNoteController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, Note $note): Response
    {
        abort_unless($note->user_id === $request->user()->getKey(), 403);

        $note->delete();

        return response()->noContent();
    }
}
