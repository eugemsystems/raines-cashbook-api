<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Controller;
use App\Services\CommunicationTester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TestCommunicationChannelController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * Always 200 for a completed attempt — `ok`/`message` say whether the
     * channel worked; only a malformed request is a 4xx.
     */
    public function __invoke(Request $request, string $channel, CommunicationTester $tester): JsonResponse
    {
        abort_unless(in_array($channel, CommunicationTester::channels(), true), 404);

        // The email test lives on both the Mail and the Communications pages,
        // so either permission covers it; the relays are Communications only.
        $allowed = $channel === 'email'
            ? $request->user()->can('core.mail.manage') || $request->user()->can('core.communications.manage')
            : $request->user()->can('core.communications.manage');

        abort_unless($allowed, 403);

        $validated = $request->validate(['to' => ['nullable', 'email']]);

        return response()->json(['data' => $tester->test($channel, $request->user(), $validated['to'] ?? null)]);
    }
}
