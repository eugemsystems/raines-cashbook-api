<?php

namespace App\Http\Controllers\Api\V1\Todos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Todos\StoreTodoRequest;
use App\Http\Resources\Api\V1\Todos\TodoResource;
use App\Services\TodoAssignmentPolicy;
use Illuminate\Http\JsonResponse;

class StoreTodoController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Assigning it to someone else is opt-in — leave `assigned_to` out and
     * it's simply a personal todo, assigned to its own creator. Assigning
     * it to anyone else is gated by TodoAssignmentPolicy: never trust the
     * frontend's own "who can I assign to" list.
     */
    public function __invoke(StoreTodoRequest $request, TodoAssignmentPolicy $policy): JsonResponse
    {
        $user = $request->user();
        $assignedTo = $request->input('assigned_to') ?: $user->id;

        if ((int) $assignedTo !== $user->id) {
            abort_unless(
                $policy->userMayAssignToOthers($user) && $policy->assignableUsersQuery()->whereKey($assignedTo)->exists(),
                403,
            );
        }

        $todo = $user->createdTodos()->create([
            'title' => $request->string('title')->toString(),
            'description' => $request->input('description'),
            'category' => $request->input('category') ?: 'personal',
            'priority' => $request->input('priority') ?: 'medium',
            'status' => 'pending',
            'is_favorite' => false,
            'assigned_to' => $assignedTo,
            'due_date' => $request->input('due_date'),
        ]);

        $todo->load(['creator', 'assignee']);

        return (new TodoResource($todo))->response()->setStatusCode(201);
    }
}
