<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Business;
use App\Models\CoachConversation;
use App\Models\CoachMessage;
use App\Services\Businesses\BusinessAccess;
use App\Services\Coach\CoachService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Ask Coach: a user's own conversations about one business. Needs the `coach.use` capability. */
class CoachController extends Controller
{
    public function __construct(private readonly BusinessAccess $access, private readonly CoachService $coach) {}

    public function suggestions(Request $request, Business $business): JsonResponse
    {
        $this->allow($request, $business);

        return response()->json(['data' => config('coach.suggestions'), 'meta' => ['enabled' => $this->coach->enabledFor($business), 'available' => CoachService::availability($business), 'daily_limit' => (int) config('coach.daily_limit_per_business', 0) ?: null, 'used_today' => $this->coach->askedToday($business), 'monthly_limit' => null, 'used' => $this->coach->usedThisMonth($business)]]);
    }

    public function index(Request $request, Business $business): JsonResponse
    {
        $this->allow($request, $business);
        $items = CoachConversation::query()->forBusiness($business)->where('user_id', $request->user()->id)->orderByDesc('updated_at')->limit(100)->get();

        return response()->json(['data' => $items->map(fn (CoachConversation $c): array => $this->present($c, $business))]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $this->allow($request, $business);
        $data = $request->validate(['book_id' => ['sometimes', 'nullable', 'string', 'max:40']]);
        $book = null;

        if (filled($data['book_id'] ?? null)) {
            $book = Book::query()->forBusiness($business)->where('ulid', $data['book_id'])->first();
            abort_if($book === null || ! $this->access->canAccessBook($request->user(), $business, $book), 404);
        }

        $c = CoachConversation::create(['business_id' => $business->id, 'user_id' => $request->user()->id, 'book_id' => $book?->id]);

        return response()->json(['data' => $this->present($c, $business)], 201);
    }

    public function show(Request $request, Business $business, string $conversation): JsonResponse
    {
        $this->allow($request, $business);
        $c = $this->find($request, $business, $conversation);

        return response()->json(['data' => $this->present($c, $business) + ['messages' => $c->messages()->orderBy('id')->get()->map(fn (CoachMessage $m): array => $this->message($m))->all()]]);
    }

    public function destroy(Request $request, Business $business, string $conversation): JsonResponse
    {
        $this->allow($request, $business);
        $this->find($request, $business, $conversation)->delete();

        return response()->json(null, 204);
    }

    public function ask(Request $request, Business $business, string $conversation): JsonResponse
    {
        $this->allow($request, $business);
        $c = $this->find($request, $business, $conversation);
        $data = $request->validate(['message' => ['required', 'string', 'min:1', 'max:'.(int) config('coach.max_question_chars', 1000)]]);

        $pair = $this->coach->ask($c, $business, $request->user(), trim($data['message']), $request->ip());

        return response()->json(['data' => ['user' => $this->message($pair['user']), 'assistant' => $this->message($pair['assistant'])]], 201);
    }

    /** Switch Coach off (or on) for the whole business. */
    public function settings(Request $request, Business $business): JsonResponse
    {
        abort_unless($this->access->can($request->user(), $business, 'business.update'), 403, 'You do not have permission to do that.');
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $business->forceFill(['settings' => array_merge($business->settings ?? [], ['coach_enabled' => (bool) $data['enabled']])])->save();

        return response()->json(['data' => ['enabled' => $this->coach->enabledFor($business)]]);
    }

    private function allow(Request $request, Business $business): void
    {
        abort_unless($this->access->can($request->user(), $business, 'coach.use'), 403, 'You do not have permission to do that.');
    }

    private function find(Request $request, Business $business, string $ulid): CoachConversation
    {
        return CoachConversation::query()->forBusiness($business)->where('user_id', $request->user()->id)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(CoachConversation $c, Business $business): array
    {
        return ['id' => $c->ulid, 'title' => $c->title, 'book_id' => $c->book_id === null ? null : Book::query()->forBusiness($business)->whereKey($c->book_id)->value('ulid'), 'updated_at' => $c->updated_at];
    }

    /** @return array<string, mixed> */
    private function message(CoachMessage $m): array
    {
        return ['id' => $m->id, 'role' => $m->role, 'content' => $m->content, 'created_at' => $m->created_at];
    }
}
