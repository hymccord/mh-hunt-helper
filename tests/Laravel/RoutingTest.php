<?php

use Tests\Support\Http;

it('answers the health check', function () {
    $r = Http::get('/up', [], []);

    // The body matters: a server without the fallback answers missing URLs with the home page and a 200.
    expect($r->getStatusCode())->toBe(200)
        ->and(body($r))->toContain('Application up')
        ->and($r->hasHeader('Set-Cookie'))->toBeFalse();
});

it('sends a URL with no file behind it to Laravel', function (string $path) {
    $r = Http::get($path, [], []);

    expect($r->getStatusCode())->toBe(404)
        ->and($r->getHeaderLine('Cache-Control'))->toBe('no-cache, private')
        ->and($r->hasHeader('Set-Cookie'))->toBeFalse()
        ->and(body($r))->toContain('<title>Not Found</title>')
        ->not->toContain('nginx')
        ->not->toContain('Stack trace')
        ->not->toContain('/var/www');
})->with(['/no-such-page', '/no-such-page.php', '/images/no-such.png', '/styles/no-such.css', '/laravel.php']);

it('offers no file downloads or uploads', function () {
    // Laravel's default disk adds GET and PUT /storage/{path}, which anyone can use if APP_KEY is ever blank.
    // OPTIONS answers 200 when any route matches the URL.
    expect(Http::options('/storage/file.txt')->getStatusCode())->toBe(404);
});

it('rejects a badly encoded URL without crashing', function () {
    expect(Http::get('/a%FF', [], [])->getStatusCode())->toBe(400);
});

it('still serves the legacy home page', function () {
    $root = Http::get('/', [], []);
    $index = Http::get('/index.php', [], []);

    expect($root->getStatusCode())->toBe(200)
        ->and($index->getStatusCode())->toBe(200)
        ->and(body($root))->toBe(body($index))
        ->and(body($root))->toContain('</html>')
        ->and($root->getHeaderLine('Cache-Control'))->not->toBe('no-cache, private');
});
