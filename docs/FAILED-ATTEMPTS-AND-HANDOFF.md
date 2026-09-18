# Failed attempts and future-agent handoff

Last updated: 2026-09-13  
Current decision: stop using Supabase and complete the SQLite-only plan in [SQLITE-IMPLEMENTATION-PLAN.md](SQLITE-IMPLEMENTATION-PLAN.md).

## Read this first

Do not spend time reconnecting CapstoneLens to Supabase unless the project owner explicitly reverses the SQLite-only decision. The remote PostgreSQL path was attempted repeatedly and failed for multiple independent reasons. SQLite migrations already work.

The working tree contains extensive uncommitted application work. Preserve it. Do not reset, clean, or overwrite unrelated files.

## Assessment retrieval implementation and troubleshooting failures

The following failures were encountered while implementing and verifying
`ASSESSMENT-RETRIEVAL-IMPLEMENTATION-PLAN.md` on 2026-09-12 and 2026-09-13.
They are recorded here so later work can distinguish resolved implementation
issues from resolved runtime and integration failures.

| Area | Failure observed | Resolution or current status |
| --- | --- | --- |
| Repository discovery | Commands initially ran from `D:\CapstoneLens`, where the plan path and expected source directories were absent and Git reported that the directory was not a repository. | Resolved by using the nested repository at `D:\CapstoneLens\CapstoneLens`. |
| Search scope | An early broad `rg` search traversed the outer workspace, included the bundled Python tooling, and produced truncated/noisy output. | Resolved by restricting searches to the nested repository and relevant source paths. |
| Submit Idea patch | A large patch failed because its expected loading-stage text did not exactly match the Blade template. | Resolved by reading the exact lines and applying smaller, targeted patches. |
| Python validation | The default `python` command resolved to an inaccessible WindowsApps launcher. | Resolved by using the project-bundled interpreter at `D:\CapstoneLens\tools\python\python.exe`. |
| Search expression | One `rg` command failed with a malformed escaped regular expression and an unclosed group. | Resolved by replacing it with separate `-e` patterns. |
| Result deduplication | `ResearchResultRanker` preferred a local duplicate but discarded the online result's DOI, causing its focused test to fail. | Resolved by merging missing metadata from duplicate results; the focused test then passed. |
| Privacy test | The retrieval privacy test banned the substring `alex`, which also appears in the provider name `OpenAlex`, causing a false positive. | Resolved by using the unambiguous sample name `Jordan Doe`; the test then passed. |
| Model replacement patch | A single patch attempted to delete and add `LocalAssessmentModel.php` simultaneously, and the patch tool rejected multiple operations on the same target. | Resolved by applying the delete and add as separate patches. |
| Focused test reporting | Some parallel focused-test invocations returned no useful status text or exit code. | Resolved by rerunning the affected filters directly or as standalone tests; they passed. |
| Code style | The first Pint check reported formatting failures in `ProposalController`, `AssessmentAnalyzer`, `AssessmentResearchRetriever`, `LocalAssessmentModel`, `OpenAlexClient`, and `ProposalCaptureTest`. | Resolved by formatting those files. The final Pint check passed. |
| Full test suite | The first full test run failed because `PrivateFileStorageTest` still expected a `ProposalDocument` after the document-free submission workflow had removed that record. | Resolved by updating the test to verify private pitch storage. The full suite then passed: 78 tests and 445 assertions. |
| FFmpeg discovery | `Get-Command ffmpeg` found no executable on `PATH`, initially making pitch transcription readiness unclear. | Resolved: Laravel is configured to use the executable bundled by `imageio-ffmpeg`; the file exists and reports FFmpeg 7.1. It does not need to be on `PATH`. |
| Laravel Tinker | `php artisan tinker --execute` failed because PsySH attempted to write command history under the user profile, outside the permitted workspace. | Resolved by querying the local SQLite database directly for the read-only diagnostic. |
| Package-manager discovery | The WindowsApps `winget.exe` launcher was inaccessible, so `winget search llama.cpp` could not be used to locate the runtime. | Resolved by installing the official `ggml.llamacpp` Winget package directly; `llama-server.exe` version 0.4.0-dev (build 10919) is available. |
| Local inference endpoint | Requests to `http://127.0.0.1:8081/`, `/v1`, and `/v1/models` were actively refused, and no process was listening on TCP port 8081. | Resolved: `llama-server` now runs on localhost port 8081 with the application’s 8,192-token context limit. `/v1/models` responds successfully. |
| Local inference assets | Workspace searches found neither a `llama-server`/`llama-cli` executable nor a `.gguf` model file. | Resolved: the verified Qwen3-1.7B Q4_K_M GGUF is stored outside Git at `D:\CapstoneLens\models`. |
| PHP TLS trust | Laravel’s OpenAlex client failed with cURL error 60 because PHP had no configured trusted CA bundle, even though the Windows `curl.exe` request succeeded. | Resolved by configuring `curl.cainfo` and `openssl.cafile` in `D:\php\php.ini` to use the existing `certifi` bundle. A backup was created beside the PHP configuration. Certificate verification remains enabled. |
| OpenAlex selected fields | The client requested `landing_page_url` as a top-level OpenAlex `select` field, which OpenAlex rejects with HTTP 400. | Resolved by removing that invalid field; the value remains available under the already-selected `primary_location` object. A live cache-disabled query returned 10 candidates without warnings. |
| Resumable model download | A foreground download was cut off and a subsequent `curl --continue-at -` run appended a full file rather than resuming, producing an oversized invalid GGUF. | Resolved by deleting only the corrupt external artifact, downloading to a `.part` file without resume, and promoting it only after its SHA-256 matched the source metadata. |
| Qwen reasoning and schema output | The first live Qwen calls consumed the output budget in reasoning and then emitted a syntactically valid but schema-invalid assessment, including placeholder source IDs and a `feasible` criterion status. | Resolved by explicitly disabling Qwen thinking, using llama.cpp’s documented `response_format.schema` envelope, accepting `feasible` as a qualitative criterion status, and pruning unsupported source IDs rather than accepting invented citations. |
| Structured-output enforcement | This llama.cpp build did not fully enforce semantic JSON-schema constraints through the OpenAI-compatible chat route, even when the documented envelope was supplied. | The application remains the authoritative validator. It retains one repair attempt and safely falls back for malformed structure; safe formatting variance is normalized only by dropping unsupported citations. |
| Retrieval-grounded output budget | With three live academic sources, the local Qwen model exhausted the 800-token ceiling before completing the verbose assessment JSON, then fell back after the one repair attempt. | Resolved without raising the plan’s approximately 800-token limit: the prompt and grammar now cap each evidence group at one comparison and each list at two items. The real end-to-end assessment completed in 619 tokens without fallback. |
| Stale generation lock | Terminating a deliberately non-productive smoke test left the named cache lock until its 600-second TTL expired. | Resolved by confirming the server task was canceled and force-releasing only `capstonelens-assessment-generation`. Normal completed requests release the lock in `finally`. |

### Current runtime readiness

- The qualitative database migration is applied locally in SQLite (batch 8).
- The local database contains 253 published manuscripts for local retrieval.
- FFmpeg is available through the configured bundled executable.
- The frontend production build, Pint check, and full automated test suite pass (79 tests, 449 assertions).
- The verified Qwen3-1.7B Q4_K_M model is served locally on `127.0.0.1:8081` and the application completed a live synthetic qualitative assessment without fallback.
- Model weights remain outside the Git working tree. Live cache-disabled OpenAlex retrieval returned 10 academic candidates without warnings.
- The complete retrieval → ranking → context → local-model flow was verified with an unsaved synthetic proposal: three live academic sources, a model-generated `conditionally_feasible` result, and no fallback.

## Supabase/PostgreSQL attempts that failed

The entries below are taken from `storage/logs/laravel.log`. The log is local and may not exist in another clone, so the durable summary is recorded here. No password or connection URI is reproduced.

| When observed | Attempt | Failure | Meaning now |
| --- | --- | --- | --- |
| 2026-09-10 16:12 local time | Start Laravel with PostgreSQL | `PDOException: could not find driver` | The PHP PostgreSQL driver was initially unavailable. It is loaded in the current CLI now, but fixing the driver did not make the remote design dependable. |
| 2026-09-10 16:16 and repeatedly on 2026-09-11 | Resolve/connect to the Supabase session-pooler host | Hostname could not be translated/resolved | DNS/network availability prevented application database access. |
| 2026-09-10 16:44 onward | Connect to the pooler on TCP 5432 | Windows socket permission-denied errors | The runtime/network policy did not consistently permit the outbound database connection. |
| 2026-09-10 16:45 | Authenticate to PostgreSQL | Password authentication failed | At least one connection attempt also had invalid credentials or an incorrect connection identity. Do not infer that the later network failures validated the credential. |
| 2026-09-11 07:42 | Connect during a web request | Connection timed out | Even when DNS returned addresses, the remote dependency was not reliably reachable. |
| Multiple requests | Use database-backed cache and sessions | Cache deletion, session reads/writes, migrations, and normal model queries failed when PostgreSQL was unreachable | The remote database outage prevented the entire app from serving ordinary authenticated pages, not only data-management screens. |

### Configuration-switch trap

One logged attempt changed the connection name to SQLite while the PostgreSQL `DB_URL` remained present. Laravel still derived PostgreSQL host/database details from the URL, producing an error labeled with a SQLite connection while trying to reach the Supabase host.

Therefore:

- changing only `DB_CONNECTION=sqlite` is not a valid cutover;
- remove `DB_URL` from `.env` completely;
- remove leftover `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` values for the default SQLite setup;
- run `php artisan optimize:clear` before checking the connection;
- do not copy the old `.env` into a new setup.

## SQLite verification already performed

On 2026-09-11, the following was run with process-level overrides for `DB_CONNECTION=sqlite`, an empty `DB_URL`, and `DB_DATABASE=:memory:`:

```powershell
php artisan migrate:fresh --seed --force --no-interaction
```

Result: all 17 application/framework migrations completed, followed by a successful `RolesAndPermissionsSeeder` run. This confirms the current migration chain can build an SQLite schema.

The normal feature suite then reported 75 passing tests out of 76, with 456 passing assertions. The only failure was:

```text
Tests\Feature\ImportManuscriptsCommandTest::test_imports_pdf_files_from_a_folder_into_private_storage
mkdir(): File exists
```

The two tests in `ImportManuscriptsCommandTest` passed immediately when rerun alone (2 tests, 9 assertions). Treat this as a Windows filesystem/test-isolation race until reproduced. It is not evidence of a SQLite schema failure. Do not rewrite database code to address it. If it recurs, make the fixture directory unique per test/process and remove the duplicate directory-creation step.

Older log entries showed `NOT NULL constraint failed: proposal_review_assignments.assigned_at` during SQLite tests. Current migrations and the present suite no longer reproduce that failure. Do not change the assignment schema based only on the stale log; reproduce it on the current code first.

## Diagnostic attempt that is known to fail

This command successfully identifies the SQLite connection and schema, but fails while formatting table sizes/counts:

```powershell
php artisan db:show --counts
```

Observed error:

```text
The "intl" PHP extension is required to use the [format] method.
```

This is a missing optional CLI extension, not a database failure. Use `php artisan migrate:status` for the cutover check. Install/enable `intl` only if the formatted `db:show` output is actually needed.

The current PHP CLI reports `pdo_sqlite` and `sqlite3` loaded, and its SQLite build reports FTS5 support.

## What not to retry

- Do not troubleshoot Supabase DNS, port 5432, pooler selection, SSL, schemas, or passwords under the current SQLite-only decision.
- Do not install a Supabase SDK. The application used Laravel's PDO connection, not the Supabase Data API.
- Do not add Supabase Auth or Storage; Laravel auth and local private storage are already implemented.
- Do not leave `DB_URL` defined while testing SQLite.
- Do not use the live `.env` as documentation or copy any of its values into Markdown, chat, tests, or commits.
- Do not run `migrate:fresh` against an unverified connection or a database whose data has not been backed up.
- Do not add FTS5 merely to imitate PostgreSQL full-text search during the first cutover. The parameterized SQLite `LIKE` path is already functional.
- Do not treat the isolated `mkdir(): File exists` test pass as proof the race is fixed; only change it if the full-suite failure reproduces.
- Do not use `db:show --counts` as a required acceptance gate while PHP `intl` is unavailable.

## Recommended next-agent start sequence

1. Read [SQLITE-IMPLEMENTATION-PLAN.md](SQLITE-IMPLEMENTATION-PLAN.md) completely.
2. Run `git status --short` and preserve all existing user changes.
3. Verify `.env` is ignored and back up the local database/private files before any destructive migration.
4. Remove the PostgreSQL `DB_URL`, set the SQLite/file-driver configuration, and clear Laravel's cached configuration.
5. Implement the PostgreSQL-code cleanup listed in the plan.
6. Run the clean migration, feature suite, formatting check, build, and offline browser smoke test.
7. Update this file with any newly reproduced failure, its exact command, relevant error text with secrets removed, and whether it remains open or was resolved.

## Security note

The local `.env` contains a remote database URL. It was not copied into these documents. When Supabase is retired, remove the local credential and rotate/revoke the corresponding remote database password if it may have been shared outside the intended machine. Logs can contain SQL parameters, session identifiers, filesystem paths, and user metadata; do not commit them or paste them wholesale into future handoffs.
