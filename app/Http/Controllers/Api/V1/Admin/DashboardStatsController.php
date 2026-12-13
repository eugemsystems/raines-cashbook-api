<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ElevatedRole;
use App\Models\IpAllowlistEntry;
use App\Models\Role;
use App\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardStatsController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Backs the admin section of the dashboard — a quick account-health
     * snapshot, not a substitute for the full Users list/search page.
     * Every field beyond the base user counts (gated by `core.users.view`, the
     * route's own gate) is only included if the caller also holds that
     * specific permission — a `level2` helpdesk user sees the user stats
     * without also seeing role/audit/elevation counts they can't act on.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        // Plain query builder, not Eloquent — avoids the `status` column
        // being cast to UserStatus by User's model casts, which would
        // make the plucked keys enum instances instead of plain strings.
        $counts = DB::table('users')
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $byStatus = collect(UserStatus::cases())
            ->mapWithKeys(fn (UserStatus $status): array => [$status->value => (int) ($counts[$status->value] ?? 0)]);

        $totalUsers = $byStatus->sum();

        $verifiedCount = DB::table('users')->whereNotNull('email_verified_at')->count();
        $twoFactorCount = DB::table('users')->whereNotNull('two_factor_confirmed_at')->count();

        $data = [
            'total_users' => $totalUsers,
            'by_status' => $byStatus,
            'email_verified_percentage' => $this->percentage($verifiedCount, $totalUsers),
            'two_factor_percentage' => $this->percentage($twoFactorCount, $totalUsers),
            'signup_trend' => $this->signupTrend(),
        ];

        if ($user->can('core.roles.manage')) {
            $data['roles_count'] = Role::query()->count();
        }

        if ($user->can('core.elevations.manage')) {
            $data['active_elevations_count'] = ElevatedRole::query()
                ->whereNull('ended_at')
                ->where('expires_at', '>', now())
                ->count();
        }

        if ($user->can('core.audit.view')) {
            $data['audit_events_last_24h'] = AuditLog::query()
                ->where('created_at', '>=', now()->subDay())
                ->count();
        }

        if ($user->can('core.ip_allowlist.manage')) {
            $data['ip_allowlist_count'] = IpAllowlistEntry::query()->count();
        }

        return response()->json(['data' => $data]);
    }

    private function percentage(int $part, int $total): int
    {
        return $total > 0 ? (int) round($part / $total * 100) : 0;
    }

    /**
     * Daily signups for the last 14 days, zero-filled for days with none —
     * a sparse `groupBy` result would otherwise leave gaps a chart can't
     * tell apart from "no data fetched yet".
     *
     * @return list<array{date: string, count: int}>
     */
    private function signupTrend(): array
    {
        $since = now()->subDays(13)->startOfDay();

        $byDate = DB::table('users')
            ->selectRaw('date(created_at) as date, count(*) as count')
            ->where('created_at', '>=', $since)
            ->groupBy('date')
            ->pluck('count', 'date');

        return array_values(collect(range(13, 0))
            ->map(function (int $daysAgo) use ($byDate): array {
                $date = now()->subDays($daysAgo)->toDateString();

                return ['date' => $date, 'count' => (int) ($byDate[$date] ?? 0)];
            })
            ->all());
    }
}
