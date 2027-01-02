<?php

namespace App\Console;

use Illuminate\Console\Command;

/**
 * Stands in for a command that could drop the live tables, or make it easier to. Those tables predate Laravel, so nothing here
 * can rebuild them. Unblock the command in AppServiceProvider when a phase adds the first real migration.
 */
class BlockedCommand extends Command
{
    protected $description = 'Blocked: protects the live tables';

    public function __construct(string $name)
    {
        $this->name = $name;

        parent::__construct();

        $this->ignoreValidationErrors(); // so options such as --force still reach the message
    }

    public function handle(): int
    {
        $this->error("$this->name is blocked to protect the live tables. See \"Databases\" in docs/superpowers/specs/2027-01-01-phase1-laravel-scaffold-design.md");

        return self::FAILURE;
    }
}
