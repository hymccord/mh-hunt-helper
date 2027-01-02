<?php

namespace App\Providers;

use App\Console\BlockedCommand;
use Illuminate\Database\Console\DumpCommand;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\InstallCommand;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    private const BLOCKED_COMMANDS = [
        'migrate' => MigrateCommand::class,
        'migrate:install' => InstallCommand::class,
        'migrate:fresh' => FreshCommand::class,
        'migrate:refresh' => RefreshCommand::class,
        'migrate:reset' => ResetCommand::class,
        'migrate:rollback' => RollbackCommand::class,
        'schema:dump' => DumpCommand::class, // would recreate database/schema, see database/baseline/README.md
        'db:wipe' => WipeCommand::class,
    ];

    public function register(): void
    {
        foreach (self::BLOCKED_COMMANDS as $name => $command) {
            $this->app->extend($command, fn() => new BlockedCommand($name));
        }
    }
}
