<?php

/*
 * public/config.php.example is what every install copies to config.php, so run the real file: in a temp
 * folder laid out like the repo, with .env.example as its .env.
 */

const REPO = __DIR__ . '/../..';

function installWith(?string $env): string
{
    $root = sys_get_temp_dir() . '/mhct-config-' . bin2hex(random_bytes(6));
    mkdir("$root/public", recursive: true);
    symlink(realpath(REPO . '/vendor'), "$root/vendor");
    copy(REPO . '/public/config.php.example', "$root/public/config.php");
    file_put_contents("$root/public/versions.txt", "9999\n\n10000\n");
    if ($env !== null) {
        file_put_contents("$root/.env", $env);
    }

    return $root;
}

/** @return array{int, string} exit code and combined output */
function runPhp(string $directory, string $code): array
{
    exec('cd ' . escapeshellarg($directory) . ' && php -d display_errors=1 -d log_errors=0 -r ' . escapeshellarg($code) . ' 2>&1', $output, $exit);

    return [$exit, implode("\n", $output)];
}

/** Every variable config.php defines, as the legacy code sees them. */
function configVariables(string $root): array
{
    [$exit, $output] = runPhp("$root/public", 'require "config.php"; echo json_encode(array_diff_key(get_defined_vars(), array_flip(["argv", "argc", "_GET", "_POST", "_COOKIE", "_FILES", "_SERVER", "_ENV", "_REQUEST"])));');
    expect($exit)->toBe(0, $output);

    $variables = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    unset($variables['__composer_autoload_files']); // Composer's own record of loaded files

    return $variables;
}

function exampleEnv(): string
{
    return file_get_contents(REPO . '/.env.example');
}

it('defines exactly the variables the legacy code uses', function () {
    $config = configVariables(installWith(exampleEnv()));

    expect($config)->toEqualCanonicalizing([
        'allowed_extension_versions' => ['9999', '10000'],
        'servername' => 'mhct-db', 'username' => 'admin', 'password' => 'admin', 'dbname' => 'mhhunthelper', 'port' => '3306',
        'htapi' => '',
        'mms_servername' => '', 'mms_username' => '', 'mms_password' => '', 'mms_dbname' => '', 'mms_port' => '3306',
        'convertible_servername' => '', 'convertible_username' => '', 'convertible_password' => '', 'convertible_dbname' => '', 'convertible_port' => '3306',
        'random_uuid_hash_1' => '', 'random_uuid_hash_2' => '',
        'giveaway_url' => '', 'giveaway_key' => '', 'giveaway_start_time' => 0, 'giveaway_end_time' => 0,
        'query_user_agent' => 'mhct', 'markethunt_domain' => 'api.markethunt.win',
    ]);
    expect(count($config))->toBe(25)
        ->and($config['port'])->toBe('3306')
        ->and($config['giveaway_start_time'])->toBe(0)
        ->and($config['giveaway_end_time'])->toBe(0);
});

it('gives each setting its own .env value', function () {
    $keys = [
        'DB_HUNTS_HOST' => 'servername', 'DB_HUNTS_PORT' => 'port', 'DB_HUNTS_DATABASE' => 'dbname', 'DB_HUNTS_USERNAME' => 'username', 'DB_HUNTS_PASSWORD' => 'password',
        'DB_MAPS_HOST' => 'mms_servername', 'DB_MAPS_PORT' => 'mms_port', 'DB_MAPS_DATABASE' => 'mms_dbname', 'DB_MAPS_USERNAME' => 'mms_username', 'DB_MAPS_PASSWORD' => 'mms_password',
        'DB_CONVERTIBLES_HOST' => 'convertible_servername', 'DB_CONVERTIBLES_PORT' => 'convertible_port', 'DB_CONVERTIBLES_DATABASE' => 'convertible_dbname', 'DB_CONVERTIBLES_USERNAME' => 'convertible_username', 'DB_CONVERTIBLES_PASSWORD' => 'convertible_password',
        'HTAPI' => 'htapi', 'UUID_HASH_1' => 'random_uuid_hash_1', 'UUID_HASH_2' => 'random_uuid_hash_2',
        'GIVEAWAY_URL' => 'giveaway_url', 'GIVEAWAY_KEY' => 'giveaway_key', 'GIVEAWAY_START_TIME' => 'giveaway_start_time', 'GIVEAWAY_END_TIME' => 'giveaway_end_time',
        'QUERY_USER_AGENT' => 'query_user_agent', 'MARKETHUNT_DOMAIN' => 'markethunt_domain',
    ];
    $expected = [];
    $env = '';
    foreach (array_keys($keys) as $i => $key) {
        $env .= "$key=" . (1000 + $i) . "\n";
        $expected[$keys[$key]] = str_ends_with($key, '_TIME') ? 1000 + $i : (string) (1000 + $i);
    }

    $config = configVariables(installWith($env));
    unset($config['allowed_extension_versions']);
    ksort($config);
    ksort($expected);

    expect($config)->toBe($expected);
});

it('reads a password with special characters the same way in both apps', function (string $line, string $password) {
    $root = installWith(preg_replace('/^DB_HUNTS_PASSWORD=.*$/m', addcslashes("DB_HUNTS_PASSWORD=$line", '\\$'), exampleEnv()));
    [, $laravel] = runPhp($root, 'require "vendor/autoload.php"; Dotenv\Dotenv::create(Illuminate\Support\Env::getRepository(), getcwd())->load(); echo json_encode(env("DB_HUNTS_PASSWORD"));');

    expect(configVariables($root)['password'])->toBe($password)
        ->and(json_decode($laravel))->toBe($password);
})->with([
    'single-quoted' => ['\'a#b $c "d\'', 'a#b $c "d'],
    'containing a single quote' => ['"it\'s \"\$5\" \\\\ #1"', 'it\'s "$5" \\ #1'],
]);

it('stops with a clear error when .env is missing', function () {
    [$exit, $output] = runPhp(installWith(null) . '/public', 'require "config.php";');

    expect($exit)->not->toBe(0)
        ->and($output)->toContain('.env');
});

it('names a setting that is missing from .env', function () {
    $env = preg_replace('/^DB_MAPS_HOST=.*\n/m', '', exampleEnv());
    [$exit, $output] = runPhp(installWith($env) . '/public', 'require "config.php";');

    expect($exit)->not->toBe(0)
        ->and($output)->toContain('DB_MAPS_HOST is missing');
});

it('rejects a blank main database setting', function (string $key) {
    $env = preg_replace("/^$key=.*$/m", "$key=", exampleEnv());
    [$exit, $output] = runPhp(installWith($env) . '/public', 'require "config.php";');

    expect($exit)->not->toBe(0)
        ->and($output)->toContain("$key is empty");
})->with(['DB_HUNTS_HOST', 'DB_HUNTS_DATABASE', 'DB_HUNTS_USERNAME']);

it('keeps a badly quoted password out of the error', function () {
    $env = preg_replace('/^DB_HUNTS_PASSWORD=.*$/m', 'DB_HUNTS_PASSWORD=hunter2 swordfish', exampleEnv());
    [$exit, $output] = runPhp(installWith($env) . '/public', 'require "config.php";');

    expect($exit)->not->toBe(0)
        ->and($output)->toContain('.env')->toContain('single quotes')
        ->not->toContain('hunter2')
        ->not->toContain('swordfish');
});

it('checks .env before a deploy, without showing values', function (string $env, int $expected) {
    $root = installWith($env);
    mkdir("$root/scripts");
    copy(REPO . '/scripts/check-env.php', "$root/scripts/check-env.php");
    exec('php ' . escapeshellarg("$root/scripts/check-env.php") . ' 2>&1', $output, $exit);

    expect($exit)->toBe($expected)
        ->and(implode("\n", $output))->not->toContain('swordfish')
        ->and(implode("\n", $output))->toContain($expected === 0 ? '' : '.env could not be read')
        ->and($output === [])->toBe($expected === 0);
})->with([
    'valid' => [fn() => exampleEnv(), 0],
    'unquoted space' => [fn() => exampleEnv() . "\nDB_HUNTS_PASSWORD=hunter2 swordfish\n", 1],
    'unclosed quote' => [fn() => exampleEnv() . "\nDB_HUNTS_PASSWORD='swordfish\n", 1],
]);

it('compares an old config.php with .env by name, without showing values', function () {
    $root = installWith(exampleEnv());
    mkdir("$root/scripts");
    copy(REPO . '/scripts/compare-config.php', "$root/scripts/compare-config.php");
    copy(REPO . '/public/config.php.example', "$root/public/config.php.example");
    $compare = function () use ($root) {
        exec('php ' . escapeshellarg("$root/scripts/compare-config.php") . ' 2>&1', $output, $exit);

        return [$exit, implode("\n", $output)];
    };

    expect($compare()[0])->toBe(0);

    // A hand-written config.php, as on the live server: an integer port is the same setting as the string.
    file_put_contents("$root/public/config.php", "<?php\nrequire __DIR__ . '/config.php.example';\n\$port = 3306;\n\$giveaway_end_time = 1234567;\n\$mms_password = 'swordfish';\n\$old_only = 'x';\n");
    [$exit, $output] = $compare();

    expect($exit)->toBe(1)
        ->and($output)->toContain('giveaway_end_time')->toContain('mms_password')->toContain('old_only')
        ->not->toContain('1234567')
        ->not->toContain('swordfish')
        ->not->toMatch('/\bport\b/');
});
