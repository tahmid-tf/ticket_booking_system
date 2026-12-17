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
        .where { margin-top: 4px; opacity: .9; }
        .details { margin: 12px 0 4px; }
        .column { padding: 0 22px; vertical-align: top; width: 50%; }
        .section { color: {{ config('brand.colors.primary') }}; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 4px; }
        .rows { border-collapse: collapse; }
        .rows td { padding: 2px 0; vertical-align: top; }
        .rows .label { width: 74px; padding: 3px 8px 0 0; }
        .muted { color: #71717a; font-weight: normal; font-size: 10px; }
        .organizer { border: 1px solid #e4e4e7; border-radius: 10px; padding: 10px 22px; margin-top: 14px; line-height: 1.5; }
        .organizer .value { font-size: 12px; margin-top: 2px; }
        .label { color: #71717a; font-size: 9px; text-transform: uppercase; letter-spacing: .5px; }
        .value { font-size: 11px; font-weight: bold; }
        .codes { text-align: center; border-top: 1px dashed #d4d4d8; padding: 18px; margin-top: 10px; }
        .short { font-family: DejaVu Sans Mono, monospace; font-size: 14px; letter-spacing: 3px; margin-top: 6px; }
        .notice { background: #fef2f2; border-left: 4px solid {{ config('brand.colors.primary') }}; color: #18181b; font-size: 11px; font-weight: bold; line-height: 1.5; padding: 10px 14px; margin-top: 14px; border-radius: 4px; }
        .note { color: #71717a; font-size: 9px; margin-top: 10px; line-height: 1.5; }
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
                <div class="where">
                    {{ $event->is_online ? __('Online event') : collect([$event->venue?->name, $event->venue?->address, $event->city?->name])->filter()->implode(', ') }}
                    @if ($item['doors'])
                        · {{ __('Doors open :time', ['time' => $item['doors']]) }}
                    @endif
                </div>
            </div>

            <table class="details">
                <tr>
                    <td class="column">
                        <div class="section">{{ __('Attendee') }}</div>
                        <table class="rows">
                            <tr><td class="label">{{ __('Name') }}</td><td class="value">{{ $item['attendee']['name'] ?? '—' }}</td></tr>
                            <tr><td class="label">{{ __('Phone') }}</td><td class="value">{{ $item['attendee']['phone'] ?? '—' }}</td></tr>
                            <tr><td class="label">{{ __('Email') }}</td><td class="value">{{ $item['attendee']['email'] ?? '—' }}</td></tr>
                            @if ($item['attendee']['booked_by'])
                                <tr><td class="label">{{ __('Booked by') }}</td><td class="value">{{ $item['attendee']['booked_by'] }}</td></tr>
                            @endif
                        </table>
                    </td>
                    <td class="column">
                        <div class="section">{{ __('Booking') }}</div>
                        <table class="rows">
                            <tr><td class="label">{{ __('Ticket') }}</td><td class="value">{{ $ticket->number }}</td></tr>
                            <tr><td class="label">{{ __('Order') }}</td><td class="value">{{ $ticket->order->reference }}</td></tr>
                            <tr>
                                <td class="label">{{ __('Paid') }}</td>
                                <td class="value">
                                    {{ $item['price']['paid'] ?? '—' }}
                                    @if ($item['price']['face'] ?? null)
                                        <span class="muted">({{ __(':price + fees', ['price' => $item['price']['face']]) }})</span>
                                    @endif
                                </td>
                            </tr>
                            <tr><td class="label">{{ __('Purchased') }}</td><td class="value">{{ $item['purchased'] ?? '—' }}</td></tr>
                            @if ($ticket->seat || config('features.gates'))
                                <tr><td class="label">{{ $ticket->seat ? __('Seat') : __('Gate') }}</td><td class="value">{{ $ticket->seat?->label ?? (implode(', ', $item['gates']) ?: __('Any')) }}</td></tr>
                            @endif
                        </table>
                    </td>
                </tr>
            </table>

            <div class="codes">
                @if (($ticket->status === \App\Enums\TicketStatus::Valid || $ticket->status === \App\Enums\TicketStatus::Used) && $item['qr'] === null)
                    <div class="live">{{ __('This event uses a live QR code that changes every 30 seconds. Open your ticket on your phone at the gate:') }}</div>
                    <div class="link">{{ $item['link'] }}</div>
                @elseif ($ticket->status === \App\Enums\TicketStatus::Valid || $ticket->status === \App\Enums\TicketStatus::Used)
                    <img src="{{ $item['qr'] }}" width="190" height="190" alt="">
                    <div style="margin-top: 14px"><img src="{{ $item['barcode'] }}" height="50" alt=""></div>
                    <div class="short">{{ $ticket->short_code }}</div>
                @else
                    <div class="void">{{ __('This ticket is no longer valid.') }}</div>
                @endif
            </div>
        </div>

        @if ($ticket->event->requires_id_check)
            <p class="id-check">{{ __('Bring a photo ID that matches the name on this ticket.') }}</p>
        @endif

        @php($organizer = $event->organization)
        @if ($organizer)
            <div class="organizer">
                <div class="label">{{ __('Organizer') }}</div>
                <div class="value">{{ $organizer->name }}</div>
                @if ($organizer->phone || $organizer->email)
                    <div>{{ __('Questions about the event?') }} {{ collect([$organizer->phone, $organizer->email])->filter()->implode(' · ') }}</div>
                @endif
            </div>
        @endif

        <div class="notice">
            {{ $event->rotating_qr ? __('This page is not your entry code, so a printout will not be accepted. Do not share your ticket link.') : __('Show this ticket on your phone or printed. Each code works once; do not share it or post it online.') }}
        </div>

        <p class="note">
            {{ config('brand.name') }} · {{ config('brand.support.email') }}
        </p>
    </div>
@endforeach
</body>
</html>
