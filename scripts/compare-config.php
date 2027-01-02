<?php

// Before replacing public/config.php with the version that reads .env, check that .env holds the same settings.
// Prints the names that differ, never the values. Usage: php scripts/compare-config.php

$load = function (string $file): array {
    chdir(__DIR__ . '/../public'); // config.php reads versions.txt from the current folder
    require func_get_arg(0);
    unset($file);

    return get_defined_vars();
};

$current = $load(__DIR__ . '/../public/config.php');
$new = $load(__DIR__ . '/../public/config.php.example');

$different = [];
foreach (array_unique([...array_keys($current), ...array_keys($new)]) as $name) {
    if (! array_key_exists($name, $new)) {
        $different[] = "\$$name is only in config.php";
    } elseif (! array_key_exists($name, $current)) {
        $different[] = "\$$name is only in .env";
    } elseif (json_encode(is_scalar($current[$name]) ? (string) $current[$name] : $current[$name]) !== json_encode(is_scalar($new[$name]) ? (string) $new[$name] : $new[$name])) {
        $different[] = "\$$name differs";
    }
}

if ($different === []) {
    echo "config.php and .env hold the same settings.\n";
    exit(0);
}

echo implode("\n", $different), "\n";
exit(1);
