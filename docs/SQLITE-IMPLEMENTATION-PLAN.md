# SQLite-only implementation plan

Status: code and runtime cutover completed on 2026-09-11; browser, offline, and restoration smoke tests remain  
Decision date: 2026-09-11  
Related history: [FAILED-ATTEMPTS-AND-HANDOFF.md](FAILED-ATTEMPTS-AND-HANDOFF.md)

## Decision

CapstoneLens will use a local SQLite database as its only application database for the current prototype. Supabase PostgreSQL, the Supabase Data API, Supabase Auth, and Supabase Storage are out of scope.

Laravel remains responsible for authentication, authorization, sessions, persistence, and migrations. Proposal documents, pitches, manuscripts, rendered pages, and model caches remain on the local private filesystem and are not stored in SQLite.

The priority is a dependable offline/local demonstration with the smallest operational surface. This is not a production-scale or multi-host database design.

## Completed cutover work

The project now uses SQLite as its only supported application database:

- `config/database.php` exposes only a SQLite connection, with foreign keys enabled, a 5-second busy timeout, WAL mode, and `NORMAL` synchronous mode.
- `.env.example` defaults to `DB_CONNECTION=sqlite`.
- The local `.env` uses SQLite, file sessions, file cache, and a synchronous queue with no `DB_URL` or remote database fields.
- PHPUnit uses an in-memory SQLite database.
- All migrations and `RolesAndPermissionsSeeder` completed successfully against the file-backed SQLite database on 2026-09-11.
- A local `database/database.sqlite` exists and currently contains the application schema.
- Repository search uses parameterized SQLite `LOWER(...) LIKE ?` predicates; PostgreSQL full-text branches and indexes were removed.
- The README provides one SQLite setup path, and setup creates the database file before migration.

The following verification completed on 2026-09-11:

- `php artisan migrate --force --no-interaction`
- `php artisan db:seed --class=RolesAndPermissionsSeeder --force --no-interaction`
- `php artisan test --compact` — 77 tests passed with 465 assertions.
- `vendor\bin\pint --test --format agent`
- `npm run build`
- The active connection reported SQLite at `database/database.sqlite`, with foreign keys enabled, WAL journal mode, a 5-second busy timeout, and synchronous mode `NORMAL`.

Remaining operator checks are the browser workflow, offline smoke test after model caching, and a restoration drill using the database/private-storage backup.

## Target runtime configuration

Use these local/demo choices:

```env
DB_CONNECTION=sqlite
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
```

Do not define `DB_URL`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, or `DB_PASSWORD` for the default local setup. With `DB_DATABASE` absent, the existing Laravel configuration resolves the database to `database/database.sqlite`.

`DB_URL` must be removed, not merely ignored. A leftover PostgreSQL URL can override individual connection fields and produce a misleading hybrid configuration even when `DB_CONNECTION=sqlite`.

File sessions and cache reduce avoidable SQLite write contention. The synchronous queue is appropriate while the application has no managed background worker. These choices can be revisited if real queue workers are introduced.

## Implementation sequence

### 1. Preserve the current state

- Stop the local web server before copying database files.
- Back up `database/database.sqlite` and `storage/app/private` together. Database rows and private uploaded files form one logical data set.
- Treat current Supabase data as disposable unless the project owner explicitly identifies records that must be retained.
- If remote records must be retained, create a separate, one-time export/import task. Do not make Supabase access a prerequisite for the SQLite cutover.
- Never commit `.env`, remote connection strings, credentials, database snapshots containing real user data, or private uploads.

### 2. Make SQLite the unambiguous default

Files: `.env` locally, `.env.example`, `config/database.php`, and `composer.json` setup scripts.

- Replace the local `.env` database settings with the target configuration above.
- Remove `DB_URL` and all PostgreSQL/Supabase fields from the local `.env`.
- Keep `.env.example` credential-free and SQLite-only. Add a warning that `DB_URL` must remain unset.
- Keep only the SQLite connection as the supported application connection, or at minimum remove the custom Supabase `search_path` and forced SSL configuration so it is no longer presented as project behavior.
- Set SQLite safety/concurrency options in `config/database.php`:
  - foreign keys enabled;
  - busy timeout of approximately 5 seconds;
  - WAL journal mode for the file-backed local database;
  - `NORMAL` synchronous mode for the local prototype;
  - an `IMMEDIATE` transaction mode if write-lock races appear during real use.
- Ensure the setup script creates `database/database.sqlite` before migrations run.
- Run `php artisan optimize:clear` after changing `.env`; cached configuration must not retain the PostgreSQL URL.

### 3. Remove PostgreSQL-only application paths

Files: `app/Http/Controllers/ManuscriptController.php`, `database/migrations/2026_09_11_010000_add_ownership_and_lifecycle_to_proposals.php`, and `database/migrations/2026_09_11_070000_add_manuscript_repository_search_indexes.php`.

- Remove the `DB::getDriverName() === 'pgsql'` branches from repository search.
- Keep the existing escaped, parameterized `LOWER(...) LIKE ?` search as the first SQLite implementation.
- Remove PostgreSQL `to_tsvector`, `websearch_to_tsquery`, GIN indexes, casts, and constraint-alteration SQL.
- Preserve the ordinary `workflow_status`/`published_year` index.
- Use Laravel schema-builder operations that pass a clean SQLite migration.
- Because a new local database can be rebuilt, migration cleanup may be done before the final `migrate:fresh`. Once a database is retained as durable user data, do not edit an already-applied migration expecting it to rerun; add a forward migration instead.

Do not add SQLite FTS5 during the initial cutover. The installed SQLite library reports FTS5 support, but the existing `LIKE` search is simpler and already covered by feature tests. Add an FTS5 virtual table and synchronization triggers only after repository-size measurements show a real search-latency problem.

### 4. Rebuild or adopt the local database

For a disposable prototype database:

```powershell
New-Item -ItemType File -Path database/database.sqlite -Force
php artisan optimize:clear
php artisan migrate:fresh --seed --force
```

`migrate:fresh` destroys all tables in the selected database. Run it only after verifying that the active connection is the intended local SQLite file and after completing the backup in step 1.

For a database whose data must be retained:

```powershell
php artisan optimize:clear
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
```

Then provision demo users through `app:provision-user`; do not put passwords in seeders or documentation.

### 5. Update documentation and operator commands

Files: `README.md` and `docs/ROLE-SETUP-AND-LOGIN-CREDENTIALS.md`.

- Describe CapstoneLens as an SQLite/local-filesystem application.
- Remove the Supabase installation option, PostgreSQL PHP-extension requirement, schema/SSL notes, and Supabase-specific commands.
- Keep one copy-pasteable Windows setup path and one run path.
- State that SQLite and private uploads must be backed up as a unit.
- State the deployment limit clearly: one application host, modest concurrent writes, and no horizontal scaling.
- Keep the failed Supabase history only in the related handoff document; it should not remain an advertised setup option.

### 6. Verify the cutover

Run verification with no Supabase network access and with `DB_URL` absent:

```powershell
php artisan optimize:clear
php artisan migrate:status
php artisan test --compact
vendor\bin\pint --test --format agent
npm run build
```

Then perform a browser smoke test:

1. Register and sign in as a student.
2. Create, save, submit, and reopen a proposal.
3. Run assessment and similarity flows using the configured local processors.
4. Sign in as an administrator and assign a reviewer.
5. Complete a faculty review.
6. As an administrator, complete manuscript intake, metadata verification, similarity review, and publication.
7. Search the repository by title, author, abstract text, keyword, and publication year.
8. Restart the Laravel process and verify that users, sessions as applicable, proposals, and repository records behave as documented.
9. Disconnect the machine from the network and repeat basic login, dashboard, proposal, and repository reads. Model downloads must already be cached for processor flows to work offline.

### 7. Add operating safeguards

- Exclude `database/*.sqlite`, `database/*.sqlite-wal`, and `database/*.sqlite-shm` from version control, except an intentional empty placeholder if the setup requires one.
- Back up only while the application is stopped, or use a SQLite-aware backup procedure that checkpoints WAL correctly.
- Back up `storage/app/private` in the same snapshot window.
- Periodically test restoration into a separate directory.
- Record and monitor `database is locked` errors. Do not paper over repeated lock errors by continually increasing timeouts.
- Never place the SQLite file under `public/` or expose it through a download route.

## Acceptance criteria

The SQLite revision is complete when all of the following are true:

- The application boots, authenticates, and completes core workflows without internet or Supabase access.
- The active Laravel connection is `sqlite`, points to the intended local file, and has foreign keys enabled.
- No `DB_URL` or Supabase credential remains in the working `.env`.
- A clean SQLite migration and role/permission seed complete successfully.
- Repository search no longer executes or carries PostgreSQL-specific SQL.
- `README.md` has a single SQLite setup path and no Supabase setup instructions.
- The feature suite passes. Any intermittent test must be reproduced and resolved or explicitly tracked; it cannot be silently dismissed.
- Restarting the app preserves durable application records.
- A database/private-storage backup can be restored and opened successfully.
- `rg -n -i "supabase|to_tsvector|websearch_to_tsquery|DB_CONNECTION=pgsql"` finds no active setup or code path outside historical documentation.

## Deferred scale triggers

SQLite should be reconsidered only when measured needs exceed the local prototype, for example:

- sustained concurrent writes cause lock failures;
- the application must run on more than one host;
- background workers require high write concurrency;
- repository search latency justifies FTS5 or an external index;
- backup, failover, or availability requirements exceed a local-file design.

If a server database is reconsidered, write a new architecture decision and migration plan. Do not revive the old Supabase settings without revalidating credentials, networking, data migration, and operational ownership from scratch.
