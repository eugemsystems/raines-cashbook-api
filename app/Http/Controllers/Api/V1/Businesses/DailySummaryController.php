<?php

namespace App\Http\Controllers\Api\V1\Businesses;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Notifications\DailySummaryNotification;
use App\Services\Businesses\DailySummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

/** The owner's evening summary: when it is sent, and what today's would say. */
class DailySummaryController extends Controller
{
    public function __construct(private readonly DailySummaryService $summaries) {}

    public function show(Business $business): JsonResponse
    {
        $owner = $this->summaries->recipient($business);
        $summary = $this->summaries->compose($business, Date::now($business->timezone)->toDateString());

        return response()->json(['data' => [
            'hour' => $business->daily_summary_hour === null ? null : (int) $business->daily_summary_hour,
            'skip_quiet' => (bool) ($business->daily_summary_skip_quiet ?? true),
            'timezone' => $business->timezone,
            'recipient' => $owner === null ? null : ['name' => $owner->name, 'email' => $owner->email],
            'preview' => ['subject' => $summary['subject'], 'lines' => $summary['lines']],
        ]]);
    }

    public function update(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate([
            'hour' => ['present', 'nullable', 'integer', 'between:0,23'],
            'skip_quiet' => ['required', 'boolean'],
        ]);

        $business->forceFill(['daily_summary_hour' => $data['hour'], 'daily_summary_skip_quiet' => $data['skip_quiet']])->save();

        return $this->show($business);
    }

    /** Sends today's summary to the person asking, so that they can see what the owner will get. */
    public function test(Request $request, Business $business): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $summary = $this->summaries->compose($business, Date::now($business->timezone)->toDateString());
        $user->notify(new DailySummaryNotification($summary['subject'], $summary['lines'], $business->ulid));

        return response()->json(['data' => ['sent_to' => $user->email]]);
    }
}
