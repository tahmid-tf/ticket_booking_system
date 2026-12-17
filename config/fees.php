<?php

return [

    /*
    | Fees every organization pays unless a platform admin sets its own.
    | Money is in paisa; rates in basis points (250 = 2.5%).
    */

    'service_charge' => (int) env('DEFAULT_SERVICE_CHARGE', 5000),

    'gateway_fee_bps' => (int) env('DEFAULT_GATEWAY_FEE_BPS', 250),

];
