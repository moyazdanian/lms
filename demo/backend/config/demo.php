<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public demo mode
    |--------------------------------------------------------------------------
    |
    | When enabled, the storefront is fully usable but every action that could
    | change the demo permanently is refused with a clear message, and the
    | admin panel becomes read-only. `demo:reset` reseeds the whole database.
    |
    | Read through config() rather than env() so the value survives
    | `php artisan config:cache`, which the Docker entrypoint runs on boot.
    |
    */

    'enabled' => (bool) env('DEMO_MODE', false),

    /*
    | Time of the nightly reset, in the application timezone (UTC). The
    | schedule is registered in routes/console.php and runs inside the api
    | container.
    */
    'reset_at' => env('DEMO_RESET_AT', '03:00'),

];
