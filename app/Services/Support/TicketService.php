<?php

namespace App\Services\Support;

use App\Models\Attachment;
use App\Models\Business;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\SupportTicketNotification;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Messages and their files, shared by the customer and staff ticket endpoints. */
class TicketService
{
    /** @return array<string, list<mixed>> */
    public function fileRules(): array
    {
        $extensions = implode(',', (array) config('support.extensions'));

        return [
            'files' => ['sometimes', 'array', 'max:'.config('support.max_files'), function (string $attribute, mixed $value, Closure $fail): void {
                $bytes = array_sum(array_map(fn (mixed $f): int => $f instanceof UploadedFile ? (int) $f->getSize() : 0, (array) $value));

                if ($bytes > (int) config('support.max_total_kb') * 1024) {
                    $fail('The files together may not be larger than '.intdiv((int) config('support.max_total_kb'), 1024).' MB.');
                }
            }],
            'files.*' => ['file', 'max:'.config('support.max_file_kb'), 'extensions:'.$extensions, 'mimes:'.$extensions],
        ];
    }

    /** @return array<string, string> */
    public function fileMessages(): array
    {
        $types = implode(', ', (array) config('support.extensions'));

        return [
            'files.max' => 'Attach at most '.config('support.max_files').' files.',
            'files.*.max' => 'Each file may be up to '.intdiv((int) config('support.max_file_kb'), 1024).' MB.',
            'files.*.extensions' => "Allowed file types: {$types}.",
            'files.*.mimes' => "Allowed file types: {$types}.",
            'files.*.uploaded' => 'A file did not upload. It may be too large.',
        ];
    }

    /**
     * Saves a message with its files; nothing is left behind if any part fails.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function addMessage(SupportTicket $ticket, User $author, string $body, array $files = [], bool $staff = false, bool $internal = false): SupportMessage
    {
        $disk = (string) config('support.disk');
        $stored = [];

        try {
            return DB::transaction(function () use ($ticket, $author, $body, $files, $staff, $internal, $disk, &$stored): SupportMessage {
                $message = SupportMessage::create(['ticket_id' => $ticket->id, 'user_id' => $author->id, 'is_staff' => $staff, 'is_internal' => $internal, 'body' => $body]);

                foreach ($files as $file) {
                    $path = $file->store("support/{$ticket->ulid}", $disk);
                    throw_if($path === false, RuntimeException::class, 'Could not store the uploaded file.');
                    $stored[] = $path;

                    $message->attachments()->create([
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => $this->cleanName($file->getClientOriginalName()),
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'size' => (int) $file->getSize(),
                        'uploaded_by' => $author->id,
                    ]);
                }

                return $message;
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($stored);

            throw $e;
        }
    }

    /** @return list<array{id: string, name: string, size: int, type: string}> */
    public function presentFiles(SupportMessage $message): array
    {
        return array_values($message->attachments->map(fn (Attachment $a): array => [
            'id' => (string) $a->ulid, 'name' => $a->original_name, 'size' => $a->size, 'type' => $a->mime_type,
        ])->all());
    }

    /** Sends a file of this ticket. Customers never reach files on internal notes. */
    public function download(SupportTicket $ticket, string $file, bool $includeInternal): StreamedResponse
    {
        $attachment = Attachment::query()
            ->where('ulid', $file)
            ->where('attachable_type', (new SupportMessage)->getMorphClass())
            ->whereIn('attachable_id', $ticket->messages()->when(! $includeInternal, fn ($q) => $q->where('is_internal', false))->select('id'))
            ->firstOrFail();

        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404, 'This file is no longer available.');

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, ['Content-Type' => $attachment->mime_type, 'X-Content-Type-Options' => 'nosniff']);
    }

    public function tellCustomer(SupportTicket $ticket, string $subject, string $body): void
    {
        $this->quietly(fn () => $ticket->user->notify(new SupportTicketNotification($subject, $body, $this->customerUrl($ticket), ['mail', 'database'])));
    }

    /** The assigned agent hears about it; an unassigned ticket goes to everyone who handles support. */
    public function tellStaff(SupportTicket $ticket, string $subject, string $body): void
    {
        $this->quietly(function () use ($ticket, $subject, $body): void {
            $assignee = $ticket->assigned_to === null ? null : User::query()->find($ticket->assigned_to);
            $to = $assignee === null ? $this->agents() : collect([$assignee]);

            Notification::send($to, new SupportTicketNotification($subject, $body, url('/admin/support?ticket='.$ticket->ulid), ['database']));
        });
    }

    /**
     * Everyone who can work tickets: holders of the permission, and super-admins, who pass every check without holding it.
     *
     * @return Collection<int, User>
     */
    public function agents(): Collection
    {
        try {
            $holders = User::permission('support.tickets.manage')->get()->toBase();
        } catch (PermissionDoesNotExist) {
            $holders = collect();
        }

        $supers = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->get()->toBase();

        return $holders->concat($supers)->unique('id')->sortBy('name')->values();
    }

    private function customerUrl(SupportTicket $ticket): string
    {
        $base = rtrim((string) config('platform.client_url'), '/');
        $business = $ticket->business_id === null ? null : Business::query()->whereKey($ticket->business_id)->value('ulid');

        if ($base === '') {
            return '';
        }

        return $business === null ? $base.'/dashboard' : "{$base}/b/{$business}/contact?ticket={$ticket->ulid}";
    }

    /** A mail problem must never lose the message that was just saved. */
    private function quietly(Closure $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"\\\\\/]+/u', '_', $name));

        return mb_substr($name === '' ? 'file' : $name, -150);
    }
}
