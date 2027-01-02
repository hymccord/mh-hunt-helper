<?php

// Laravel's default disk also adds public routes that download and upload files at /storage/{path}, protected
// only by APP_KEY. Nothing uses them.
return [
    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
        ],
    ],
];
