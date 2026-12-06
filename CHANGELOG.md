# Changelog

All notable changes to Jamalek Admin Panel v2. Versions are numbered
release zips; keep the last working zip for rollback.

## [Unreleased] — review-fix round 2, 2026-12-06 (N1–N6, second strict-review report)

### Mini correction round — N7/N9/N11/N12 (docs only), 2026-12-06

Fixes 4 low documentation defects from strict reviews #2/#3 before final
SDD approval (ordered by Muhamed 2026-12-06). Docs only — no code behavior
changed (`kb/api.php` comment only, `php -l` clean); traceability still
185/185.

- **N7 — draft error codes + stale open items:** `IDEMPOTENCY_KEY_REQUIRED`
  (422, §4.4) added to the draft's error table; the footnote now names all
  three KB endpoint-specific codes (405 / 422 / 500 — all in §4.4, no
  "flagged to add" left); the two stale "Open item" paragraphs removed
  (the §5.4 path is `POST <kb_url>/api.php`, O-07 closed; §5.4.3 step 1
  is split 400/422) and replaced with a resolved note; the same comment
  fixed in `kb/api.php` (comment only). Draft is now 176 lines; the three
  SDD references to its line count updated (176).
- **N9 — §1.5 config location claim:** the "preferred outside public_html
  + installer detects" claim removed — the location is fixed
  `panel/config/config.php`, protected by `Require all denied` +
  `APP_RUNNING` + `0600`, no detection (§7.3 + code).
- **N11 — Appendix B items 2/3/4 stale S0-draft numbers:** replaced with
  counts re-derived from the regenerated migration files: 0×`DECIMAL(12,2)`
  (28×`DECIMAL(10,2)` + 9×`DECIMAL(8,2)`), 493 `VARCHAR(n)`, 31 named
  indexes inside `CREATE TABLE` (25 `idx_*` + 6 `uq_*`) with 0 `CREATE INDEX`,
  59 FK (38 `ON DELETE RESTRICT` / 21 `ON DELETE SET NULL` / 59
  `ON UPDATE CASCADE`).
- **N12 — draft inventory permission column:** all 28 rows that used module
  words now carry real permission keys from §4.8 (`services:view` /
  `services:manage`, `devices:manage`, `treatments:manage`,
  `bookings:view`/`create`/`edit`, `clients:view`/`create`,
  `payments:create`/`void`, `refunds:create`, `reports:view`,
  `permissions:manage`, `settings:manage`, `deleted:restore`); path
  deviations fixed (`POST /services/copy`, `/categories`,
  `PUT /settings`); `POST /offers` has no definition in §4.8 — marked
  as such in the draft, to be defined in S1.

Fixes the 6 defects of `docs/REVIEW2-20261206.md` before S1. N1 code fixes
by the code agent (live-tested 19/19); N4 migration regeneration by the
migration agent (live-verified: installer builds 56 tables + smoke 33/33 +
dry-run CHECK OK); N2/N3/N5/N6 + N1/N4 documentation by the docs agent
(this round, `docs/SDD.md` + this file only — no code touched).

- **N1 — HIGH — KB endpoint auth spec vs built code (fixed both sides,
  Bearer adopted):** auth unified on `Authorization: Bearer <kb_secret>`
  in `kb/api.php` + `panel/app/Sync/KbClient.php` (HMAC removed:
  `X-JAP-Timestamp` / `X-JAP-Signature`, `sign()`, `timestamp_window` gone;
  missing/wrong token → 401 `KB_UNAUTHORIZED` + attempt logged; zero HMAC
  in live code). KB success shape literal per §5.4.3
  (`{"ok":true,"applied":n,"backup":"<name>","generated":{"warning":"pending_s5 — …"}}`);
  errors in the §4.2 envelope (`ok:false` + `error:{code,message,request_id,details?}`).
  §4.4 complete, plus three endpoint-specific codes: 405
  `METHOD_NOT_ALLOWED`, 422 `IDEMPOTENCY_KEY_REQUIRED` (S5 spec, §5.4.5),
  and 500 `NOT_CONFIGURED`; 422 `VALIDATION_FAILED`
  for content validation (duplicate ids / non-numeric `price.amount`);
  malformed JSON → 400 `BAD_REQUEST` (resolves the §5.4.3 step 1 / §4.4
  conflict: 400 for structural damage, 422 for content validation);
  encode failure → 500 `INTERNAL` (no separate `ENCODE_FAILED` code).
  Path settled: `kb/api.php` (the old `knowledge/endpoint/sync.php` was a
  changeable default — O-07 closed, no file move in S5 deployment).
  Unified log `kb/data/sync_changes.log` (old `kb-write-log.jsonl` gone);
  `kb/.htaccess` denies it and passes the Authorization header through.
  Base path `/panel/api/v1/` (§4.1 governs; draft corrected from `/api`).
  Final sync endpoints are the five in §4.8 (old draft set
  `status`/`diff`/`push` dropped). CSRF on every panel mutating request
  (missing/wrong → 403 `CSRF_INVALID`; GET needs none); KB has no CSRF
  (Bearer, no session). Declared gaps stay S5 work: Idempotency +
  `sync_keys.json` (§5.4.5), multipart image upload (§5.4.6), MD/DOCX
  generation (§5.4.4), 30/min rate limit (§5.4.1), public read (§5.4.7 —
  GET returns 405), live Cloudflare test after deployment (code uses the
  standard header only — DC-06 rationale — verified locally).
  `docs/API-CONTRACT-DRAFT.md` (187 lines) now mirrors the SDD literally.
- **N4 — installer built 55 tables vs §3.5's 56, with two rejected tables
  (fixed):** migration files `panel/tools/migration/sql/0001–0007`
  regenerated verbatim from §3.5 DDL: removed `auth_sessions` +
  `kb_images`; added `currencies`, `login_attempts`, `permissions`;
  split 9 / 3 / 9 / 21 / 7 / 5 / 1 = 55 from the files + tracking table
  `migrations` (created by `MigrationRunner`, no file of its own) = **56**;
  smoke expectation updated `db-tables-55` → `db-tables-56`;
  `mapping.json`, `migrate.php`, `README.md` and
  `panel/app/Domain/People/README.md` updated. Seeds in
  `0002_seed_reference.sql`: 25 currencies, 41 permissions, 10 session
  statuses, 5 real payment methods, admin role. Documentation decisions
  recorded in SDD §3.9 + appendix B item 13: `payment_methods` is five
  real methods, not six (`pm6` «اختبار QA26» is `demo=1` test data,
  excluded per C-02); definition + seed both in 0002 (the old 0005
  parenthetical «definition in 0002, seed here» is void);
  `currencies.name_en` seeded empty (source list is Arabic-only);
  `permissions.module`/`level` derivation documented in the file header;
  `branches.soft_avoid_days` passed as `'[]'` by the installer because
  §3.5 makes it `JSON NOT NULL` with no default; documented defect (no
  code change): the installer writes `org_producer_name` /
  `org_producer_email` while §2.5/§3.6 and the 0007 seed read
  `producer_name` / `producer_email`; final migration location
  `panel/database/migrations/` (§1.6/§3.9) but the code still reads
  `panel/tools/migration/sql/` — the move itself is a separate decision,
  not done.
- **N2 — draft claimed missing, comparison never done (docs fixed):** the
  comparison §0.4 item 1 required is executed (the N1 work above) and
  §0.4 items 1 + 4, the header-table line 12 and appendix B item 11 are
  updated: the draft exists (187 lines) and now matches the SDD, with the
  comparison result recorded.
- **N3 — traceability matrix still said «two-name gap» (docs fixed):**
  REQ-AUTH-05 cell now reads «§2.2 (جدول الصلاحيات المرجعي — 41)» — the
  gap is gone since R1.
- **N5 — §7.3 claimed installer discovers a config location above
  `public_html` (docs fixed):** the installer always writes
  `panel/config/config.php`, protected by `.htaccess`
  (`Require all denied` — verified); no discovery logic, no location
  choice in the success report.
- **N6 — `POST /audit/print` cited but undefined (decided + defined):**
  the endpoint IS defined in §4.8 — an audit-event recorder, not a print
  renderer: permission = the view permission of the printed record
  (`clients:view` for the statement), payload
  `{entity_type, entity_id}` → one `audit_log` row (who printed it,
  REQ-AUD-01). §4.9 note 3 rewritten to match (printing itself is
  client-side rendering from `GET /clients/{id}/statement`); matrix
  REQ-AUD-03 already cited §4.8 and stays correct.

**Historical correction:** the v0.1.0-S0 section below still describes HMAC
(`KbClient` + KB endpoint) and 54 tables — both superseded here (Bearer
since N1; 56 tables since N4).

## [Unreleased] — review-fix round, 2026-12-06 (R1–R21, strict-review report)

Fixes the 21 defects of `docs/REVIEW-20261206.md` before S1. Code fixes by
the installer/KB agents; documentation fixes in `docs/SRS.md`,
`docs/SDD.md`, `INSTALL.md`, `panel/config/config.example.php`.

- **R1 — HIGH — permissions table wrong (docs fixed):** SDD §0.3 + §2.2
  now list the **41** names verbatim from the catalog
  (`server/src/actions.ts` 623–677, counted name by name, no duplicates),
  including `services:clinical:view` (line 653) and
  `services:price:edit` (line 648). The «extract two names» order and the
  `sessions:view` / `sessions:manage` guess are deleted; the old
  `memberships:manage` is not a catalog permission (only a D57 comment +
  a legacy-expansion check; 0 of 17 groups store it). SRS §3.1 context,
  REQ-AUTH-05 and REQ-MEM-03 now write the full prefixed names
  (`memberships:tiers:manage`, `memberships:wallet:adjust`,
  `memberships:client:change`).
- **R2 — HIGH — installer spec vs build (fixed both sides):** the wizard
  is now **7 steps** (step 6 summary — REQ-INST-11; step 7 execute + KB
  generation — REQ-INST-13). SDD §7 + appendix B item 10 updated to the
  built installer. **Decided:** the built order — admin step 4, then
  organization step 5 — is the adopted order (§7.1).
- **R3 — `config.php` shape (fixed):** `Installer::writeConfig` +
  `Config` now write/read the nested §7.3 shape (`db` / `paths` /
  `kb_secret` / `session` / `limits` / `app_key` + `APP_RUNNING` guard),
  with two documented additions above §7.3: `port` inside `db`, and
  `kb_url` / `app_url` top-level. SDD §7.3 and `config.example.php`
  rewritten to that shape.
- **R4 — migration tracking table (fixed):** the runner now records in
  `migrations` (was `schema_migrations`), matching SRS REQ-INST-05 and
  SDD §3.9.
- **R5 — environment checks (fixed):** `EnvironmentCheck` now runs **20
  checks with severity** (17 `block` + 3 `warn`: optional `intl`,
  `memory_limit`, HTTPS) — incl. `fileinfo`, `curl`, `gd`/`imagick` as a
  blocker, all five writable dirs, upload/post/memory limits, HTTPS and
  the config-not-written check; no writes as a side effect. SDD §7.2
  rewritten to the 20; SRS REQ-INST-01 aligned (`curl` added,
  block/warn distinguished).
- **R6 — appendix B items 2/3/4 (docs fixed):** rephrased with recounts
  from the S0 DDL — **41 index declarations** (40 inline `INDEX` + 1
  standalone `CREATE INDEX`; 6+7+8+18+2+0), **53 foreign keys**,
  **60 `VARCHAR` columns**, **34 `DECIMAL(12,2)` columns** (vs
  `DECIMAL(10,2)` in SDD §3.2), **zero `ON DELETE`/`ON UPDATE`** clauses.
  The five indexes are resolved in §3.4 (same declarations as §3.2's
  uuid rule, declared once in §3.5 — no second `CREATE INDEX`).
  Appendix B item 4's own «no CASCADE» is corrected: `ON DELETE`
  RESTRICT (38) / SET NULL (21), no DELETE CASCADE, with `ON UPDATE
  CASCADE` throughout §3.5.
- **R7 — SRS §9 numbers (docs fixed):** audit log **1,621** rows (was
  1,603) and **41** migration files (was 42), verified against the
  read-only work DB and the `drizzle/` folder (0001–0042 minus 0026).
- **R7 — residue (docs fixed):** the four lines the §9 fix missed —
  SRS lines 101/161 (42 → **41** migration files) and 160/380 (1,603 →
  **1,621** audit rows). Verified by grep: no `1,603` / `42 ملفًا` left
  in `docs/SRS.md`.
- **R7 — residue (docs fixed):** SDD §0.3 line 56 — first cell «42
  ملفًا» → **41 ملفًا**, matching the same row's «41 ملف `.sql`»
  (0001–0042 minus 0026). Verified by grep: no `42 ملفًا` left in
  `docs/SDD.md`; the single remaining `1,603` (line 60) is an
  intentional comparison to the 2026-11-17 snapshot and stays.
- **R8 — CREATE probe + missing fields (fixed):** `testConnection` now
  probes CREATE (+DROP) with the prefix applied; the wizard collects
  table prefix, host paths, admin e-mail and branch city. SDD §7.1/§7.2
  and §3 record them; the final S1 DDL must include `app_users.email`
  and `branches.city` (the installer still adds them when missing).
- **R9 — no rollback (fixed):** step-7 failures now roll back fully
  (drop this run's tables + delete `config.php`); SDD §7.5 already
  required it — confirmed matching.
- **R10 — KB backup name collision (fixed):** `kb/api.php` now names each
  pre-write backup `knowledge-Ymd-His-microseconds-random.json` (was
  `knowledge-Ymd-His`), so two writes inside the same second can no
  longer overwrite each other's backup. Last-10 retention unchanged;
  fixed-width fields keep lexicographic order == chronological order.
  SDD §5.4.3 updated to the built name pattern.
- **R11 — installer lock path (fixed):** the lock is now
  `panel/config/installed.lock` (was `panel/public/install/install.lock`),
  matching SDD §7.1 step 0.
- **R12 — step-jumping (fixed):** a GET for an uncompleted step now
  redirects to the highest completed step; POST actions stay guarded by
  session state. Noted in SDD §7.1.
- **R13 — wrong seed comment (fixed):** `Installer.php` now cites
  `0007_seed.sql` (was `0001_core.sql`, which has no `INSERT`).
- **R14 — password rule stricter than SDD (docs fixed to the code):**
  SDD §7.4 now requires a symbol too (≥ 12 chars + upper + lower +
  digit + symbol), matching `Installer::passwordProblems` and
  `INSTALL.md`.
- **R15 — stale evidence paths (docs fixed):** SDD §0.3 (line 55) and
  §3.1 (line 352) now cite `~/workspace/jamalek-admin-panel-v2-work/app.db`
  (was `/tmp/appdb-work.db`, which does not exist); §8.2's example
  updated the same way.
- **R16 — bare split permission names in SRS (docs fixed):** see R1 —
  full prefixed names in the §3.1 context, REQ-AUTH-05 and REQ-MEM-03.
- **R17 — live database copy out of the tree (fixed):** the byte-identical
  legacy `app.db` (+ WAL sidecars) and the generated `migration-dump.sql`
  moved to the sibling directory `../jamalek-admin-panel-v2-work/`
  (outside the repo; see its `README.md`). `migrate.php` now defaults to
  that location (`--db=` overrides; no `work/app.db` fallback),
  `--dump-sql` writes next to the source DB outside the repo, and
  `.gitignore` now also excludes `*.db` / `*.db-shm` / `*.db-wal` /
  `*.sqlite*` anywhere in the tree. References updated in `mapping.json`,
  both READMEs, CI, and this file. `docs/SDD.md` path citations (R15)
  are the docs agent's fix, after this move.
- **R18 — smoke-test count (record corrected):** the coordinator's
  «24 no-DB + 9 with-DB» split was wrong in both halves. Recounted from
  `panel/tests/smoke.php` (`check()` calls): **23 no-DB + 10 with-DB =
  33** (same total). The «14/14» HTTP installer claim has no log file
  on disk and matches no code count; the HTTP test log is to be attached
  by the verification agent.
- **R19 — mirror unverified (resolved):** re-verified from the main
  session (`dir /s`): **86 files / 1,325,755 bytes** — matches the
  coordinator's claim exactly.
- **R20 — no code change:** `Idempotency-Key` + MD/DOCX regeneration stay
  S5 work (declared gap, already logged as `pending_s5`). Now recorded
  as declared gaps in SDD §5.4.4 (MD/DOCX) and §5.4.5
  (`Idempotency-Key`) so they are not silently forgotten.
- **R21 — migration sequence unchecked (fixed):** `MigrationRunner` now
  verifies numbering order and refuses on a gap, matching SDD §3.9.

## [v0.1.0-S0] — 2026-12-06 — Foundations

S0 scope only: repository + tools + CI + installer skeleton + migration
harness + test data + API contract draft. No application features yet.

### Added

- Repository layout: `panel/` + `kb/` + `docs/` in one repo
  (remote `Mohammednabeh/JamalekAdminPanel` — creation pending, see below).
- CI (`.github/workflows/ci.yml`): `php -l` on every PHP file + the
  no-DB smoke test + the migration dry-run.
- Installer wizard (`panel/public/install/`): 7 browser steps, no shell —
  environment check, DB connection test, schema creation from the
  migration files, first admin (password ≥ 12 chars, `password_hash`),
  organization + 25-currency list + branches, atomic `config.php`
  (0600), self-lock via `installed.lock` (`panel/config/`).
- Migration harness (`panel/tools/migration/`): SQLite reader (via the
  `sqlite3` CLI — PHP here has no sqlite extension) + MySQL writer +
  `mapping.json` (DRAFT, 52 tables / 3,487 rows) + DRAFT DDL
  (`sql/0001…0006` converted from the legacy schema, `0007_seed` for the
  admin role). Dry-run report with per-table counts, samples and the
  KB-absorption preview (4 confirmed prices with
  `price_status='confirmed'`). Verified end-to-end against a local
  MariaDB 10.11: 54 tables created, 3,487/3,487 rows loaded, 0 mismatches.
- Core PHP: `Config`, `Database`, `Router`, `Session`, `ErrorHandler`,
  `EnvironmentCheck`, `MigrationRunner`, `Installer`, `Currencies` (25).
- Shared: `Validation`, `Codes` (daily-serial P/B/S/M/K rule), `AuditLog`,
  `SoftDelete` (no physical delete, ever).
- Sync (draft): `KbMapper` (settled mappings only; open mappings marked
  TODO for the SDD), `KbClient` (HMAC-SHA256), `SyncLogger`.
- Domain scope READMEs (Catalog, Booking, Finance, Clients, People,
  Reports, Settings) with the owner's fixed rules.
- KB side (`kb/`): read-only viewer (Services = home page), HMAC write
  endpoint (`replace` / `upsert_service`, atomic write, pre-write backup,
  append-only log), central `config.example.php`; admin pages removed.
- Test data (`panel/tests/data/`): synthetic only, demo-tagged
  (2 branches, 4 services, 2 clients, 1 org). No real data, no accounts.
- API contract draft (`docs/API-CONTRACT-DRAFT.md`): envelope, session +
  HMAC auth, error codes, endpoint inventory from the study.

### Notes / known gaps (SDD + later sprints own these)

- DDL is DRAFT: the SDD fixes types/widths/indexes/FK actions and the
  uuid-trigger replacement (uuid auto-fill moves to app code).
- `price_status` KB vocabulary mapping, description write rule (D10) and
  detail-line → JSON-array mapping are open (SDD).
- KnowledgeSources MD/DOCX regeneration after a KB write is S5 work; the
  endpoint logs it as `pending_s5` until then.
- No live MySQL is available in this dev VM for CI; the DB leg of the
  smoke test runs locally with `JAP_TEST_DB_*` set.
- GitHub remote: repo creation via the connector failed
  (`403 Resource not accessible by integration`) — the repo
  `Mohammednabeh/JamalekAdminPanel` does not exist yet; see README.
