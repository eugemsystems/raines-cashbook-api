<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Admin\AuditLogResource;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListAuditLogController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Filterable by user, event, and date range (build plan Section 8).
     */
    public function __invoke(Request $request, AuditLogService $auditLog): AnonymousResourceCollection
    {
        return AuditLogResource::collection($auditLog->search($request));
    }
}
