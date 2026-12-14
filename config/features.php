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

    'organizer_payouts' => (bool) env('FEATURE_ORGANIZER_PAYOUTS', false),

    'organizer_billing' => (bool) env('FEATURE_ORGANIZER_BILLING', false),

];
