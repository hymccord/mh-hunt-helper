<?php

/*
 * Runs the real scripts/deploy.sh in a temp folder, with stand-ins for git, composer, php and curl that
 * record how they were called. A stand-in fails when its call starts with $fail.
 *
 * @return array{exit: int, output: string, calls: list<string>}
 */
function deploy(?string $env = "APP_KEY=base64:abc=\nAPP_URL='https://example.test'\n", string $fail = 'nothing', string $page = 'Application up'): array
{
    $root = sys_get_temp_dir() . '/mhct-deploy-' . bin2hex(random_bytes(6));
    mkdir("$root/bin", recursive: true);
    mkdir("$root/scripts");
    copy(__DIR__ . '/../../scripts/deploy.sh', "$root/scripts/deploy.sh");
    if ($env !== null) {
        file_put_contents("$root/.env", $env);
    }
    foreach (['git', 'composer', 'php', 'curl'] as $command) {
        file_put_contents("$root/bin/$command", <<<'SH'
            #!/bin/sh
            call="$(basename "$0") $*"
            echo "$call" >> "$CALLS"
            case "$call" in "$FAIL"*) exit 1 ;; esac
            [ "$(basename "$0")" != curl ] || echo "$PAGE"
            SH);
        chmod("$root/bin/$command", 0755);
    }
    $variables = ['PATH' => "$root/bin:/usr/bin:/bin", 'CALLS' => "$root/calls", 'FAIL' => $fail, 'PAGE' => $page];
    $process = proc_open(['/bin/bash', "$root/scripts/deploy.sh"], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, '/', $variables);
    $output = stream_get_contents($pipes[1]);

    return [
        'exit' => proc_close($process),
        'output' => $output,
        'calls' => file_exists("$root/calls") ? file("$root/calls", FILE_IGNORE_NEW_LINES) : [],
    ];
}

const DEPLOY_CALLS = [
    'php scripts/check-env.php',
    'git pull --ff-only',
    'composer install --no-dev --optimize-autoloader',
    'php artisan config:cache',
    'php artisan route:cache',
    'curl -fsS --max-time 15 https://example.test/up',
];

it('deploys in order and reports success', function () {
    $run = deploy();

    expect($run['calls'])->toBe(DEPLOY_CALLS)
        ->and($run['exit'])->toBe(0)
        ->and($run['output'])->toContain('Deployed');
});

it('stops at the step that fails and names it', function (int $step) {
    $run = deploy(fail: DEPLOY_CALLS[$step]);

    expect($run['calls'])->toBe(array_slice(DEPLOY_CALLS, 0, $step + 1))
        ->and($run['exit'])->not->toBe(0)
        ->and($run['output'])->toContain('FAILED: ' . explode(' --', explode(' -f', DEPLOY_CALLS[$step])[0])[0])
        ->and($run['output'])->not->toContain('Deployed');
})->with([0, 1, 2, 3, 4, 5]);

it('changes nothing when .env is missing or incomplete', function (?string $env, string $problem) {
    $run = deploy(env: $env);

    expect($run['calls'])->toBe([])
        ->and($run['exit'])->not->toBe(0)
        ->and($run['output'])->toContain($problem);
})->with([
    'missing' => [null, 'no .env'],
    'no APP_URL' => ["APP_KEY=base64:abc=\n", 'APP_URL is not set'],
    'no APP_KEY' => ["APP_URL='https://example.test'\n", 'APP_KEY is not set'],
    'blank APP_KEY' => ["APP_KEY=\nAPP_URL='https://example.test'\n", 'APP_KEY is not set'],
    'blank quoted APP_KEY' => ["APP_KEY=''\nAPP_URL='https://example.test'\n", 'APP_KEY is not set'],
]);

it('fails when /up is answered by something other than Laravel', function () {
    $run = deploy(page: '<html>the home page</html>');

    expect($run['exit'])->not->toBe(0)
        ->and($run['output'])->toContain('FAILED: curl');
});
