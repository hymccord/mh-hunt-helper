<?php

// Jobs run inline. Laravel's defaults keep jobs and failures in database tables.
return [
    'default' => 'sync',
    'failed' => ['driver' => 'null'],
];
