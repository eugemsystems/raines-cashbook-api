<?php

namespace App\Http\Controllers\Api\V1\Todos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Todos\UpdateTodoRequest;
use App\Http\Resources\Api\V1\Todos\TodoResource;
use App\Models\Todo;
use App\Services\TodoAssignmentPolicy;

class UpdateTodoController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * The full edit — title, description, category, priority, due date and
     * reassignment — only the creator may change any of that; the assignee
     * only ever gets the quick status/favorite toggle (see
     * UpdateTodoQuickController). Reassigning to someone else is gated by
     * TodoAssignmentPolicy, same as creating a todo already assigned.
     */
    public function __invoke(UpdateTodoRequest $request, Todo $todo, TodoAssignmentPolicy $policy): TodoResource
    {
        $user = $request->user();
        abort_unless($todo->created_by === $user->getKey(), 403);

        $data = $request->validated();

        if (array_key_exists('assigned_to', $data) && (int) $data['assigned_to'] !== $user->id) {
            abort_unless(
                $policy->userMayAssignToOthers($user) && $policy->assignableUsersQuery()->whereKey($data['assigned_to'])->exists(),
                403,
            );
        }

        $todo->update($data);
        $todo->load(['creator', 'assignee']);

        return new TodoResource($todo);
    }
}
