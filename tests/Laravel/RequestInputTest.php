<?php

use Tests\Support\Http;

it('passes a missing .php URL to Laravel with its input untouched', function () {
    $r = Http::post('/_test/echo.php?a=1&b=', ['x' => '', 'y' => ' pad ', 'z' => '0'], []);

    // The legacy code treats "", "0" and a missing value differently, so nothing may be trimmed or turned into null.
    expect(json_decode(body($r), true))->toBe([
        'method' => 'POST',
        'query' => ['a' => '1', 'b' => ''],
        'post' => ['x' => '', 'y' => ' pad ', 'z' => '0'],
    ]);
});
