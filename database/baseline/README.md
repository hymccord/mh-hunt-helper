# Schema baseline

Schema-only exports of the three production databases. See [`docs/schema-notes.md`](../../docs/schema-notes.md) for where they came from and how to refresh them. The test stack loads them into an empty MySQL server.

**Don't move these files to `database/schema/`.** With no migration history, `php artisan migrate` loads `database/schema/<connection>-schema.sql`. These files contain 192 `DROP TABLE` statements, so against production that would delete the live tables. `tests/Laravel/BaselineTest.php` fails if that folder comes back.
