<?php

// Check that .env can be read before a deploy replaces anything. Laravel's own error would print the bad line,
// which may be a password. Usage: php scripts/check-env.php

require __DIR__ . '/../vendor/autoload.php';

try {
    Dotenv\Dotenv::createArrayBacked(__DIR__ . '/..')->load();
} catch (Throwable) {
    echo ".env could not be read. Check for an unclosed quote, and put values that contain spaces or # in single quotes.\n";
    exit(1);
}
