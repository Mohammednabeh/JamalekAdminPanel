# Migration tools — SQLite (legacy app.db) -> MySQL (v2)

## Layout

- `migrate.php` — the harness (CLI only). Modes:
  - `--check` — validate `mapping.json` against the copied `app.db`
    (tables, columns, row counts) and check the migration files exist.
  - `--dry-run` (default) — diff report: row counts per table, samples,
    KB-absorption preview (4 confirmed prices, EGS expansion, plasmage).
    Writes `work/dry-run-report.{md,json}`.
  - `--dump-sql` — emit `migration-dump.sql` (INSERTs with explicit
    column lists, generated from the read-only copy) next to the source
    DB in `jamalek-admin-panel-v2-work/` — OUTSIDE the repo, because the
    dump is a full copy of the live data (R17).
- `mapping.json` — DRAFT mapping (52 tables / 3,487 rows) + the
  KB-absorption preview. Final mapping is fixed by the SDD.
- `sql/0001…0007.sql` — FINAL DDL taken verbatim from SDD §3.5, split per
  SDD §3.9 (regenerated 2026-12-06, N4). `0002_seed_reference.sql` seeds the
  admin role for fresh installs (INSERT IGNORE — safe on migrated DBs) plus
  the clean-template reference data (currencies, permissions, session
  statuses, payment methods).
- `work/` — **gitignored.** Harness outputs only (the dry-run reports).
  The read-only copy of `app.db` does NOT live here: since R17 (2026-12-06)
  it lives OUTSIDE the repo in the sibling directory
  `jamalek-admin-panel-v2-work/app.db` (`cp`, never move; the original is
  never written to). Pass `--db=path/to/app.db` to point the harness
  elsewhere. Never commit live data, never push it to GitHub, never copy
  it to E:\Muse, never put it in a release zip.

## Rules

- The harness NEVER writes to the source DB: every sqlite3 call opens
  the copy with `mode=ro`. (WAL sidecars `-shm`/`-wal` may appear next
  to the copy when reading; the `app.db` file itself is untouched.
  The sidecars live next to the copy outside the repo.)
- No live MySQL is required for `--check`, `--dry-run` or `--dump-sql`:
  the harness validates the mapping and generates SQL without one.
  The real load is verified separately (S0 ran it against a local
  MariaDB 10.11: 54 tables, 3,487/3,487 rows, 0 mismatches).
- PHP in this environment has **no sqlite extension** — the harness reads
  the copy through the `sqlite3` CLI, which must be in PATH.
- No physical delete, ever: soft-deleted rows (141) and reversal pairs
  migrate as-is. Demo rows (189) migrate flagged and are excluded from
  production seeds. Test accounts never migrate.
- The installer wizard runs these same SQL files via
  `panel/app/Core/MigrationRunner.php` — it never contains DDL itself.

## Regenerating the DRAFT DDL

The SQL files were generated from the legacy schema by a one-off
converter (kept outside the repo). To regenerate after the SDD changes
the target types, re-run the converter against a fresh schema dump and
re-verify with `migrate.php --check` + a load into a scratch MySQL.
