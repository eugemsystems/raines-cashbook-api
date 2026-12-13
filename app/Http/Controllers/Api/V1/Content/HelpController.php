<?php

namespace App\Http\Controllers\Api\V1\Content;

use App\Http\Controllers\Controller;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public help centre: published articles only, no sign-in needed. */
class HelpController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = HelpCategory::query()->orderBy('sort')->orderBy('id')->get()->map(fn (HelpCategory $c): array => [
            'slug' => $c->slug, 'title' => $c->title,
            'articles' => HelpArticle::query()->where('category_id', $c->id)->where('is_published', true)->orderBy('sort')->orderBy('id')->get(['slug', 'title'])->map(fn ($a): array => ['slug' => $a->slug, 'title' => $a->title])->all(),
        ])->filter(fn (array $c): bool => $c['articles'] !== [])->values();

        return response()->json(['data' => $categories]);
    }

    public function show(string $slug): JsonResponse
    {
        $article = HelpArticle::query()->where('slug', $slug)->where('is_published', true)->firstOrFail();
        $category = HelpCategory::query()->find($article->category_id);

        return response()->json(['data' => ['slug' => $article->slug, 'title' => $article->title, 'body_md' => $article->body_md, 'category' => $category === null ? null : ['slug' => $category->slug, 'title' => $category->title], 'updated_at' => $article->updated_at]]);
    }

    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q']);

        return response()->json(['data' => self::searchArticles($q)]);
    }

    /**
     * Also used by the Coach's help tool. A plain LIKE search (title matches rank first); swap for full-text on PostgreSQL later.
     *
     * @return list<array{slug: string, title: string, excerpt: string}>
     */
    public static function searchArticles(string $q, int $limit = 10): array
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($q)).'%';

        $rows = HelpArticle::query()->where('is_published', true)
            ->where(fn ($w) => $w->whereRaw("lower(title) like ? escape '\\'", [$like])->orWhereRaw("lower(body_md) like ? escape '\\'", [$like]))
            ->orderByRaw("case when lower(title) like ? escape '\\' then 0 else 1 end", [$like])->orderBy('sort')->limit($limit)->get()
            ->map(fn (HelpArticle $a): array => ['slug' => $a->slug, 'title' => $a->title, 'excerpt' => mb_substr(trim((string) preg_replace('/\s+/', ' ', strip_tags($a->body_md))), 0, 240)])->all();

        return array_values($rows);
    }
}
