<?php

namespace App\Http\Controllers\Api\V1\Admin\Support;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Support\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The staff inbox: list, read, reply (or leave an internal note), assign, set status and priority. */
class SupportAdminController extends Controller
{
    public function __construct(private readonly AuditLogService $audit, private readonly TicketService $tickets) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'status' => ['sometimes', 'in:open,pending,resolved,closed'], 'priority' => ['sometimes', 'in:low,normal,high'], 'assigned' => ['sometimes', 'in:me,none'],
            'category' => ['sometimes', Rule::in(array_keys((array) config('support.categories')))], 'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $tickets = SupportTicket::query()->with('user')
            ->when(isset($f['status']), fn ($q) => $q->where('status', $f['status']))
            ->when(isset($f['priority']), fn ($q) => $q->where('priority', $f['priority']))
            ->when(isset($f['category']), fn ($q) => $q->where('category', $f['category']))
            ->when(filled($f['search'] ?? null), function ($q) use ($f): void {
                $term = '%'.$f['search'].'%';
                $q->where(fn ($w) => $w->whereLike('subject', $term)->orWhereHas('user', fn ($u) => $u->whereLike('name', $term)->orWhereLike('email', $term)));
            })
            ->when(($f['assigned'] ?? null) === 'me', fn ($q) => $q->where('assigned_to', $request->user()->id))
            ->when(($f['assigned'] ?? null) === 'none', fn ($q) => $q->whereNull('assigned_to'))
            ->orderByRaw("case status when 'open' then 0 when 'pending' then 1 when 'resolved' then 2 else 3 end")
            ->orderByRaw("case priority when 'high' then 0 when 'normal' then 1 else 2 end")->orderByDesc('last_reply_at')->limit(200)->get();

        $counts = SupportTicket::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json([
            'data' => $tickets->map(fn (SupportTicket $t): array => $this->present($t)),
            'meta' => [
                'counts' => collect(['open', 'pending', 'resolved', 'closed'])->mapWithKeys(fn (string $s): array => [$s => (int) ($counts[$s] ?? 0)]),
                'categories' => config('support.categories'),
                'agents' => $this->tickets->agents()->map(fn (User $u): array => ['id' => $u->ulid, 'name' => $u->name]),
                'me' => $request->user()->ulid,
                'files' => ['max' => config('support.max_files'), 'max_mb' => intdiv((int) config('support.max_file_kb'), 1024), 'extensions' => config('support.extensions')],
            ],
        ]);
    }

    public function show(string $ticket): JsonResponse
    {
        return response()->json(['data' => $this->present($this->find($ticket), true)]);
    }

    public function reply(Request $request, string $ticket): JsonResponse
    {
        $model = $this->find($ticket);
        $data = $request->validate(['body' => ['required_without:files', 'nullable', 'string', 'max:5000'], 'internal' => ['sometimes', 'boolean'], ...$this->tickets->fileRules()], $this->tickets->fileMessages());
        $internal = (bool) ($data['internal'] ?? false);

        $this->tickets->addMessage($model, $request->user(), $data['body'] ?? '', $request->file('files', []), true, $internal);

        if (! $internal) {
            $model->forceFill(['status' => 'pending', 'last_reply_at' => now(), 'assigned_to' => $model->assigned_to ?? $request->user()->id])->save();
            $this->tickets->tellCustomer($model, "Support replied: {$model->subject}", 'We replied to your support ticket. Open it to read the answer.');
        }

        $this->audit->record($internal ? 'support.ticket.noted' : 'support.ticket.replied', $request->user(), $model, [], $request->ip());

        return response()->json(['data' => $this->present($model, true)], 201);
    }

    public function update(Request $request, string $ticket): JsonResponse
    {
        $model = $this->find($ticket);
        $data = $request->validate(['status' => ['sometimes', 'in:open,pending,resolved,closed'], 'priority' => ['sometimes', 'in:low,normal,high'], 'assigned_to' => ['sometimes', 'nullable', 'string', 'max:40']]);

        if (array_key_exists('assigned_to', $data)) {
            $assignee = $data['assigned_to'] === null ? null : User::query()->where('ulid', $data['assigned_to'])->first();
            abort_if($data['assigned_to'] !== null && ($assignee === null || ! $assignee->can('support.tickets.manage')), 422, 'Choose a staff member who can handle support tickets.');
            $model->assigned_to = $assignee?->id;
            unset($data['assigned_to']);
        }

        $before = $model->status;
        $model->fill($data)->save();

        if ($before !== $model->status && in_array($model->status, ['resolved', 'closed'], true)) {
            $this->tickets->tellCustomer($model, "Ticket {$model->status}: {$model->subject}", "Your support ticket has been marked {$model->status}.");
        }

        $this->audit->record('support.ticket.updated', $request->user(), $model, ['status' => $model->status, 'priority' => $model->priority, 'assigned_to' => $model->assigned_to], $request->ip());

        return response()->json(['data' => $this->present($model, true)]);
    }

    public function file(string $ticket, string $file): StreamedResponse
    {
        return $this->tickets->download($this->find($ticket), $file, true);
    }

    private function find(string $ulid): SupportTicket
    {
        return SupportTicket::query()->with('user')->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(SupportTicket $t, bool $withMessages = false): array
    {
        $business = $t->business_id === null ? null : Business::query()->find($t->business_id);

        return [
            'id' => $t->ulid, 'subject' => $t->subject, 'category' => $t->category, 'status' => $t->status, 'priority' => $t->priority,
            'user' => ['id' => $t->user->ulid, 'name' => $t->user->name, 'email' => $t->user->email],
            'business' => $business === null ? null : ['id' => $business->ulid, 'name' => $business->name],
            'assigned_to' => $t->assigned_to === null ? null : User::query()->whereKey($t->assigned_to)->value('ulid'),
            'last_reply_at' => $t->last_reply_at, 'created_at' => $t->created_at,
        ] + ($withMessages ? ['messages' => $t->messages()->with(['attachments', 'author'])->orderBy('id')->get()->map(fn (SupportMessage $m): array => [
            'id' => $m->id, 'from' => $m->is_staff ? 'staff' : 'customer', 'author' => $m->author?->name, 'internal' => $m->is_internal, 'body' => $m->body, 'files' => $this->tickets->presentFiles($m), 'created_at' => $m->created_at,
        ])->all()] : []);
    }
}
