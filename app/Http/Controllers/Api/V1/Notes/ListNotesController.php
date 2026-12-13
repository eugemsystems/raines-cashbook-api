<?php

namespace App\Http\Controllers\Api\V1\Notes;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Notes\NoteResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListNotesController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Every note the signed-in user owns — there is no sharing, so no
     * further scoping is needed.
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $notes = $request->user()->notes()->orderByDesc('updated_at')->get();

        return NoteResource::collection($notes);
    }
}
