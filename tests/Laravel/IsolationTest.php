<?php

use Predis\Client;
use Tests\Support\Http;
use Tests\Support\State;

beforeEach(fn() => State::reset());

it("keeps Laravel's Redis keys away from the legacy cleanup", function () {
    $laravelDb = new Client(['host' => getenv('REDIS_HOST') ?: 'app', 'port' => 6379, 'database' => 1]);
    $laravelDb->flushdb();
    State::redis()->set('old-uuid', (string) (time() - 1000));

    Http::post('/_test/redis', ['key' => 'greeting', 'value' => 'hello'], []);
    $cleanup = json_decode(body(Http::post('/_test/run/cleanup-redis', [], [])), true);

    expect($cleanup['exit'] ?? null)->toBe(0)
        ->and(State::redis()->keys('*'))->toBe([]) // the old UUID is gone, and Laravel put nothing here
        ->and($laravelDb->keys('*'))->toBe(['mhct:greeting'])
        ->and($laravelDb->get('mhct:greeting'))->toBe('hello');

    $laravelDb->flushdb();
});

it('writes one log file a day that the deploy user and www-data can share', function () {
    $files = json_decode(body(Http::post('/_test/log', [], [])), true);

    expect($files)->toHaveKey('laravel-' . gmdate('Y-m-d') . '.log', '0664');
});
