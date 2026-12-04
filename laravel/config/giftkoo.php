<?php

// Giftkoo business settings. Change the values in .env, not here.

return [
    // A Giftkoo voucher is valid for this many days after it is sent.
    'voucher_valid_days' => (int) env('GIFTKOO_VOUCHER_VALID_DAYS', 365),

    // A voucher is locked after this many wrong PIN attempts (super admin can unlock it).
    'max_pin_attempts' => (int) env('GIFTKOO_MAX_PIN_ATTEMPTS', 5),

    // Secret used by the GitHub deploy to update the live database (see routes/web.php, /deploy/migrate).
    // Leave empty to switch that address off.
    'deploy_token' => env('GIFTKOO_DEPLOY_TOKEN', ''),
];
