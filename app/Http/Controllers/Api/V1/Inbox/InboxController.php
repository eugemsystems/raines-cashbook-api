<?php

namespace App\Http\Controllers\Api\V1\Inbox;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Business;
use App\Models\Entry;
use App\Models\InboxItem;
use App\Models\InboxSetting;
use App\Services\Businesses\BusinessAccess;
use App\Services\Inbox\InboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The review queue for things that arrived by email, WhatsApp or upload. `entries.create` to work the queue, `books.manage` for settings. */
class InboxController extends Controller
{
    public function __construct(private readonly BusinessAccess $access, private readonly InboxService $inbox) {}

    public function index(Request $request, Business $business): JsonResponse
    {
        $this->can($request, $business, 'entries.create');
        $data = $request->validate(['status' => ['sometimes', Rule::in(['needs_review', 'accepted', 'rejected', 'all'])]]);
        $q = InboxItem::query()->forBusiness($business)->orderByDesc('id');
        ($data['status'] ?? 'needs_review') === 'all' || $q->where('status', $data['status'] ?? 'needs_review');
        $rows = $q->paginate(50);

        return response()->json(['data' => $rows->getCollection()->map(fn (InboxItem $i): array => $this->present($i))->values(), 'meta' => ['total' => $rows->total(), 'pending' => InboxItem::query()->forBusiness($business)->where('status', 'needs_review')->count()]]);
    }

    public function show(Request $request, Business $business, string $item): JsonResponse
    {
        $this->can($request, $business, 'entries.create');

        return response()->json(['data' => $this->present($this->find($business, $item))]);
    }

    public function file(Request $request, Business $business, string $item): StreamedResponse
    {
        $this->can($request, $business, 'entries.create');
        $i = $this->find($business, $item);
        abort_if($i->file_path === null || ! Storage::disk('local')->exists($i->file_path), 404);

        return Storage::disk('local')->response($i->file_path, $i->file_name, ['Content-Type' => (string) $i->file_mime, 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'attachment; filename="'.addslashes((string) $i->file_name).'"']);
    }

    public function upload(Request $request, Business $business): JsonResponse
    {
        $this->can($request, $business, 'entries.create');
        $this->can($request, $business, 'operations.manage');
        $request->validate(['file' => ['required', 'file', 'max:5120']]);
        $f = $request->file('file');
        $item = $this->inbox->ingest($business, 'upload', $request->user()->email, $f->getClientOriginalName(), null, ['bytes' => (string) file_get_contents($f->getRealPath()), 'mime' => (string) $f->getMimeType(), 'name' => $f->getClientOriginalName()]);

        return response()->json(['data' => $this->present($item)], 201);
    }

    public function update(Request $request, Business $business, string $item): JsonResponse
    {
        $this->can($request, $business, 'entries.create');
        $this->can($request, $business, 'operations.manage');
        $data = $request->validate([
            'vendor' => ['sometimes', 'nullable', 'string', 'max:120'], 'date' => ['sometimes', 'nullable', 'date_format:Y-m-d'], 'currency' => ['sometimes', 'string', 'size:3'],
            'total' => ['sometimes', 'nullable', 'regex:/^\d{1,12}(\.\d{1,4})?$/'], 'tax' => ['sometimes', 'nullable', 'regex:/^\d{1,12}(\.\d{1,4})?$/'],
        ]);
        isset($data['currency']) && $data['currency'] = strtoupper($data['currency']);

        return response()->json(['data' => $this->present($this->inbox->edit($this->find($business, $item), $data))]);
    }

    public function accept(Request $request, Business $business, string $item): JsonResponse
    {
        $this->can($request, $business, 'entries.create');
        $this->can($request, $business, 'operations.manage');
        $data = $request->validate([
            'book_id' => ['sometimes', 'string', 'max:40'], 'account_id' => ['sometimes', 'string', 'max:40'], 'type' => ['sometimes', Rule::in(['in', 'out'])],
            'category_id' => ['sometimes', 'nullable', 'string', 'max:40'], 'contact_id' => ['sometimes', 'nullable', 'string', 'max:40'], 'payment_mode_id' => ['sometimes', 'nullable', 'string', 'max:40'], 'remarks' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        return response()->json(['data' => $this->present($this->inbox->accept($business, $request->user(), $this->find($business, $item), $data, $request->ip()))]);
    }

    public function reject(Request $request, Business $business, string $item): JsonResponse
    {
        $this->can($request, $business, 'entries.create');
        $this->can($request, $business, 'operations.manage');

        return response()->json(['data' => $this->present($this->inbox->reject($business, $request->user(), $this->find($business, $item), $request->ip()))]);
    }

    public function settings(Request $request, Business $business): JsonResponse
    {
        $this->can($request, $business, 'books.manage');

        return response()->json(['data' => $this->presentSettings($this->inbox->settings($business))]);
    }

    public function updateSettings(Request $request, Business $business): JsonResponse
    {
        $this->can($request, $business, 'books.manage');
        $data = $request->validate([
            'email_enabled' => ['sometimes', 'boolean'], 'whatsapp_enabled' => ['sometimes', 'boolean'], 'auto_accept' => ['sometimes', 'boolean'],
            'auto_accept_confidence' => ['sometimes', 'numeric', 'between:0.5,1'], 'allowed_senders' => ['sometimes', 'array', 'max:20'], 'allowed_senders.*' => ['email', 'max:190'],
            'default_book_id' => ['sometimes', 'nullable', 'string', 'max:40'],
        ]);
        $s = $this->inbox->settings($business);

        if (array_key_exists('default_book_id', $data)) {
            $data['default_book_id'] = $data['default_book_id'] === null ? null : (Book::query()->forBusiness($business)->where('ulid', $data['default_book_id'])->value('id') ?? abort(422, 'Unknown book.'));
        }

        $s->update($data);

        return response()->json(['data' => $this->presentSettings($s->refresh())]);
    }

    public function rotate(Request $request, Business $business): JsonResponse
    {
        $this->can($request, $business, 'books.manage');

        return response()->json(['data' => $this->presentSettings($this->inbox->rotateAddress($business))]);
    }

    private function find(Business $business, string $ulid): InboxItem
    {
        return InboxItem::query()->forBusiness($business)->where('ulid', $ulid)->firstOrFail();
    }

    private function can(Request $request, Business $business, string $capability): void
    {
        abort_unless($this->access->can($request->user(), $business, $capability), 403, 'You do not have permission to do that.');
    }

    /** @return array<string, mixed> */
    private function present(InboxItem $i): array
    {
        return [
            'id' => $i->ulid, 'channel' => $i->channel, 'sender' => $i->sender, 'subject' => $i->subject, 'status' => $i->status, 'extracted' => $i->extracted,
            'confidence' => (float) $i->confidence, 'note' => $i->note, 'has_file' => $i->file_path !== null, 'file_name' => $i->file_name, 'file_mime' => $i->file_mime,
            'entry_id' => $i->entry_id === null ? null : Entry::query()->whereKey($i->entry_id)->value('ulid'), 'received_at' => $i->created_at,
        ];
    }

    /** @return array<string, mixed> */
    private function presentSettings(InboxSetting $s): array
    {
        return [
            'email_address' => $this->inbox->emailAddress($s),
            // False while INBOX_EMAIL_DOMAIN is still the placeholder, so the app does not show an address that cannot receive mail.
            'email_ready' => ! str_ends_with((string) config('inbox.email_domain'), 'example.com'),
            // WhatsApp needs the Meta credentials on the server, and the person's own number on their profile to be recognised.
            'whatsapp_ready' => (string) config('services.whatsapp.app_secret') !== '' && (string) config('services.whatsapp.token') !== '',
            'whatsapp_number' => ((string) config('services.whatsapp.number')) ?: null,
            'email_enabled' => $s->email_enabled, 'whatsapp_enabled' => $s->whatsapp_enabled, 'allowed_senders' => $s->allowed_senders ?? [],
            'auto_accept' => $s->auto_accept, 'auto_accept_confidence' => (float) $s->auto_accept_confidence,
            'default_book_id' => $s->default_book_id === null ? null : Book::query()->whereKey($s->default_book_id)->value('ulid'),
        ];
    }
}
