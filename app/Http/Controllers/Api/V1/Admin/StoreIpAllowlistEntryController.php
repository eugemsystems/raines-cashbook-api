<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreIpAllowlistEntryRequest;
use App\Http\Resources\Api\V1\Admin\IpAllowlistEntryResource;
use App\Services\IpAllowlistService;
use Illuminate\Http\JsonResponse;

class StoreIpAllowlistEntryController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(StoreIpAllowlistEntryRequest $request, IpAllowlistService $allowlist): JsonResponse
    {
        $entry = $allowlist->add($request->user(), $request->string('cidr')->toString(), $request->string('label')->toString() ?: null);

        return response()->json(['data' => new IpAllowlistEntryResource($entry)], 201);
    }
}
