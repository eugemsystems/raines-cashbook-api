<?php

namespace App\Http\Middleware;

use App\Models\BusinessMember;
use App\Services\Businesses\BusinessAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `business.can:team.manage` — must run after `business.member`. Members who
 * lack the capability get 403 (they already know the business exists).
 */
class EnsureBusinessCan
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$capabilities): Response
    {
        $member = $request->attributes->get('business_member');

        abort_unless($member instanceof BusinessMember, 404);

        foreach ($capabilities as $capability) {
            abort_unless(BusinessAccess::memberCan($member, $capability), 403, 'You do not have permission to do that.');
        }

        return $next($request);
    }
}
