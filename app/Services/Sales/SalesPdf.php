<?php

namespace App\Services\Sales;

use App\Models\Business;
use App\Models\SalesDocument;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class SalesPdf
{
    public function __construct(private readonly SalesPresenter $presenter) {}

    /** @param string $receiptId a payment's id for its receipt, or empty for the document itself */
    public function response(Business $business, SalesDocument $document, string $receiptId = ''): Response
    {
        $data = $this->presenter->shared($business, $document);
        $receipt = $receiptId === '' ? null : collect($data['document']['payments'])->firstWhere('id', $receiptId);
        abort_if($receiptId !== '' && $receipt === null, 404);

        $options = new Options;
        $options->set('isRemoteEnabled', false); // never fetch anything over the network while rendering
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->setPaper('a4');
        $pdf->loadHtml(view('sales.pdf', $data + ['receipt' => $receipt, 'day' => fn (string $d): string => Carbon::parse($d)->format('d M Y')])->render());
        $pdf->render();
        $name = $receipt['receipt'] ?? $data['document']['number'];

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename={$name}.pdf", 'Cache-Control' => 'no-store']);
    }
}
