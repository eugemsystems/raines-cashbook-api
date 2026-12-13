<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Services\Businesses\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The business's activity: who did what. For the Primary Admin and admins. */
class BusinessActivityController extends Controller
{
    public function __invoke(Request $request, Business $business, ActivityLog $log): JsonResponse
    {
        $data = $request->validate(['person' => ['sometimes', 'nullable', 'string', 'max:40'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $person = empty($data['person']) ? null : User::query()->where('ulid', $data['person'])->value('id');
        $page = $log->forBusiness($business, $person === null ? null : (int) $person, (int) ($data['page'] ?? 1));

        return response()->json(['data' => $page->items(), 'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }
}
