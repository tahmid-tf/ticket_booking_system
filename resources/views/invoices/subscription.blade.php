@php
    use App\Support\Money;

    $tz = config('brand.display_timezone');
    $money = fn (int $paisa) => 'BDT '.Money::format($paisa, decimals: true, symbol: false);
    $organization = $invoice->organization;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Invoice') }} {{ $invoice->number }}</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #18181b; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .muted { color: #71717a; }
        .brand { font-size: 18px; font-weight: bold; color: {{ config('brand.colors.primary') }}; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { vertical-align: top; padding: 0; }
        .lines { margin-top: 28px; }
        .lines th { text-align: left; border-bottom: 1px solid #d4d4d8; padding: 8px 0; font-size: 10px; text-transform: uppercase; color: #71717a; }
        .lines td { padding: 10px 0; border-bottom: 1px solid #f4f4f5; }
        .num { text-align: right; }
        .totals { margin-top: 12px; width: 45%; margin-left: 55%; }
        .totals td { padding: 4px 0; }
        .grand td { border-top: 1px solid #18181b; font-weight: bold; font-size: 13px; padding-top: 8px; }
        .status { display: inline-block; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 10px; text-transform: uppercase; }
        .paid { background: #dcfce7; color: #166534; }
        .open { background: #fef3c7; color: #92400e; }
        footer { position: fixed; bottom: 0; left: 0; right: 0; font-size: 9px; color: #71717a; text-align: center; }
    </style>
</head>
<body>
    <table class="meta">
        <tr>
            <td>
                <div class="brand">{{ config('brand.name') }}</div>
                <div class="muted">{{ config('brand.legal.entity') }}<br>{{ config('brand.legal.address') }}</div>
                @if (config('brand.legal.bin'))
                    <div class="muted">BIN: {{ config('brand.legal.bin') }}</div>
                @endif
            </td>
            <td class="num">
                <h1>{{ $invoice->status === \App\Enums\InvoiceStatus::Paid ? __('Tax invoice') : __('Invoice') }}</h1>
                <div>{{ $invoice->number }}</div>
                <div class="muted">{{ __('Issued') }} {{ $invoice->created_at->timezone($tz)->format('j M Y') }}</div>
                <div style="margin-top: 6px">
                    <span class="status {{ $invoice->status->value === 'paid' ? 'paid' : 'open' }}">{{ $invoice->status->value }}</span>
                </div>
            </td>
        </tr>
    </table>

    <table class="meta" style="margin-top: 28px">
        <tr>
            <td>
                <div class="muted">{{ __('Billed to') }}</div>
                <strong>{{ $organization->legal_name ?? $organization->name }}</strong><br>
                @if ($organization->email){{ $organization->email }}<br>@endif
                @if ($organization->tin)TIN: {{ $organization->tin }}<br>@endif
                @if ($organization->bin)BIN: {{ $organization->bin }}@endif
            </td>
            <td class="num">
                @if ($invoice->paid_at)
                    <div class="muted">{{ __('Paid') }}</div>
                    {{ $invoice->paid_at->timezone($tz)->format('j M Y, g:i A') }}<br>
                    {{ $invoice->gateway?->getLabel() }} · {{ $invoice->gateway_txn_id }}
                @elseif ($invoice->due_at)
                    <div class="muted">{{ __('Due') }}</div>
                    {{ $invoice->due_at->timezone($tz)->format('j M Y') }}
                @endif
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th>{{ __('Description') }}</th>
                <th class="num">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $invoice->description }}</td>
                <td class="num">{{ $money($invoice->subtotal + $invoice->credit) }}</td>
            </tr>
            @if ($invoice->credit > 0)
                <tr>
                    <td>{{ __('Credit for unused time on your previous plan') }}</td>
                    <td class="num">−{{ $money($invoice->credit) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ __('Subtotal') }}</td><td class="num">{{ $money($invoice->subtotal) }}</td></tr>
        @if ($invoice->vat > 0)
            <tr><td>{{ __('VAT') }}</td><td class="num">{{ $money($invoice->vat) }}</td></tr>
        @endif
        <tr class="grand"><td>{{ __('Total') }}</td><td class="num">{{ $money($invoice->total) }}</td></tr>
    </table>

    <footer>{{ config('brand.legal.entity') }} · {{ config('brand.support.email') }} · {{ config('brand.support.phone') }}</footer>
</body>
</html>
