<?php

namespace App\Http\Controllers\Api\V1\Todos;

use App\Http\Controllers\Controller;
use App\Models\Todo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DestroyTodoController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Only the creator may delete — an assignee who no longer wants it can
     * mark it complete or ask the creator to remove it, not delete
     * something that isn't theirs.
     */
    public function __invoke(Request $request, Todo $todo): Response
    {
        abort_unless($todo->created_by === $request->user()->getKey(), 403);

        $todo->delete();

        return response()->noContent();
    }
}
