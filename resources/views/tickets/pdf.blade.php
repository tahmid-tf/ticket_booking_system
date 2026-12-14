<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Your tickets') }}</title>
    <style>
        @page { margin: 36px 44px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #18181b; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .brand { font-size: 16px; font-weight: bold; color: {{ config('brand.colors.primary') }}; }
        .head { background: {{ config('brand.colors.primary') }}; color: #fff; padding: 18px 22px; border-radius: 10px 10px 0 0; }
        .type { font-size: 10px; text-transform: uppercase; letter-spacing: 1px; opacity: .85; }
        h1 { font-size: 20px; margin: 4px 0; }
        .card { border: 1px solid #e4e4e7; border-radius: 10px; margin-top: 14px; }
        .details { width: 100%; border-collapse: collapse; }
        .details td { padding: 10px 22px; vertical-align: top; width: 50%; }
        .label { color: #71717a; font-size: 9px; text-transform: uppercase; letter-spacing: .5px; }
        .value { font-size: 12px; font-weight: bold; margin-top: 2px; }
        .codes { text-align: center; border-top: 1px dashed #d4d4d8; padding: 24px; }
        .short { font-family: DejaVu Sans Mono, monospace; font-size: 14px; letter-spacing: 3px; margin-top: 6px; }
        .note { color: #71717a; font-size: 9px; margin-top: 18px; line-height: 1.5; }
        .void { color: #b91c1c; font-weight: bold; font-size: 14px; }
        .live { font-size: 12px; line-height: 1.5; max-width: 260px; margin: 0 auto; }
        .link { font-family: DejaVu Sans Mono, monospace; font-size: 9px; margin-top: 8px; word-break: break-all; }
        .id-check { font-weight: bold; font-size: 11px; margin-top: 14px; }
    </style>
</head>
<body>
@foreach ($tickets as $item)
    @php($ticket = $item['ticket'])
    @php($event = $ticket->event)
    <div class="page">
        <div class="brand">{{ config('brand.name') }}</div>

        <div class="card">
            <div class="head">
                <div class="type">{{ $ticket->ticketType->name }}</div>
                <h1>{{ $event->title }}</h1>
                <div>{{ $event->dateRange('l, j F Y') }}</div>
            </div>

            <table class="details">
                <tr>
                    <td>
                        <div class="label">{{ __('Venue') }}</div>
                        <div class="value">{{ $event->is_online ? __('Online event') : ($event->venue?->name ?? '—') }}</div>
                        @if (! $event->is_online && $event->venue?->address)
                            <div>{{ $event->venue->address }}{{ $event->city ? ', '.$event->city->name : '' }}</div>
                        @endif
                    </td>
                    <td>
                        <div class="label">{{ __('Name') }}</div>
                        <div class="value">{{ $ticket->holder_name ?? '—' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="label">{{ __('Ticket number') }}</div>
                        <div class="value">{{ $ticket->number }}</div>
                    </td>
                    <td>
                        <div class="label">{{ __('Order') }}</div>
                        <div class="value">{{ $ticket->order->reference }}</div>
                    </td>
                </tr>
                @if ($ticket->seat || config('features.gates'))
                    <tr>
                        <td>
                            <div class="label">{{ $ticket->seat ? __('Seat') : __('Gate') }}</div>
                            <div class="value">{{ $ticket->seat?->label ?? (implode(', ', $item['gates']) ?: __('Any')) }}</div>
                        </td>
                        <td></td>
                    </tr>
                @endif
            </table>

            <div class="codes">
                @if (($ticket->status === \App\Enums\TicketStatus::Valid || $ticket->status === \App\Enums\TicketStatus::Used) && $item['qr'] === null)
                    <div class="live">{{ __('This event uses a live QR code that changes every 30 seconds. Open your ticket on your phone at the gate:') }}</div>
                    <div class="link">{{ $item['link'] }}</div>
                @elseif ($ticket->status === \App\Enums\TicketStatus::Valid || $ticket->status === \App\Enums\TicketStatus::Used)
                    <img src="{{ $item['qr'] }}" width="190" height="190" alt="">
                    <div style="margin-top: 18px"><img src="{{ $item['barcode'] }}" height="56" alt=""></div>
                    <div class="short">{{ $ticket->short_code }}</div>
                @else
                    <div class="void">{{ __('This ticket is no longer valid.') }}</div>
                @endif
            </div>
        </div>

        @if ($ticket->event->requires_id_check)
            <p class="id-check">{{ __('Bring a photo ID that matches the name on this ticket.') }}</p>
        @endif

        <p class="note">
            {{ $event->rotating_qr ? __('This page is not your entry code, so a printout will not be accepted. Do not share your ticket link.') : __('Show this ticket on your phone or printed. Each code works once; do not share it or post it online.') }}<br>
            {{ config('brand.name') }} · {{ config('brand.support.email') }}
        </p>
    </div>
@endforeach
</body>
</html>
