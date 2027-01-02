<?php

it('keeps the schema dumps where no Laravel command loads them', function () {
    $database = dirname(__DIR__, 2) . '/database';
    $dumps = array_map('basename', glob("$database/baseline/*.sql"));

    // `artisan migrate` would load database/schema/<connection>-schema.sql, and each dump starts by dropping its tables.
    expect(is_dir("$database/schema"))->toBeFalse()
        ->and($dumps)->toBe(['convertibles-schema.sql', 'hunts-schema.sql', 'maps-schema.sql'])
        ->and(glob("$database/migrations/*"))->toBe([]);
});
