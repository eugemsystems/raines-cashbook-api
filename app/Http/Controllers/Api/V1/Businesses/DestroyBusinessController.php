<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Businesses\PasswordConfirmedRequest;
use App\Models\Business;
use App\Services\AuditLogService;
use Illuminate\Http\Response;

class DestroyBusinessController extends Controller
{
    /**
     * Soft delete (Primary Admin only): password + typed business name. A scheduled
     * command purges the data after the grace period (Phase 8).
     */
    public function __invoke(PasswordConfirmedRequest $request, Business $business, AuditLogService $audit): Response
    {
        if ($request->string('confirm_name')->toString() !== $business->name) {
            throw new BusinessRuleException('name_mismatch', 'Type the business name exactly to confirm deletion.');
        }

        $business->delete();
        $audit->record('business.deleted', $request->user(), $business, [], $request->ip());

        return response()->noContent();
    }
}
