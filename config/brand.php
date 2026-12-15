<?php

/*
|--------------------------------------------------------------------------
| Brand
|--------------------------------------------------------------------------
|
| Single source of truth for the platform's public identity. Use
| config('brand.*') everywhere instead of hardcoding names, colours or
| contact details, so a rebrand is a change to .env and this file only.
|
*/

return [

    'name' => env('BRAND_NAME', env('APP_NAME', 'Ticketbari')),

    'tagline' => env('BRAND_TAGLINE', 'Event tickets for Bangladesh, with every fee shown upfront.'),

    'description' => 'A self-serve event ticketing platform for Bangladesh. Organizers create events, sell tickets, '
        .'scan entries and get paid fast, with every fee shown upfront. Fans buy in seconds with bKash, cards or '
        .'international cards, and get tickets with QR codes and barcodes that work offline.',

    'colors' => [
        'primary' => env('BRAND_PRIMARY_COLOR', '#E11D48'),
    ],

    'support' => [
        'email' => env('BRAND_SUPPORT_EMAIL', 'support@example.com'),
        'phone' => env('BRAND_SUPPORT_PHONE', '+8800000000000'),
    ],

    'legal' => [
        'entity' => env('BRAND_LEGAL_ENTITY', 'Ticketbari Limited'),
        'trade_licence' => env('BRAND_TRADE_LICENCE'),
        'bin' => env('BRAND_BIN'),
        'address' => env('BRAND_ADDRESS', 'Dhaka, Bangladesh'),
    ],

    /*
    | Times are stored in UTC (config/app.php timezone) and shown in this zone.
    */
    'display_timezone' => env('BRAND_DISPLAY_TIMEZONE', 'Asia/Dhaka'),

    'currency' => 'BDT',

    /*
    | Shared scanner logins get usernames like scanner1.org-slug@<this domain>.
    | They are never mailed, so the domain does not need to exist.
    */
    'scanner_email_domain' => env('BRAND_SCANNER_EMAIL_DOMAIN', 'scanner.local'),

    /*
    | Supported UI locales => their own name, shown in the language switcher.
    */
    'locales' => [
        'en' => 'English',
        'bn' => 'বাংলা',
    ],

];
