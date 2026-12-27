<?php

return [
    'secret_key' => env('CANADAMB_TURNSTILE_SECRET_KEY'),
    'force_off' => env('CANADAMB_TURNSTILE_FORCE_OFF', false),
];
