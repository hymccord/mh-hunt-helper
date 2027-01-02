# Phase 1, PR 1: Install Laravel, answering `/up`

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Laravel answers `/up` and every URL with no file behind it. All existing pages keep running their legacy files.

**Architecture:** nginx sends missing files to `public/laravel.php`. Laravel and the legacy `config.php` read the same root `.env`. Tests run over HTTP against the Docker image, which caches config and routes the way a deploy will.

**Tech Stack:** PHP 8.5, Laravel 13, predis 3, Pest 4, nginx, Docker.

**Spec:** `docs/superpowers/specs/2027-01-01-phase1-laravel-scaffold-design.md`

## Learned from a throwaway build

I ran a throwaway Laravel build outside the repo, since deleted:

- **Laravel's default session setting broke every page, including `/up`.** It opens a database session driver even on routes without sessions. We set sessions to in-memory.
- **An unquoted `#` cuts off a password in `.env`.** `.env.example` will single-quote passwords.
- **The Docker image differs from production today.** Missing URLs, images, CSS and JS show the home page, not a 404. This PR changes five Docker nginx lines; production still needs only two.
- **If `laravel.php` is missing while nginx points to it, missing URLs return 500.** To undo, restore nginx first, then the code.
- Blocking the six database commands works, and no legacy function name clashes with Laravel's.

## Global Constraints

- Work on `feat/laravel-phase1`. One signed commit per task. No push or PR until Hank asks.
- Require `laravel/framework` `^13` and PHP `^8.5`. Keep `predis/predis` and `ramsey/uuid` as direct requirements.
- No Vite, npm, Tinker, Pint, Sail, migrations, models, factories or seeders.
- Under `public/`, change only `laravel.php` (new) and `config.php.example`. Never commit `public/config.php` or `.env`.
- Existing test expectations and snapshots don't change.
- Call `env()` only inside `config/`, because it returns null once config is cached.
- No production code may mention the test-only routes.
- Run tests in an isolated Compose project with a throwaway `vendor` volume. Leave the `mhct*` dev containers and the host `vendor/` alone.
- See each new test fail before making it pass.

## Review Focus

1. Database password containing `#`, `$`, spaces or `"`: both apps read it unchanged (Task 3).
2. New `config.php` with `.env` missing or incomplete: fails with an error naming the problem, never blank settings (Task 3).
3. Missing image, CSS or JS file: a 404, not a home page with status 200 (Task 2).
4. Badly encoded URL from a bot, such as `/a%FF`: a 400, not a 500 (Task 2).
5. A deploy step fails halfway: the script stops and says which step failed (Task 5).

---

### Task 1: Move the schema files out of Laravel's reach

**Files:**
- Move: `database/schema/*.sql` → `database/baseline/`
- Create: `database/baseline/README.md`, `tests/Laravel/BaselineTest.php`
- Modify: `compose.test.yml`, `scripts/export-schema.sh`, `tests/fixtures/extract-catalog.sh`, `tests/README.md`, `tests/fixtures/README.md`, `docs/schema-notes.md`, `docs/migration-claude.md`

**Produces:** `database/baseline/{hunts,maps,convertibles}-schema.sql`. The container path `/fixtures/schema` stays.

- [ ] Copy this plan to `docs/superpowers/plans/2027-01-01-phase1-pr1-laravel-scaffold.md` and mark the spec approved.
- [ ] Write the test `keeps the schema dumps where no Laravel command loads them`:
  - `database/schema` doesn't exist
  - `database/baseline` holds exactly the three files
  - `database/migrations` is absent or empty
- [ ] Run it. Expected: FAIL.
- [ ] `git mv` the files and update every reference. The README says why they must not move back: 192 `DROP TABLE`s that `migrate` would run.
- [ ] `git grep 'database/schema'` finds only the README, the test, and the older specs and plans.
- [ ] Start a fresh stack and run `BaselineTest` and `SmokeTest`. Expected: PASS.
- [ ] Commit: `refactor: move schema baseline out of Laravel's migrate path`

### Task 2: Laravel answers `/up` and missing URLs

**Files:**
- Create: `artisan`, `public/laravel.php`, `bootstrap/{app,providers}.php`, `app/Providers/AppServiceProvider.php`, `routes/intake.php`
- Create: `config/{session,cache,queue,logging}.php`
- Create: `.gitignore` placeholders in `bootstrap/cache` and each `storage/` folder
- Create: `docker/nginx-laravel-fallback.sh`, `tests/Laravel/RoutingTest.php`
- Modify: `composer.json`, `composer.lock`, both dockerfiles, `.dockerignore`, `.gitignore`, `.gitattributes`, `.php-cs-fixer.dist.php`

**Produces:** a booting app, and an empty `routes/intake.php` registered with no middleware group.

- [ ] Write `RoutingTest`:
  - `/up` returns 200.
  - `/no-such-page`, `/no-such-page.php`, `/images/no-such.png` and `/laravel.php` return 404. Each has title `Not Found`, header `Cache-Control: no-cache, private` and no `Set-Cookie`. The body has no `nginx`, `Stack trace` or `/var/www`.
  - `/a%FF` returns 400.
  - `/` and `/index.php` return 200 with identical bodies, and don't come from Laravel.
- [ ] Run it. Expected: the Laravel cases FAIL and the home page case passes.
- [ ] Update `composer.json`:
  - the requirements above, and autoload `App\` from `app/`
  - Laravel's standard `post-autoload-dump` scripts
  - Update the lock for Laravel and its dependencies only, and check the diff for unrelated upgrades.
- [ ] Add the app files:
  - `bootstrap/app.php` sets `health: '/up'` and loads `routes/intake.php` from `then:` with an empty group.
  - It removes global `TrimStrings`, `ConvertEmptyStringsToNull` and `HandleCors`.
  - Session driver `array`, cache `file`, queue `sync`.
  - Logs `daily`, 14 days, permission `0664`.
- [ ] Write `docker/nginx-laravel-fallback.sh` and run it in both dockerfiles. It must:
  - expect exactly one `location /` fallback and one `=404` PHP rule in each of the http and https templates, plus three in `performance.conf`
  - exit 1 and name the file if any count differs
  - point them all at `/laravel.php?$query_string`
- [ ] Allow the new folders in `.dockerignore`, but not local `.env`, cached config, logs or compiled views.
- [ ] Add the new PHP folders to the style check, except `bootstrap/cache`.
- [ ] Run the script twice in one container. Expected: the second run exits 1, which proves the guard works.
- [ ] Build both images, then run `RoutingTest` and the full suite. Expected: PASS.
- [ ] Commit: `feat: install Laravel 13 behind a missing-file fallback`

### Task 3: One `.env` for both apps

**Files:**
- Create: `.env.example`, `tests/stack/app.env`, `tests/Laravel/ConfigExampleTest.php`
- Modify: `public/config.php.example`, `tests/stack/app.dockerfile`, `.gitignore`, `.gitattributes`
- Delete: `tests/stack/config.php`, replaced by the real example

**Produces** these `.env` keys:
- `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`
- `DB_HUNTS_*`, `DB_MAPS_*`, `DB_CONVERTIBLES_*`, each with `HOST`, `PORT`, `DATABASE`, `USERNAME`, `PASSWORD`
- `HTAPI`, `UUID_HASH_1`, `UUID_HASH_2`, `QUERY_USER_AGENT`, `MARKETHUNT_DOMAIN`
- `GIVEAWAY_URL`, `GIVEAWAY_KEY`, `GIVEAWAY_START_TIME`, `GIVEAWAY_END_TIME`

- [ ] Write `ConfigExampleTest`. It runs the example in a temp folder with its own `.env`:
  - It defines exactly today's 25 variables and no extras.
  - Giveaway times are integers; ports are strings.
  - The password `a#b $c "d` arrives unchanged, both here and through Laravel's `env()`.
  - With no `.env`, it exits with an error naming the file.
  - With `DB_MAPS_HOST` removed, the error names that key.
- [ ] Run it. Expected: FAIL.
- [ ] Rewrite `config.php.example`:
  - Read `.env` with `Dotenv::createArrayBacked()->load()`, then `required()` for every legacy key.
  - Unset the temporary variables.
  - Keep `versions.txt` loading as it is.
- [ ] Write `.env.example` with local Docker defaults, `APP_DEBUG=false`, and single-quoted passwords with a comment saying why.
- [ ] In the test image, copy the real example to `config.php` and `app.env` to `.env`. Use the old stand-in's values, with `APP_ENV=production` and debug off. This loads settings from the file rather than container variables, so the real path is tested.
- [ ] After `composer install`, the test image runs `config:cache` and `route:cache`.
- [ ] Run the full suite. Expected: PASS with no expectation changed.
- [ ] Commit: `feat: read legacy and Laravel settings from one .env`

### Task 4: Databases, Redis and blocked commands

**Files:**
- Create: `config/database.php`, `app/Console/BlockedCommand.php`
- Create: `tests/stack/routes.php`, `tests/stack/legacy-connections.php`
- Create: `tests/Laravel/{Connections,BlockedCommands,Isolation,RequestInput}Test.php`
- Modify: `app/Providers/AppServiceProvider.php`, `tests/stack/app.dockerfile`

**Consumes:** the `DB_*` keys from Task 3.

**Produces:**
- connections `hunts` (default), `maps` and `convertibles`
- `BlockedCommand::__construct(string $name)`

- [ ] Add test-only routes under `/_test/`. The test image appends a `require` to its own copy of `routes/intake.php`; the repo's copy stays empty.
  - echo the request, including a `.php` path
  - report each connection's settings
  - write a Redis key, and write a log line
  - run `cleanup-redis.php`, or one of the six blocked commands, from a fixed list
- [ ] `RequestInputTest`: POST `x=`, `y= pad ` and `z=0` to `/_test/echo.php?a=1&b=`. All values arrive unchanged and none become null.
- [ ] `ConnectionsTest`: for all three, database name, charsets, collation, SQL mode and time zone equal what `legacy-connections.php` reports using the real `db-connect.php`.
- [ ] `IsolationTest`:
  - A Laravel key lands in Redis database 1 with prefix `mhct:`. It survives `cleanup-redis.php`, which does delete an old key in database 0.
  - Today's log file is named by date with mode `0664`.
- [ ] `BlockedCommandsTest`, for each of `migrate`, `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback` and `db:wipe` with `--force`:
  - exit code 1, and a message naming the spec file
  - table counts in all three databases unchanged
- [ ] Run them. Expected: FAIL. **Run `BlockedCommandsTest` only against the disposable test database.**
- [ ] Write `config/database.php`: charset `utf8`; no `collation`, `strict`, `modes` or `timezone`. Redis uses `predis`, database 1, prefix `mhct:`.
- [ ] Swap the six commands using `$this->app->extend(<CommandClass>, …)` in `AppServiceProvider::register()`. `BlockedCommand` ignores unknown options so `--force` still reaches the message.
- [ ] Run the full suite. Expected: PASS.
- [ ] Commit: `feat: add database and Redis connections, block destructive commands`

### Task 5: Deploy script and docs

**Files:**
- Create: `scripts/deploy.sh` (executable), `docs/deploy.md`
- Modify: `CONTRIBUTING.md`, `docs/schema-notes.md`, `docs/migration-claude.md`, `tests/README.md`

- [ ] Write `deploy.sh`. It stops at the first error, naming the step, and never uses `sudo`:
  1. Check that `.env` exists.
  2. `git pull --ff-only`
  3. `composer install --no-dev --optimize-autoloader`
  4. `php artisan config:cache`, then `route:cache`
  5. Request `/up` at `APP_URL` and report the result.
  - Wrap it in a function called on the last line, because `git pull` may replace the script while it runs.
- [ ] Test it in a temp clone with stand-in `composer`, `php` and `curl`:
  - success runs the steps in order
  - each failing step stops everything after it
  - a missing `.env` stops before the pull
- [ ] Write `docs/deploy.md` from the spec's rollout section, adding:
  - **First rollout order:** code, `.env`, folder permissions, caches, `/up` check, then nginx.
  - Check `/laravel.php` before changing nginx: it should give Laravel's 404.
  - `storage/` and `bootstrap/cache/` use mode 2770, because cached config contains passwords.
  - **Undo order:** nginx first, then code.
  - After editing `.env`, run `config:cache` again.
  - `/up` proves Laravel starts. It doesn't check the databases.
- [ ] Fix CONTRIBUTING: copy the examples in `public/` and the root `.env.example`, `docker compose up -d --build`, install packages in the container, open port 8080.
- [ ] Record the hosting answers in `schema-notes.md` and update Phase 1 in the parent plan.
- [ ] Commit: `docs: add deploy guide and script, correct local setup`

### Task 6: Final check

- [ ] Full suite from empty volumes with `--fail-on-incomplete`, plus the style check and `php -l`. Expected: all pass.
- [ ] `git diff feat/laravel -- public tests/Intake tests/ReadOnly tests/.pest` shows only `laravel.php` and `config.php.example`.
- [ ] `git diff feat/laravel` contains no real settings or passwords.
- [ ] Review the whole branch, fix what it finds, and rerun the suite.
- [ ] Report the results and ask Hank before pushing or opening a PR on the fork.

## Before this can go live

- Phase 0 must be on `main`, so the upstream PR you held off on has to happen first.
- You upgrade the server to PHP 8.5.

## Your choice: how to build it

- **In this session (recommended):** I do every task, then one fresh reviewer checks the whole branch. Each task builds on the last, so handing them out separately gains little.
- **Subagent-driven:** a new agent builds each task and another reviews it. More checking along the way, but slower and more expensive.
