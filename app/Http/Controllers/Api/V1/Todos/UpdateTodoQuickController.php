<?php

namespace App\Http\Controllers\Api\V1\Todos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Todos\UpdateTodoQuickRequest;
use App\Http\Resources\Api\V1\Todos\TodoResource;
use App\Models\Todo;
use App\TodoStatus;

class UpdateTodoQuickController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Checking a todo off or starring it — open to the creator or the
     * assignee, unlike the full edit.
     */
    public function __invoke(UpdateTodoQuickRequest $request, Todo $todo): TodoResource
    {
        $userId = $request->user()->getKey();
        abort_unless($todo->created_by === $userId || $todo->assigned_to === $userId, 403);

        $data = $request->validated();

        if (array_key_exists('status', $data)) {
            $data['completed_at'] = $data['status'] === TodoStatus::Completed->value ? now() : null;
        }

        $todo->update($data);
        $todo->load(['creator', 'assignee']);

        return new TodoResource($todo);
    }
}
