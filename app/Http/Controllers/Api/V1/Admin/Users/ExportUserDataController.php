<?php

namespace App\Http\Controllers\Api\V1\Admin\Users;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\UserDataExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExportUserDataController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Data portability for one user, produced by an admin who holds
     * `core.users.export` — there is deliberately no self-service version, so
     * a full data dump is never something every account can pull. Bound
     * `withTrashed()` so a deleted account can still be exported (e.g. to
     * answer an access request before it is purged).
     */
    public function __invoke(Request $request, User $user, UserDataExportService $export, AuditLogService $auditLog): JsonResponse
    {
        $data = $export->export($user, null, null);

        $auditLog->record('admin.user.data_exported', $request->user(), $user, ipAddress: $request->ip());

        return response()->json(['data' => $data])
            ->header('Content-Disposition', 'attachment; filename="user-'.$user->ulid.'-data.json"');
    }
}
