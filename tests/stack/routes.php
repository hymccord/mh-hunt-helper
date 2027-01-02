<?php

/*
 * Routes that let the tests look inside Laravel. Only tests/stack/app.dockerfile loads this file, by adding a
 * line to its own copy of routes/intake.php, so these routes can't exist anywhere else.
 * Routes are cached in that image: each closure must stand alone.
 */

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

Route::prefix('_test')->group(function () {
    Route::any('echo.php', fn(Request $request) => [
        'method' => $request->method(),
        'query' => $request->query(),
        'post' => $request->post(),
    ]);

    Route::get('connections', fn() => collect(['hunts', 'maps', 'convertibles'])->mapWithKeys(fn($name) => [
        $name => DB::connection($name)->selectOne(file_get_contents(base_path('tests/stack/connection-settings.sql'))),
    ]));

    Route::get('default-connection', fn() => ['name' => DB::getDefaultConnection()]);

    Route::post('redis', function (Request $request) {
        Redis::set($request->post('key'), $request->post('value'));

        return ['stored' => true];
    });

    Route::post('log', function () {
        Log::info('written by a test');

        return collect(glob(storage_path('logs/*.log')))
            ->mapWithKeys(fn($file) => [basename($file) => substr(sprintf('%o', fileperms($file)), -4)]);
    });

    Route::post('run/{name}', function (string $name) {
        $artisan = ['migrate', 'migrate:install', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'schema:dump', 'db:wipe'];
        $arguments = match (true) {
            in_array($name, $artisan, true) => ['artisan', $name, '--force', '--no-interaction'],
            $name === 'cleanup-redis' => ['cleanup-redis.php'],
            $name === 'legacy-connections' => ['tests/stack/legacy-connections.php'],
            default => abort(404),
        };
        $result = Process::path(base_path())->run(['/usr/local/bin/php', ...$arguments]);

        return ['exit' => $result->exitCode(), 'output' => $result->output() . $result->errorOutput()];
    });
});
