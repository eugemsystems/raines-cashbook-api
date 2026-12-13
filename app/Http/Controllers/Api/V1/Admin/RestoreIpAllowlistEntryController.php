<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\IpAllowlistEntryResource;
use App\Models\IpAllowlistEntry;
use App\Services\IpAllowlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestoreIpAllowlistEntryController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, IpAllowlistEntry $entry, IpAllowlistService $allowlist): JsonResponse
    {
        $allowlist->restore($request->user(), $entry);

        return response()->json(['data' => new IpAllowlistEntryResource($entry->fresh())]);
    }
}
