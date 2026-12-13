@php
    $money = fn (array $a) => $a['currency'].' '.(($n = $a['formatted']) !== '' && str_contains($n, '.') ? number_format((float) $n, strlen(substr(strrchr($n, '.'), 1))) : number_format((float) $n));
    $doc = $document;
    $title = $receipt ? 'Receipt' : ($doc['kind'] === 'quote' ? 'Quote' : 'Invoice');
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 36px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2330; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    h1 { font-size: 24px; margin: 0; color: #4f46e5; }
    h2 { font-size: 15px; margin: 0 0 4px; }
    .muted { color: #6b7080; }
    .right { text-align: right; }
    .meta { margin-top: 22px; border-top: 1px solid #dfe1ea; padding-top: 12px; }
    .lines { margin-top: 20px; }
    .lines th { text-align: left; border-bottom: 2px solid #dfe1ea; padding: 6px; color: #6b7080; font-size: 10px; }
    .lines td { border-bottom: 1px solid #dfe1ea; padding: 8px 6px; }
    .lines .num { text-align: right; white-space: nowrap; }
    .sums { width: 55%; margin-left: 45%; margin-top: 14px; }
    .sums td { padding: 4px 6px; }
    .grand td { font-weight: bold; font-size: 14px; border-top: 1px solid #dfe1ea; }
    .notes { margin-top: 24px; border-top: 1px dashed #dfe1ea; padding-top: 12px; }
    .void { color: #b3261e; font-weight: bold; }
</style>
</head>
<body>
    <table>
        <tr>
            <td>
                @if ($business['logo'])<img src="{{ $business['logo'] }}" style="max-width: 180px; max-height: 80px; margin-bottom: 8px;"><br>@endif
                <h2>{{ $business['name'] }}</h2>
                <div class="muted">
                    @foreach (array_filter([$business['address'], $business['city'], $business['phone'], $business['email'], $business['tax_number'] ? 'Tax number: '.$business['tax_number'] : null, $business['registration_number'] ? 'Registration: '.$business['registration_number'] : null]) as $line)
                        {{ $line }}<br>
                    @endforeach
                </div>
            </td>
            <td class="right">
                <h1>{{ $title }}</h1>
                <strong>{{ $receipt ? $receipt['receipt'] : $doc['number'] }}</strong>
                @if ($doc['state'] === 'void')<br><span class="void">CANCELLED</span>@endif
                @if (! $receipt && $doc['state'] === 'paid')<br><strong>PAID</strong>@endif
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td><span class="muted">{{ $receipt ? 'Received from' : 'For' }}</span><br><strong>{{ $customer['name'] }}</strong><br>{{ $customer['phone'] }}</td>
            <td class="right">
                <span class="muted">Date</span> {{ $day($receipt ? $receipt['happened_on'] : $doc['issue_date']) }}
                @if (! $receipt && $doc['due_date'])<br><span class="muted">{{ $doc['kind'] === 'quote' ? 'Valid until' : 'Pay by' }}</span> {{ $day($doc['due_date']) }}@endif
            </td>
        </tr>
    </table>

    @if ($receipt)
        <table class="lines">
            <tr><td>Amount received</td><td class="num"><strong>{{ $money($receipt['amount']) }}</strong></td></tr>
            <tr><td>For invoice</td><td class="num">{{ $doc['number'] }} ({{ $money($doc['total']) }})</td></tr>
            @if ($receipt['note'])<tr><td>Note</td><td class="num">{{ $receipt['note'] }}</td></tr>@endif
            <tr><td>Still to pay on this invoice</td><td class="num">{{ $money($doc['balance']) }}</td></tr>
        </table>
    @else
        <table class="lines">
            @php $lineTax = ! empty($doc['line_tax']); @endphp
            <tr><th>Description</th><th class="num">Qty</th><th class="num">Price</th>@if ($lineTax)<th>Tax</th>@endif<th class="num">Amount</th></tr>
            @foreach ($doc['items'] as $item)
                <tr><td>{{ $item['description'] }}</td><td class="num">{{ $item['quantity'] }}</td><td class="num">{{ $money($item['unit_price']) }}</td>@if ($lineTax)<td>{{ $item['tax_name'] }}@if ((float) $item['tax_rate'] > 0) {{ $item['tax_rate'] }}%@endif</td>@endif<td class="num">{{ $money($item['total']) }}</td></tr>
            @endforeach
        </table>
        @if ($lineTax && ! empty($doc['prices_include_tax']))<p class="muted">Prices include tax.</p>@endif
        <table class="sums">
            @if ($lineTax)
                @if ($doc['tax']['amount_minor'] > 0 || count($doc['tax_breakdown']) > 1)
                    <tr><td>Subtotal (without tax)</td><td class="right">{{ $money($doc['subtotal']) }}</td></tr>
                    @foreach ($doc['tax_breakdown'] as $t)
                        <tr><td>{{ $t['name'] }}@if ((float) $t['rate'] > 0) {{ $t['rate'] }}%@endif on {{ $money($t['net']) }}</td><td class="right">{{ $money($t['tax']) }}</td></tr>
                    @endforeach
                @endif
            @elseif ($doc['tax']['amount_minor'] > 0)
                <tr><td>Subtotal</td><td class="right">{{ $money($doc['subtotal']) }}</td></tr>
                <tr><td>Tax {{ $doc['tax_rate'] }}%</td><td class="right">{{ $money($doc['tax']) }}</td></tr>
            @endif
            <tr class="grand"><td>Total</td><td class="right">{{ $money($doc['total']) }}</td></tr>
            @if ($doc['kind'] === 'invoice' && $doc['paid']['amount_minor'] > 0)<tr><td>Paid</td><td class="right">{{ $money($doc['paid']) }}</td></tr>@endif
            @if ($doc['kind'] === 'invoice' && $doc['state'] !== 'void')<tr><td><strong>Balance to pay</strong></td><td class="right"><strong>{{ $money($doc['balance']) }}</strong></td></tr>@endif
        </table>
        @if ($doc['notes'])<div class="notes">{!! nl2br(e($doc['notes'])) !!}</div>@endif
    @endif
    @if (! $receipt && ! empty($doc['fiscal']))
        @php $fiscal = $doc['fiscal']; $cn = $fiscal['credit_note'] ?? null; @endphp
        <table class="notes">
            <tr>
                <td style="width: 110px;"><img src="{{ $fiscal['qr'] }}" style="width: 100px; height: 100px;"></td>
                <td>
                    <strong>Fiscal invoice</strong><br>
                    Verification code: <strong>{{ $fiscal['verification_code'] }}</strong><br>
                    Receipt no. {{ $fiscal['receipt_no'] }} · Fiscal day {{ $fiscal['fiscal_day'] }} · Device {{ $fiscal['device_id'] }}<br>
                    <span class="muted">Verify on ZIMRA: {{ $fiscal['verify_url'] }}</span>
                    @if ($cn)<br><br><strong>Credit note</strong> {{ implode('-', str_split(str_replace('-', '', $cn['verification_code']), 4)) }} (receipt no. {{ $cn['receipt_no'] }})@endif
                </td>
            </tr>
        </table>
    @endif
</body>
</html>
