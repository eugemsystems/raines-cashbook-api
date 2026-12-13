@php
    $money = fn ($amount, string $currency) => $currency.' '.number_format((float) $amount, 2);
    $number = $invoice->number ?: '…'.strtoupper(substr($invoice->ulid, -6));
    $what = $invoice->plan
        ? $invoice->plan->name.' plan'
        : ($invoice->kind === \App\Models\Invoice::KIND_ADJUSTMENT ? 'Plan change' : 'Subscription');
    $showUsd = $invoice->usd_amount !== null && $invoice->currency !== 'USD';
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 40px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2330; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    h1 { font-size: 26px; margin: 0; color: #4f46e5; }
    h2 { font-size: 16px; margin: 0 0 4px; }
    .muted { color: #6b7080; }
    .right { text-align: right; }
    .meta { margin-top: 26px; border-top: 1px solid #dfe1ea; padding-top: 14px; }
    .meta td { padding-right: 16px; }
    .label { font-size: 9px; text-transform: uppercase; letter-spacing: .5px; color: #6b7080; }
    .lines { margin-top: 24px; }
    .lines th { text-align: left; border-bottom: 2px solid #dfe1ea; padding: 6px; color: #6b7080; font-size: 10px; }
    .lines td { border-bottom: 1px solid #dfe1ea; padding: 10px 6px; }
    .lines .num { text-align: right; white-space: nowrap; }
    .sums { width: 50%; margin-left: 50%; margin-top: 14px; }
    .sums td { padding: 4px 6px; }
    .grand td { font-weight: bold; font-size: 14px; border-top: 1px solid #dfe1ea; padding-top: 8px; }
    .stamp { display: inline-block; margin-top: 8px; padding: 4px 12px; border: 2px solid #15803d; color: #15803d; font-weight: bold; font-size: 13px; border-radius: 4px; }
    .stamp.due { border-color: #b45309; color: #b45309; }
    .foot { margin-top: 36px; border-top: 1px dashed #dfe1ea; padding-top: 12px; }
</style>
</head>
<body>
<table>
    <tr>
        <td>
            <h2>{{ $seller }}</h2>
            <div class="muted">Subscription invoice</div>
        </td>
        <td class="right">
            <h1>Invoice</h1>
            <div><b>{{ $number }}</b></div>
            <div class="stamp {{ $paid ? '' : 'due' }}">{{ $paid ? 'PAID' : strtoupper($invoice->status->value === 'pending' ? 'unpaid' : $invoice->status->value) }}</div>
        </td>
    </tr>
</table>

<table class="meta">
    <tr>
        <td style="width: 34%">
            <div class="label">Billed to</div>
            <div><b>{{ $invoice->account->name }}</b></div>
            @if ($owner)
                @if ($owner->name !== $invoice->account->name)
                    <div>{{ $owner->name }}</div>
                @endif
                <div class="muted">{{ $owner->email }}</div>
            @endif
        </td>
        <td style="width: 22%">
            <div class="label">Invoice date</div>
            <div>{{ $invoice->created_at->format('d M Y') }}</div>
        </td>
        <td style="width: 22%">
            <div class="label">{{ $paid ? 'Paid on' : 'Status' }}</div>
            <div>{{ $paid ? $invoice->paid_at?->format('d M Y') : ucfirst($invoice->status->value) }}</div>
        </td>
        <td style="width: 22%">
            <div class="label">Payment method</div>
            <div>{{ $method }}</div>
            @if ($invoice->manual_reference)
                <div class="muted">Ref: {{ $invoice->manual_reference }}</div>
            @endif
        </td>
    </tr>
</table>

<table class="lines">
    <thead>
        <tr><th>Description</th><th>Period</th><th class="num">Amount</th></tr>
    </thead>
    <tbody>
        <tr>
            <td><b>{{ $what }}</b>@if ($invoice->plan?->description)<div class="muted">{{ $invoice->plan->description }}</div>@endif</td>
            <td>{{ $invoice->paid_until ? 'Until '.$invoice->paid_until->format('d M Y') : '—' }}</td>
            <td class="num">{{ $money($invoice->amount, $invoice->currency) }}</td>
        </tr>
    </tbody>
</table>

<table class="sums">
    <tr><td>Subtotal</td><td class="right">{{ $money($invoice->amount, $invoice->currency) }}</td></tr>
    @if ($showUsd)
        <tr><td class="muted">In US dollars</td><td class="right muted">{{ $money($invoice->usd_amount, 'USD') }}</td></tr>
    @endif
    <tr class="grand"><td>{{ $paid ? 'Total paid' : 'Total due' }}</td><td class="right">{{ $money($invoice->amount, $invoice->currency) }}</td></tr>
</table>

<div class="foot muted">
    Thank you for using {{ $seller }}. You can see all your invoices under Subscription &amp; Billing.
</div>
</body>
</html>
