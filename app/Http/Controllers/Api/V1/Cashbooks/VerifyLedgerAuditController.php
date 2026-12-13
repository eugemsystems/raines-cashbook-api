<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Models\Business;
use App\Services\Cashbooks\LedgerAuditVerifier;
use Illuminate\Http\JsonResponse;

/** Recomputes the business's tamper-evident revision chain and reports the first break, if any. */
class VerifyLedgerAuditController extends CashbookController
{
    public function __invoke(Business $business, LedgerAuditVerifier $verifier): JsonResponse
    {
        return response()->json(['data' => $verifier->verify($business)]);
    }
}
