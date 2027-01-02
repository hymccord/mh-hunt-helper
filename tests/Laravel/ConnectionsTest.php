<?php

use Tests\Support\Http;

it('opens the same database sessions as the legacy code', function () {
    $laravel = json_decode(body(Http::get('/_test/connections', [], [])), true);
    $legacy = json_decode(body(Http::post('/_test/run/legacy-connections', [], [])), true);

    expect($legacy['exit'] ?? null)->toBe(0)
        ->and(array_column(json_decode($legacy['output'], true), 'db'))->toBe(['mhhunthelper', 'mhmapspotter', 'mhconverter'])
        ->and($laravel)->toBe(json_decode($legacy['output'], true));
});

it('uses the hunts database by default', function () {
    expect(json_decode(body(Http::get('/_test/default-connection', [], [])), true))->toBe(['name' => 'hunts']);
});
