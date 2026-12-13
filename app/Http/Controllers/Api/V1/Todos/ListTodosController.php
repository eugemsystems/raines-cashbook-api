<?php

namespace App\Http\Controllers\Api\V1\Todos;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Todos\TodoResource;
use App\Models\Todo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListTodosController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Everything the signed-in user created or was assigned — the only two
     * ways a todo is ever "yours". Pending/in-progress first, then soonest
     * due date, then highest priority, so the most urgent thing is on top.
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $todos = Todo::query()
            ->where(fn ($query) => $query->where('created_by', $user->id)->orWhere('assigned_to', $user->id))
            ->with(['creator', 'assignee'])
            ->orderByRaw("status = 'completed'")
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->orderByRaw("case priority when 'high' then 0 when 'medium' then 1 else 2 end")
            ->orderByDesc('created_at')
            ->get();

        return TodoResource::collection($todos);
    }
}
