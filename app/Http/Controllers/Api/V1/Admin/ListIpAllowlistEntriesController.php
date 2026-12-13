<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\IpAllowlistEntryResource;
use App\Services\IpAllowlistService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListIpAllowlistEntriesController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, IpAllowlistService $allowlist): AnonymousResourceCollection
    {
        return IpAllowlistEntryResource::collection($allowlist->list($request->string('trashed')->toString() === 'only'));
    }
}
