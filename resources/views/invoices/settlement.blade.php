{{--
    A payout on paper: the calculation before it is paid, or the statement (with
    the VAT invoice for our services) once it is. App\Support\Payouts\SettlementStatement
    fills it; $statement is null before payment.
--}}
@php
    $tz = config('brand.display_timezone');
    $signed = fn (int $paisa) => ($paisa < 0 ? '−' : '').$money(abs($paisa));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 32px 40px 48px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #18181b; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 24px 0 4px; }
        .muted { color: #71717a; }
        .small { font-size: 9.5px; }
        .brand { font-size: 18px; font-weight: bold; color: {{ config('brand.colors.primary') }}; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { vertical-align: top; padding: 0; }
        .lines td { padding: 7px 0; border-bottom: 1px solid #f4f4f5; vertical-align: top; }
        .lines tr { page-break-inside: avoid; }
        .lines .formula { margin-top: 2px; color: #3f3f46; }
        .lines .total td { border-top: 1px solid #18181b; border-bottom: 0; font-weight: bold; font-size: 12px; padding-top: 9px; }
        .lines .total .formula { font-weight: normal; font-size: 11px; }
        .num { text-align: right; white-space: nowrap; }
        .invoice { margin-top: 26px; border: 1px solid #d4d4d8; border-radius: 6px; padding: 14px 16px; page-break-inside: avoid; }
        footer { position: fixed; bottom: -20px; left: 0; right: 0; font-size: 9px; color: #71717a; text-align: center; }
    </style>
</head>
<body>
    <footer>{{ config('brand.legal.entity') }} · {{ config('brand.support.email') }} · {{ config('brand.support.phone') }}</footer>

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
                <h1>{{ $title }}</h1>
                @if ($statement)
                    <div>{{ $statement['number'] }}</div>
                @endif
                <div class="muted">{{ $statement ? __('Issued') : __('As of') }} {{ $issuedAt->timezone($tz)->format('j M Y, g:i A') }}</div>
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
                <span class="muted">{{ __(':orders orders, :tickets tickets', ['orders' => $breakdown->orders, 'tickets' => $breakdown->tickets]) }}</span>
            </td>
        </tr>
    </table>

    @foreach ($sections as $section)
        <h2>{{ $section['title'] }}</h2>
        @if ($section['note'])
            <div class="muted small">{{ $section['note'] }}</div>
        @endif
        <table class="lines">
            @foreach ($section['rows'] as $row)
                <tr @class(['total' => $row['kind'] === 'total'])>
                    <td>
                        {{ $row['label'] }}
                        @foreach ($row['formulas'] as $formula)
                            <div class="formula">{{ $formula }}</div>
                        @endforeach
                        @if ($row['note'])
                            <div class="muted small">{{ $row['note'] }}</div>
                        @endif
                    </td>
                    <td class="num">{{ $signed($row['amount']) }}</td>
                </tr>
            @endforeach
        </table>
    @endforeach

    @if ($statement === null)
        <p class="muted">{{ __('This shows how the payout is worked out. It is not proof of payment. Refunds or late sales can still change the amount until it is paid.') }}</p>
    @else
        @foreach ($payouts as $payout)
            <p class="muted">
                {{ __('Paid') }} {{ $money($payout->amount) }}@if ($payout->paid_at) · {{ $payout->paid_at->timezone($tz)->format('j M Y') }}@endif
                @if ($payout->account) · {{ $payout->account->display_hint }}@endif
                @if ($payout->reference) · {{ __('Reference') }} {{ $payout->reference }}@endif
            </p>
        @endforeach

        <div class="invoice">
            <h2 style="margin-top: 0">{{ $statement['vat'] > 0 ? __('VAT invoice for platform services') : __('Invoice for platform services') }}</h2>
            <table class="lines">
                <tr><td>{{ __('Platform service fee on tickets sold') }}</td><td class="num">{{ $money($statement['service_fee']) }}</td></tr>
                @if ($statement['addons'] > 0)
                    <tr><td>{{ __('Add-ons') }}</td><td class="num">{{ $money($statement['addons']) }}</td></tr>
                @endif
                @if ($statement['vat'] > 0)
                    <tr><td>{{ __('VAT') }}</td><td class="num">{{ $money($statement['vat']) }}</td></tr>
                @endif
                <tr class="total"><td>{{ __('Total') }}</td><td class="num">{{ $money($statement['invoice_total']) }}</td></tr>
            </table>
        </div>
    @endif
</body>
</html>
