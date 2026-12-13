<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Http\Resources\Api\V1\Cashbooks\TagResource;
use App\Models\Business;
use App\Models\Tag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class TagsController extends CashbookController
{
    public function index(Business $business): AnonymousResourceCollection
    {
        return TagResource::collection(Tag::query()->forBusiness($business)->orderBy('name')->get());
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $name = trim($request->validate(['name' => ['required', 'string', 'max:60']])['name']);

        if (Tag::query()->forBusiness($business)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            throw ValidationException::withMessages(['name' => 'You already have a tag with that name.']);
        }

        return (new TagResource(Tag::create(['business_id' => $business->id, 'name' => $name])->refresh()))->response()->setStatusCode(201);
    }

    public function destroy(Business $business, string $tag): Response
    {
        Tag::query()->forBusiness($business)->where('ulid', $tag)->firstOrFail()->delete();

        return response()->noContent();
    }
}
