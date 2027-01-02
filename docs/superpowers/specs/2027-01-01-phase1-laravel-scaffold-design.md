# Phase 1 design: Laravel alongside the legacy code

Status: **approved by Hank, 2027-01-01**. Parent plan: [`docs/migration-claude.md`](../../migration-claude.md), Phase 1.

Statements marked *(call)* are the author's choices, not decisions Hank made.

## Intent

Get Laravel running in production next to the legacy PHP, so later phases can move one endpoint per PR and undo a move by restoring one file. The legacy code's problems (include chains, globals, copied validation) are described in the parent plan. Phase 1 fixes none of them; it makes fixing them possible.

## Goals

- Laravel answers `/up`, and any URL with no file behind it, including missing `.php` URLs.
- Then, as a separate release, Laravel serves the home page.
- Every other URL still runs its legacy file, with the contract suite unchanged.
- Laravel and the legacy code read the same `.env`.
- Docker and production treat missing files the same way, and CI covers it.

## Non-goals

- Moving any endpoint or page other than home.
- Changing the database: no migrations, no changes to procedures or events.
- Changing the look of the site, clean URLs, sessions, logins or queues.

## What would make this a failure

- Any existing URL changes its response. The one exception is the body of 404 pages.
- The live `config.php` is lost.
- A Laravel command touches existing tables.

## Facts this is built on

| Fact | Source |
|---|---|
| Production is a DigitalOcean Ubuntu droplet with nginx and PHP-FPM 8.2 at `/var/run/php/php-fpm.sock`. MySQL and Redis are on the same machine. Apache is installed but not running. | Commands run on the server, 2027-01-01 |
| Hank deploys by hand: `git pull`, then `composer install`, as `user`, in `/var/www/mh-hunt-helper`. | Hank |
| Hank will upgrade PHP. | Hank |
| `.htaccess` has no effect in production, because nginx ignores it. | Follows from nginx |
| Production nginx and the Docker image both return 404 for a missing `.php` file and never fall back to another script. | Server config; image config |
| PHP-FPM runs as `www-data`. The site folder is `user:www-data`, mode 755, so `www-data` can't write to it. | Server |
| The PHP `redis` extension isn't installed in production. The app uses `predis`. | Server, `composer.json` |
| `php artisan migrate` with no migration history loads `database/schema/<connection>-schema.sql` if it exists. Our three files there contain 192 `DROP TABLE` statements. | Laravel 13.50 source; `database/schema` |
| Laravel's skeleton ships a migration that creates a `users` table. `mhhunthelper.users` already exists. | Laravel 13 skeleton |

## Approaches

| | What | Trade-off |
|---|---|---|
| A | Install Laravel and move home in one release | One deploy, but a server problem shows up as a broken home page |
| **B (chosen by Hank)** | Health check first, then home in a second release | The server setup is proven with nothing at stake. Costs one more deploy |
| C | Health check only; home waits for Phase 3 | Least risk now, but page rendering stays unproven for months |

Ruled out: Laravel in a subfolder or separate repo, because everything would have to move again.

## Order of work

1. **PR 1: install Laravel, answering `/up`.**
2. **Production rollout 1** (see below). Wait until `/up` works live.
3. **PR 2: home page moves to Laravel.**
4. **PR 3: local dev flag** *(call: last and separate, because it touches `uuid.php`)*.

Phase 0 must be on `main` before PR 1 merges, because PR 1 depends on its test suite. Until then the work is stacked on `feat/laravel`.

## PR 1: install Laravel, answering `/up`

### Packages and layout

- `laravel/framework` `^13`. Require PHP `^8.5` *(call)*: it's the version the tests run on, and `composer install` stops with a clear error on an older server before changing any package.
- Keep `predis/predis` and `ramsey/uuid` as direct requirements while legacy code uses them.
- Add only what's used: `artisan`, `bootstrap/`, `config/`, `routes/`, `storage/` and `app/`. No Vite, npm, Tinker, Pint or Sail, and no default migrations, models, factories or seeders *(call)*.

### Temporary entry file

- `public/laravel.php` holds Laravel's normal front controller. `public/index.php` stays the legacy home page until PR 2.
- `/` and `/laravel.php` are not Laravel routes yet. Nothing links to either through Laravel.

### nginx fallback

In the site config, two lines change:

```nginx
location / {
    try_files $uri $uri/ /laravel.php?$query_string;   # was: =404
}
location ~ \.php$ {
    try_files $uri /laravel.php?$query_string;         # was: $uri $uri/ =404
    ...
}
```

- Keep this as a documented snippet in `docs/deploy.md`; the live config is not in the repo.
- Apply the same change in both Docker images (`fpm-nginx_xdebug.dockerfile`, `tests/stack/app.dockerfile`). The build must fail if the base image's config no longer contains the expected lines, so an upstream change can't silently drop the fallback.
- Bots probing for missing files now start Laravel instead of getting nginx's cheap 404. Accepted *(call)*; if load shows it, add an nginx rule for common probes such as `/wp-*`.

### Requests and middleware

- No sessions, cookies or CSRF on any Phase 1 route. Routes don't use the `web` group.
- `routes/intake.php` is registered with no middleware group and stays empty until Phase 4.
- Remove Laravel's global `TrimStrings` and `ConvertEmptyStringsToNull`. The legacy code treats `""`, `"0"` and missing differently, and the contract tests pin that.
- Remove the global `HandleCors`. Each endpoint keeps its own rules when it moves.
- Debug mode is off unless `.env` turns it on, and 404s reveal nothing about the app.

### Databases

- Connections: `hunts` (default), `maps` and `convertibles`. Each has its own host, port, name, user and password.
- Match what the legacy PDO connections do: charset `utf8`, no timezone and no SQL mode set. Laravel's default strict mode would change query behaviour.
- **Move `database/schema/` to `database/baseline/`**, so no Laravel command loads it. Update every reference: `compose.test.yml`, `scripts/export-schema.sh`, the docs and the fixture scripts. Add a README there explaining why it must not move back. This replaces the Phase 0 decision to use Laravel's own path.
- Block `migrate`, `migrate:install`, `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `schema:dump` and `db:wipe` in every environment until a phase adds a real migration. The command fails with a message pointing to this document.
- The hourly MySQL procedures and events that build the aggregate tables **stay in MySQL, untouched** *(call)*. Nothing in Phases 2–5 needs them moved. Revisit in Phase 6.

### Redis, cache and logs

- Laravel uses `predis`, key prefix `mhct:`, database 1. `cleanup-redis.php` only looks at database 0, so neither can affect the other.
- Cache uses files and the queue runs inline. Phase 1 needs neither; this avoids creating tables.
- Logs go to `storage/logs`, one file a day, kept 14 days. They're group-writable so both `user` and `www-data` can write to them.

### Shared config

- `.env` lives in the repo root, outside `public/`, and is gitignored. `.env.example` is committed with every key and local defaults.
- `public/config.php` **stays gitignored and is never committed**. Git can silently overwrite an ignored file on `pull`, which would destroy the live settings.
- `public/config.php.example` becomes a version that loads `.env` and sets the **same variables as today**. Each setup copies it over its own `config.php` by hand. An old `config.php` keeps working, so nobody is forced to switch at once.
- `$allowed_extension_versions` still comes from `versions.txt`, which changes independently of config.
- The test stack uses the real `config.php.example` with test values from the environment instead of its own stand-in, so the shared loading is what gets tested.

### Tests and CI

The contract suite passes with no expectation changed, apart from paths for the moved baseline. New tests, in the same suite over real HTTP:

- `/up` returns 200.
- `/no-such-page` and `/no-such-page.php` reach Laravel and return 404 with no debug details and no cookies.
- A missing `.php` URL with a query string and a POST body arrives at Laravel intact. Use a route that exists only in the test environment.
- `/index.php` and `/` still give the legacy home page.
- All three connections answer, and have the same charset and SQL mode as the legacy connections.
- Running `cleanup-redis.php` leaves a Laravel cache key in place.
- Every blocked database command fails and leaves the tables alone.

The style check covers the new PHP folders. `.dockerignore` is an allowlist, so the new folders must be added to it.

## PR 2: home page moves to Laravel

- `GET /` renders a Blade view. Header and footer become a shared layout that Phase 3 reuses. Legacy pages keep their own `common-header.php` and `common-footer.php`.
- Output is **byte-identical** to the legacy page. The existing snapshot is the proof, and must not be regenerated.
- Both `/` and `/index.php` work.
- `public/index.php` becomes Laravel's front controller. `public/laravel.php` stays as a one-line include of it, so the live nginx config works before and after the deploy with no timing problem. Docker's fallback moves to `index.php` in this PR.
- After the live config points to `index.php`, a later PR deletes `laravel.php`.

## PR 3: local dev flag

- One `.env` setting, `INTAKE_DEV_SHORTCUTS`, replaces the code edits listed under "Local dev shortcuts" in the parent plan. When on, it skips the UUID check, the extension version check and the origin check.
- It works only when `APP_ENV=local` **and** the flag is set. Either one missing means off. An old `config.php` that knows nothing about it also means off.
- Tests prove it stays off with `APP_ENV=production` and the flag set.
- The rejection file limit stays at 250.

## Production rollout

All of it goes into `docs/deploy.md` as steps to copy. Hank runs them.

**Before PR 1 is deployed**
1. Upgrade PHP to 8.5 for both FPM and the command line, with at least the `curl`, `gd`, `mbstring`, `mysql`, `xml` and `zip` extensions. Check that `/var/run/php/php-fpm.sock` points to the new version.
2. `composer self-update` (2.4.2 is from 2022).
3. Back up `public/config.php` and the nginx site config outside the repo.

**Rollout 1**
1. `git pull`, then `composer install --no-dev --optimize-autoloader`.
2. Create `.env` from `.env.example` with the values from the current `config.php`. Mode 640, group `www-data`. Set `APP_ENV=production` and `APP_DEBUG=false`, then run `php artisan key:generate`.
3. Make `storage/` and `bootstrap/cache/` group-owned by `www-data`, group-writable, with new files inheriting the group.
4. Change the two nginx lines, run `nginx -t`, then reload.
5. Check `/up`, the home page, one search page, and that a real hunt is saved.
6. Separately, when convenient: swap in the new `config.php` and repeat the checks.

**Undo:** restore the two nginx lines and reload. Laravel is then unreachable and nothing else has changed.

**Rollout 2:** the normal deploy. To undo it, revert PR 2 and deploy.

**Every deploy from then on:** `scripts/deploy.sh`, which stops at the first error:
1. `git pull --ff-only`
2. `composer install --no-dev --optimize-autoloader`
3. Rebuild Laravel's config and route caches
4. Request `/up` and report the result

It doesn't restart services or need `sudo`.

## Done when

- Laravel serves the home page in production, and every other URL still runs its legacy file.
- CI runs the whole suite with Laravel in place and passes.
- `docs/deploy.md` matches what was done on the server.
- `docs/schema-notes.md` and the parent plan are updated with the hosting answers. CONTRIBUTING's setup steps are corrected: they still mention `src/` and `docker build up`.

## Left to the builder

- How the Docker nginx change is applied, as long as it fails loudly when the base config changes.
- How the test-only route is registered, as long as it can't exist in production.
- How the blocked commands are blocked.
- `.env` key names and how the legacy `config.php` loads the file.
- The split of the Blade layout.

## Not covered here

Untracked files and older nginx sections on the server are left as they are.
