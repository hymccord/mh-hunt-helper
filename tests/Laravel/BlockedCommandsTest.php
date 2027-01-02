<?php

use Tests\Support\Db;
use Tests\Support\Http;

/** Tables per database: what any of these commands would change first. */
function tableCounts(): array
{
    return Db::rows('mhhunthelper', "SELECT table_schema AS db, COUNT(*) AS tables FROM information_schema.tables
        WHERE table_schema IN ('mhhunthelper', 'mhmapspotter', 'mhconverter') GROUP BY table_schema ORDER BY table_schema");
}

it('refuses to run a command that could endanger the live tables', function (string $command) {
    $before = tableCounts();

    $result = json_decode(body(Http::post("/_test/run/$command", [], [])), true);

    expect($result['exit'] ?? null)->toBe(1)
        ->and($result['output'])->toContain('docs/superpowers/specs/2027-01-01-phase1-laravel-scaffold-design.md')
        ->and($before)->toHaveCount(3)
        ->and(tableCounts())->toBe($before);
})->with(['migrate', 'migrate:install', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'schema:dump', 'db:wipe']);
