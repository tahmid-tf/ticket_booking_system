@php
    $tz = config('brand.display_timezone');
    $primary = config('brand.colors.primary');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $event->title }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:Inter,'Hind Siliguri',Arial,sans-serif;color:#18181b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;">
                <tr>
                    <td style="background:{{ $primary }};color:#ffffff;padding:24px 28px;">
                        <div style="font-size:13px;opacity:.9;">{{ __('Update from :organizer', ['organizer' => $organization->name]) }}</div>
                        <div style="font-size:18px;font-weight:bold;margin-top:6px;">{{ $event->title }}</div>
                        @if ($event->starts_at)
                            <div style="font-size:14px;opacity:.9;margin-top:4px;">{{ $event->starts_at->timezone($tz)->format('D, j M Y · g:i A') }}</div>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="padding:28px;font-size:15px;line-height:1.6;">{!! nl2br(e($body)) !!}</td>
                </tr>
                <tr>
                    <td style="padding:0 28px 24px;font-size:12px;color:#71717a;">
                        {{ __('You are receiving this because you hold a ticket for this event on :brand.', ['brand' => config('brand.name')]) }}
                        @if ($organization->email) {{ __('Reply to this email to reach the organizer.') }} @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
