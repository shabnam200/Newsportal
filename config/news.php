<?php

return [
    'frontend_url' => env('NEWS_FRONTEND_URL', 'http://localhost:3000'),
    'status' => [
        0 => 'Inactive news',
        1 => 'Lead news',
        2 => 'Top news',
        3 => 'Breaking news',
        5 => 'General news',
        6 => 'Selective news',
        7 => 'Draft',
    ],
    'default_status' => 5,
];
