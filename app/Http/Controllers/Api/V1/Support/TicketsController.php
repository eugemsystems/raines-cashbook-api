<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Services\AuditLogService;
use App\Services\Businesses\BusinessAccess;
use App\Services\Support\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A customer's own support tickets. They never see staff-internal notes or anyone else's tickets. */
class TicketsController extends Controller
{
    public function __construct(private readonly BusinessAccess $access, private readonly AuditLogService $audit, private readonly TicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()->where('user_id', $request->user()->id)->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $tickets->map(fn (SupportTicket $t): array => $this->present($t))]);
    }

    /** Drives the sign in the menu: open tickets with a support reply the customer has not read yet. */
    public function summary(Request $request): JsonResponse
    {
        $unread = SupportTicket::query()->where('user_id', $request->user()->id)->where('status', 'pending')
            ->whereHas('messages', fn ($q) => $q->where('is_staff', true)->where('is_internal', false)
                ->whereRaw('support_messages.id > coalesce(support_tickets.customer_seen_id, 0)'));

        return response()->json(['data' => ['replies' => (clone $unread)->count(), 'ticket' => $unread->orderByDesc('last_reply_at')->value('ulid')]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'body' => ['required', 'string', 'min:3', 'max:5000'],
            'category' => ['sometimes', Rule::in(array_keys((array) config('support.categories')))],
            'priority' => ['sometimes', 'in:low,normal,high'],
            'business_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            ...$this->tickets->fileRules(),
        ], $this->tickets->fileMessages());

        $business = null;

        if (filled($data['business_id'] ?? null)) {
            $business = Business::query()->where('ulid', $data['business_id'])->first();
            abort_if($business === null || $this->access->membership($request->user(), $business) === null, 404);
        }

        $ticket = DB::transaction(function () use ($request, $data, $business): SupportTicket {
            $ticket = SupportTicket::create(['user_id' => $request->user()->id, 'business_id' => $business?->id, 'subject' => $data['subject'], 'category' => $data['category'] ?? 'general', 'priority' => $data['priority'] ?? 'normal', 'last_reply_at' => now()]);
            $this->tickets->addMessage($ticket, $request->user(), $data['body'], $request->file('files', []));

            return $ticket;
        });

        $this->audit->record('support.ticket.created', $request->user(), $ticket, ['subject' => $ticket->subject], $request->ip());
        $this->tickets->tellStaff($ticket, 'New support ticket', "{$request->user()->name}: {$ticket->subject}");

        return response()->json(['data' => $this->present($ticket->refresh(), true)], 201);
    }

    public function show(Request $request, string $ticket): JsonResponse
    {
        $model = $this->own($request, $ticket);
        $data = $this->present($model, true);

        // Opening the ticket is reading it: remember the newest message that was just sent to them.
        $newest = collect($data['messages'])->max('id');

        if ($newest !== null && $newest > (int) $model->customer_seen_id) {
            $model->forceFill(['customer_seen_id' => $newest])->save();
        }

        return response()->json(['data' => $data]);
    }

    public function reply(Request $request, string $ticket): JsonResponse
    {
        $model = $this->own($request, $ticket);
        abort_if($model->status === 'closed', 422, 'This ticket is closed. Open a new one.');
        $data = $request->validate(['body' => ['required_without:files', 'nullable', 'string', 'max:5000'], ...$this->tickets->fileRules()], $this->tickets->fileMessages());

        $this->tickets->addMessage($model, $request->user(), $data['body'] ?? '', $request->file('files', []));
        $model->forceFill(['status' => 'open', 'last_reply_at' => now()])->save();
        $this->tickets->tellStaff($model, 'Customer replied', "{$request->user()->name} replied on: {$model->subject}");

        return response()->json(['data' => $this->present($model, true)], 201);
    }

    /** The customer is done with it. */
    public function close(Request $request, string $ticket): JsonResponse
    {
        $model = $this->own($request, $ticket);
        $model->forceFill(['status' => 'closed'])->save();
        $this->audit->record('support.ticket.closed', $request->user(), $model, [], $request->ip());

        return response()->json(['data' => $this->present($model, true)]);
    }

    public function file(Request $request, string $ticket, string $file): StreamedResponse
    {
        return $this->tickets->download($this->own($request, $ticket), $file, false);
    }

    private function own(Request $request, string $ulid): SupportTicket
    {
        return SupportTicket::query()->where('ulid', $ulid)->where('user_id', $request->user()->id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(SupportTicket $t, bool $withMessages = false): array
    {
        return [
            'id' => $t->ulid, 'subject' => $t->subject, 'category' => $t->category, 'status' => $t->status, 'priority' => $t->priority,
            'last_reply_at' => $t->last_reply_at, 'created_at' => $t->created_at,
        ] + ($withMessages ? ['messages' => $t->messages()->with('attachments')->where('is_internal', false)->orderBy('id')->get()->map(fn (SupportMessage $m): array => [
            'id' => $m->id, 'from' => $m->is_staff ? 'support' : 'you', 'body' => $m->body, 'files' => $this->tickets->presentFiles($m), 'created_at' => $m->created_at,
        ])->all()] : []);
    }
}
