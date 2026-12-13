<?php

namespace App\Http\Middleware;

use App\Models\Business;
use App\Services\Businesses\BusinessAccess;
use App\Support\Tenancy\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tenant gate (docs §5.6 step 3): the signed-in user must be an ACTIVE member
 * of the route's business. Anything else is a 404 — never 403 — so the
 * existence of other tenants' businesses is not revealed. Staff get no bypass.
 *
 * Also makes the business "current" for BelongsToBusiness for this request.
 */
class EnsureBusinessMember
{
    public function __construct(private readonly BusinessAccess $access, private readonly CurrentBusiness $current) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $business = $request->route('business');

        if (is_string($business)) {
            $business = Business::query()->where('ulid', $business)->first();
        }

        $user = $request->user();

        if (! $business instanceof Business || $user === null) {
            abort(404);
        }

        $member = $this->access->membership($user, $business);

        if ($member === null) {
            abort(404);
        }

        $request->attributes->set('business', $business);
        $request->attributes->set('business_member', $member);
        $this->current->set($business->id);

        return $next($request);
    }
}
