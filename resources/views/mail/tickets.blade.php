@php
    $primary = config('brand.colors.primary');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Your tickets for :event', ['event' => $event->title]) }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:Inter,'Hind Siliguri',Arial,sans-serif;color:#18181b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;">
                <tr>
                    <td style="background:{{ $primary }};color:#ffffff;padding:28px 28px 24px;">
                        <div style="font-size:14px;font-weight:bold;opacity:.9;">{{ config('brand.name') }}</div>
                        <h1 style="margin:12px 0 6px;font-size:22px;line-height:1.3;">
                            {{ $transferredFrom ? __(':name sent you a ticket', ['name' => $transferredFrom]) : __("You're going!") }}
                        </h1>
                        <div style="font-size:15px;">{{ $event->title }}</div>
                        <div style="font-size:14px;opacity:.9;margin-top:4px;">
                            {{ $event->dateRange('D, j M Y') }}
                            @if (! $event->is_online && $event->venue) · {{ $event->venue->name }} @endif
                        </div>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px 28px 8px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                            @foreach ($tickets as $ticket)
                                <tr>
                                    <td style="padding:10px 0;border-bottom:1px solid #f4f4f5;font-size:14px;">
                                        <strong>{{ $ticket->number }}</strong> · {{ $ticket->ticketType->name }}
                                        @if ($ticket->seat) · {{ __('Seat') }} {{ $ticket->seat->label }} @endif
                                        <div style="color:#71717a;font-size:13px;">{{ $ticket->holder_name }}</div>
                                    </td>
                                    <td align="right" style="padding:10px 0;border-bottom:1px solid #f4f4f5;font-family:monospace;font-size:13px;color:#52525b;">{{ $ticket->event->rotating_qr ? '' : $ticket->short_code }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding:20px 28px 8px;">
                        <a href="{{ $viewUrl }}" style="display:inline-block;background:{{ $primary }};color:#ffffff;text-decoration:none;font-weight:bold;padding:14px 28px;border-radius:10px;font-size:15px;">{{ __('View my tickets') }}</a>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 28px 28px;font-size:13px;color:#52525b;line-height:1.6;">
                        {{ $event->rotating_qr ? __('Open your tickets on your phone at the gate: the QR code there changes every 30 seconds, so printouts and screenshots will not work. Please do not share your ticket link.') : __('Your printable tickets are attached as a PDF. Show the QR code or barcode on your phone or on paper at the gate. Each code works once, so please do not share it.') }}
                        <div style="margin-top:12px;color:#a1a1aa;font-size:12px;">{{ __('Order :reference', ['reference' => $reference]) }} · {{ config('brand.support.email') }}</div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
