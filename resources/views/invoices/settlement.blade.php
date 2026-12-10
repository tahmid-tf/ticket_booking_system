@php
    use App\Support\Money;

    $tz = config('brand.display_timezone');
    $money = fn (int $paisa) => ($paisa < 0 ? '−' : '').'BDT '.Money::format(abs($paisa), decimals: true, symbol: false);
    $organization = $settlement->organization;
    $event = $settlement->event;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Settlement statement') }} {{ $statement['number'] }}</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #18181b; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 28px 0 8px; }
        .muted { color: #71717a; }
        .brand { font-size: 18px; font-weight: bold; color: {{ config('brand.colors.primary') }}; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { vertical-align: top; padding: 0; }
        .lines td { padding: 7px 0; border-bottom: 1px solid #f4f4f5; }
        .lines .total td { border-top: 1px solid #18181b; border-bottom: 0; font-weight: bold; font-size: 13px; padding-top: 9px; }
        .num { text-align: right; }
        .invoice { margin-top: 30px; border: 1px solid #d4d4d8; border-radius: 6px; padding: 14px 16px; }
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
                <h1>{{ __('Settlement statement') }}</h1>
                <div>{{ $statement['number'] }}</div>
                <div class="muted">{{ __('Issued') }} {{ $settlement->created_at->timezone($tz)->format('j M Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="meta" style="margin-top: 24px">
        <tr>
            <td>
                <div class="muted">{{ __('Organizer') }}</div>
                <strong>{{ $organization->legal_name ?? $organization->name }}</strong><br>
                @if ($organization->tin)TIN: {{ $organization->tin }}<br>@endif
                @if ($organization->bin)BIN: {{ $organization->bin }}@endif
            </td>
            <td class="num">
                <div class="muted">{{ __('Event') }}</div>
                <strong>{{ $event?->title }}</strong><br>
                @if ($event?->starts_at){{ $event->starts_at->timezone($tz)->format('j M Y, g:i A') }}<br>@endif
                <span class="muted">{{ __('Period') }} {{ $settlement->period_start->timezone($tz)->format('j M Y') }} – {{ $settlement->period_end->timezone($tz)->format('j M Y') }}</span>
            </td>
        </tr>
    </table>

    <h2>{{ __('Your payout') }}</h2>
    <table class="lines">
        <tr><td>{{ __('Ticket sales') }} <span class="muted">({{ __(':orders orders, :tickets tickets', ['orders' => $statement['orders'], 'tickets' => $statement['tickets']]) }})</span></td><td class="num">{{ $money($settlement->gross) }}</td></tr>
        @if ($settlement->platform_fee > 0)
            <tr><td>{{ __('Platform fee (absorbed)') }}</td><td class="num">{{ $money(-$settlement->platform_fee) }}</td></tr>
        @endif
        @if ($settlement->gateway_fee > 0)
            <tr><td>{{ __('Payment processing (absorbed)') }}</td><td class="num">{{ $money(-$settlement->gateway_fee) }}</td></tr>
        @endif
        @if ($settlement->addons > 0)
            <tr><td>{{ __('Add-ons') }}</td><td class="num">{{ $money(-$settlement->addons) }}</td></tr>
        @endif
        <tr><td>{{ __('VAT on platform services') }}</td><td class="num">{{ $money(-$settlement->vat) }}</td></tr>
        @if ($settlement->refunds !== 0)
            <tr><td>{{ __('Refunds') }}</td><td class="num">{{ $money(-$settlement->refunds) }}</td></tr>
        @endif
        @if ($settlement->adjustments !== 0)
            <tr><td>{{ __('Adjustments') }}</td><td class="num">{{ $money($settlement->adjustments) }}</td></tr>
        @endif
        <tr class="total"><td>{{ __('Net payout') }}</td><td class="num">{{ $money($settlement->net) }}</td></tr>
    </table>

    @foreach ($settlement->payouts as $payout)
        <p class="muted">{{ __('Payout') }} {{ $money($payout->amount) }} · {{ $payout->status->value }}@if ($payout->paid_at) · {{ $payout->paid_at->timezone($tz)->format('j M Y') }} · {{ $payout->reference }}@endif</p>
    @endforeach

    <div class="invoice">
        <h2 style="margin-top: 0">{{ __('VAT invoice for platform services') }}</h2>
        <table class="lines">
            <tr><td>{{ __('Platform service fee on tickets sold') }}</td><td class="num">{{ $money($statement['service_fee']) }}</td></tr>
            @if ($statement['addons'] > 0)
                <tr><td>{{ __('Add-ons') }}</td><td class="num">{{ $money($statement['addons']) }}</td></tr>
            @endif
            <tr><td>{{ __('VAT') }}</td><td class="num">{{ $money($statement['vat']) }}</td></tr>
            <tr class="total"><td>{{ __('Total') }}</td><td class="num">{{ $money($statement['invoice_total']) }}</td></tr>
        </table>
    </div>

    <footer>{{ config('brand.legal.entity') }} · {{ config('brand.support.email') }} · {{ config('brand.support.phone') }}</footer>
</body>
</html>
