<?php

return [

    'admin_emails' => array_filter(array_map(
        'trim',
        explode(',', env('TATABU_ADMIN_EMAILS', 'admin@tatabu.io'))
    )),

    'frontend_url' => env('FRONTEND_URL', 'https://tatabu.io'),

    'analytics_timezone' => env('TATABU_ANALYTICS_TIMEZONE', 'Asia/Riyadh'),

];
