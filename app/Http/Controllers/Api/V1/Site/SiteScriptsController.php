<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Models\SiteScript;
use Illuminate\Http\JsonResponse;

/**
 * The scripts the customer website adds to its pages (chat widgets and the like), as pasted in the admin. Public: the
 * website reads it for every visitor, and the code ends up in their browser anyway.
 */
class SiteScriptsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $scripts = SiteScript::query()->where('is_enabled', true)->orderBy('sort')->orderBy('id')->get();

        return response()->json(['data' => $scripts->map(fn (SiteScript $s): array => [
            'id' => $s->ulid, 'code' => $s->code, 'placement' => $s->placement, 'pages' => $s->pages, 'needs_consent' => $s->needs_consent,
        ])->values()]);
    }
}
