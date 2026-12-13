<?php

namespace App\Http\Controllers\Api\V1\Notes;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notes\StoreNoteRequest;
use App\Http\Resources\Api\V1\Notes\NoteResource;
use Illuminate\Http\JsonResponse;

class StoreNoteController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(StoreNoteRequest $request): JsonResponse
    {
        $note = $request->user()->notes()->create([
            'title' => $request->string('title')->toString() ?: null,
            'body' => $request->string('body')->toString() ?: null,
            'color' => $request->input('color', 'yellow'),
        ]);

        return (new NoteResource($note))->response()->setStatusCode(201);
    }
}
