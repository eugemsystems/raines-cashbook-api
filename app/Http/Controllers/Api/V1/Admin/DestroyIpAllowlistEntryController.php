<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\IpAllowlistEntry;
use App\Services\IpAllowlistService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DestroyIpAllowlistEntryController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, IpAllowlistEntry $entry, IpAllowlistService $allowlist): Response
    {
        $allowlist->remove($request->user(), $entry);

        return response()->noContent();
    }
}
