<?php

namespace App\Http\Controllers\Api\V1\Cashbooks;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\SalesDocument;
use App\Services\Sales\SalesPdf;
use App\Services\Sales\SalesPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What a customer sees from the link they were sent. No sign-in: the 40 character token is the permission, and
 * only what is printed on the document is given out.
 */
class SharedDocumentController extends Controller
{
    public function __construct(private readonly SalesPresenter $presenter, private readonly SalesPdf $printer) {}

    public function show(string $token): JsonResponse
    {
        [$business, $document] = $this->find($token);

        return response()->json(['data' => $this->presenter->shared($business, $document)]);
    }

    public function pdf(Request $request, string $token): Response
    {
        [$business, $document] = $this->find($token);

        return $this->printer->response($business, $document, (string) $request->query('receipt', ''));
    }

    /** @return array{0: Business, 1: SalesDocument} */
    private function find(string $token): array
    {
        $document = SalesDocument::query()->withoutGlobalScope('business')->where('share_token', $token)->where('share_enabled', true)->firstOrFail();

        return [Business::query()->findOrFail($document->business_id), $document];
    }
}
