<?php

namespace App\Http\Controllers\Api\V1\Content;

use App\Http\Controllers\Controller;
use App\Models\ChangelogEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** "What's new": published changelog entries, with an unread count for the "New" badge. */
class WhatsNewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $readAt = DB::table('user_changelog_reads')->where('user_id', $request->user()->id)->value('last_read_at');
        $entries = ChangelogEntry::query()->whereNotNull('published_at')->where('published_at', '<=', now())->orderByDesc('published_at')->orderByDesc('id')->limit(50)->get();

        $items = $entries->map(fn (ChangelogEntry $e): array => [
            'id' => $e->id, 'title' => $e->title, 'body_md' => $e->body_md, 'badge' => $e->badge, 'published_at' => $e->published_at,
            'unread' => $readAt === null || $e->published_at === null || $e->published_at->gt($readAt),
        ]);

        return response()->json(['data' => $items, 'meta' => ['unread' => $items->where('unread', true)->count()]]);
    }

    public function markRead(Request $request): JsonResponse
    {
        DB::table('user_changelog_reads')->updateOrInsert(['user_id' => $request->user()->id], ['last_read_at' => now()]);

        return response()->json(['data' => ['unread' => 0]]);
    }
}
