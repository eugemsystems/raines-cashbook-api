<?php

namespace App\Http\Controllers\Api\V1\Admin\Content;

use App\Http\Controllers\Controller;
use App\Models\ChangelogEntry;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Staff CRUD for help categories, help articles and changelog entries. Permission `content.articles.manage` is on the routes. */
class ContentAdminController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function categories(): JsonResponse
    {
        return response()->json(['data' => HelpCategory::query()->orderBy('sort')->orderBy('id')->get()]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate(['slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9-]+$/', 'unique:help_categories,slug'], 'title' => ['required', 'string', 'max:150'], 'sort' => ['sometimes', 'integer', 'min:0']]);
        $category = HelpCategory::create($data);
        $this->audit->record('content.category.created', $request->user(), $category, ['slug' => $category->slug], $request->ip());

        return response()->json(['data' => $category], 201);
    }

    public function updateCategory(Request $request, HelpCategory $category): JsonResponse
    {
        $category->fill($request->validate(['slug' => ['sometimes', 'string', 'max:80', 'regex:/^[a-z0-9-]+$/', Rule::unique('help_categories', 'slug')->ignore($category->id)], 'title' => ['sometimes', 'string', 'max:150'], 'sort' => ['sometimes', 'integer', 'min:0']]))->save();
        $this->audit->record('content.category.updated', $request->user(), $category, [], $request->ip());

        return response()->json(['data' => $category]);
    }

    public function destroyCategory(Request $request, HelpCategory $category): JsonResponse
    {
        $this->audit->record('content.category.deleted', $request->user(), $category, ['slug' => $category->slug], $request->ip());
        $category->delete();

        return response()->json(null, 204);
    }

    public function articles(): JsonResponse
    {
        return response()->json(['data' => HelpArticle::query()->orderBy('category_id')->orderBy('sort')->orderBy('id')->get()]);
    }

    public function storeArticle(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:help_categories,id'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/', 'unique:help_articles,slug'],
            'title' => ['required', 'string', 'max:200'], 'body_md' => ['required', 'string', 'max:50000'],
            'is_published' => ['sometimes', 'boolean'], 'sort' => ['sometimes', 'integer', 'min:0'],
        ]);
        $article = HelpArticle::create($data);
        $this->audit->record('content.article.created', $request->user(), $article, ['slug' => $article->slug], $request->ip());

        return response()->json(['data' => $article], 201);
    }

    public function updateArticle(Request $request, HelpArticle $article): JsonResponse
    {
        $article->fill($request->validate([
            'category_id' => ['sometimes', 'integer', 'exists:help_categories,id'],
            'slug' => ['sometimes', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/', Rule::unique('help_articles', 'slug')->ignore($article->id)],
            'title' => ['sometimes', 'string', 'max:200'], 'body_md' => ['sometimes', 'string', 'max:50000'],
            'is_published' => ['sometimes', 'boolean'], 'sort' => ['sometimes', 'integer', 'min:0'],
        ]))->save();
        $this->audit->record('content.article.updated', $request->user(), $article, ['published' => $article->is_published], $request->ip());

        return response()->json(['data' => $article]);
    }

    public function destroyArticle(Request $request, HelpArticle $article): JsonResponse
    {
        $this->audit->record('content.article.deleted', $request->user(), $article, ['slug' => $article->slug], $request->ip());
        $article->delete();

        return response()->json(null, 204);
    }

    public function changelog(): JsonResponse
    {
        return response()->json(['data' => ChangelogEntry::query()->orderByDesc('id')->get()]);
    }

    public function storeEntry(Request $request): JsonResponse
    {
        $entry = ChangelogEntry::create($this->entryData($request));
        $this->audit->record('content.changelog.created', $request->user(), $entry, ['title' => $entry->title], $request->ip());

        return response()->json(['data' => $entry], 201);
    }

    public function updateEntry(Request $request, ChangelogEntry $entry): JsonResponse
    {
        $entry->fill($this->entryData($request, true))->save();
        $this->audit->record('content.changelog.updated', $request->user(), $entry, [], $request->ip());

        return response()->json(['data' => $entry]);
    }

    public function destroyEntry(Request $request, ChangelogEntry $entry): JsonResponse
    {
        $this->audit->record('content.changelog.deleted', $request->user(), $entry, ['title' => $entry->title], $request->ip());
        $entry->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function entryData(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'title' => [$req, 'string', 'max:200'], 'body_md' => [$req, 'string', 'max:20000'],
            'badge' => ['sometimes', 'nullable', Rule::in(['new', 'improved', 'fixed'])], 'published_at' => ['sometimes', 'nullable', 'date'],
        ]);
    }
}
