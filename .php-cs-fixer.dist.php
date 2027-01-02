<?php

// One-time reformat of the legacy code (Phase 0, PR 7); CI enforces it with --dry-run afterwards.
// The contract suite must pass unchanged after any change to these rules.

$finder = PhpCsFixer\Finder::create()
    ->in(array_map(fn($dir) => __DIR__ . "/$dir", ['app', 'bootstrap', 'config', 'public', 'routes', 'scripts', 'tests']))
    ->append([__DIR__ . '/artisan', __DIR__ . '/cleanup-redis.php', __DIR__ . '/reset_tracker.php', __DIR__ . '/insert_gold_values.php'])
    ->exclude(['.pest', 'cache']) // bootstrap/cache is generated
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setRules([
        '@PER-CS' => true,
    ])
    ->setRiskyAllowed(false)
    ->setFinder($finder);
