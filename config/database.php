<?php

/*
 * The same three databases, with the same session settings, as public/db-connect.php.
 * Leave out collation, strict, modes and timezone: setting any of them makes Laravel change the SQL mode,
 * collation or time zone, and the same query could then behave differently from the legacy code's.
 */
$connection = fn(string $prefix) => [
    'driver' => 'mysql',
    'host' => env("{$prefix}_HOST"),
    'port' => env("{$prefix}_PORT"),
    'database' => env("{$prefix}_DATABASE"),
    'username' => env("{$prefix}_USERNAME"),
    'password' => env("{$prefix}_PASSWORD"),
    'charset' => 'utf8',
];

$redis = [
    'host' => '127.0.0.1',
    'port' => 6379,
    // cleanup-redis.php deletes old keys from database 0, where the legacy code keeps its UUIDs.
    'database' => 1,
];

return [
    'default' => 'hunts',
    'connections' => [
        'hunts' => $connection('DB_HUNTS'),
        'maps' => $connection('DB_MAPS'),
        'convertibles' => $connection('DB_CONVERTIBLES'),
    ],
    'redis' => [
        'client' => 'predis',
        'options' => ['prefix' => 'mhct:'],
        'default' => $redis,
        'cache' => $redis,
    ],
];
