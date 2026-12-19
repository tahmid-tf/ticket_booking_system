<?php

/*
|--------------------------------------------------------------------------
| Features
|--------------------------------------------------------------------------
|
| Parts of the product that are built but can be switched off. A feature that
| is off is hidden from the menus and its pages return "not found".
|
*/

return [

    // Payouts after an event and cancelling events: the organizer's Payouts page and the admin's Payouts review.
    'organizer_payouts' => (bool) env('FEATURE_ORGANIZER_PAYOUTS', true),

    // Admin panel: Refunds to send.
    'admin_money' => (bool) env('FEATURE_ADMIN_MONEY', false),

    // Admin panel: Cancel event in Event review, without a request from the organizer. Refunds every buyer in
    // full. Organizers ask to cancel under Payouts instead: they get the ticket money and refund buyers.
    'admin_event_cancel' => (bool) env('FEATURE_ADMIN_EVENT_CANCEL', false),

    // Organizers refunding orders by hand (the Refund button on an order).
    'refunds' => (bool) env('FEATURE_REFUNDS', false),

    'organizer_billing' => (bool) env('FEATURE_ORGANIZER_BILLING', false),

    'public_pricing' => (bool) env('FEATURE_PUBLIC_PRICING', false),

    'gates' => (bool) env('FEATURE_GATES', false),

    // The older offline scanner for registered gate phones, at /scan. Events check in on their own page instead.
    'device_scanner' => (bool) env('FEATURE_DEVICE_SCANNER', false),

    // Holders passing their ticket on to someone else from My tickets.
    'ticket_transfers' => (bool) env('FEATURE_TICKET_TRANSFERS', false),

];
