<?php

return [
    'default' => 'daily',
    'channels' => [
        'daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/laravel.log'),
            'level' => 'debug',
            'days' => 14,
            // The deploy user and www-data both write here.
            'permission' => 0664,
            'replace_placeholders' => true,
        ],
    ],
];
