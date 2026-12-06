# Jamalek Admin Panel v2

Commercial beauty-center management system — a full rebuild in **PHP 8 +
MySQL/MariaDB** for shared hosting (no persistent processes, no shell,
FTP deploy, Cloudflare in front). One repository holds the panel, the
Knowledge Base viewer + write endpoint, and the docs.

> **Status: v0.1.0-S0 — foundations.** The repository, tools, CI, installer
> wizard, migration harness (SQLite → MySQL) and the KB skeleton are done
> and verified. The application itself is built sprint by sprint
> (S1 core → S7 cutover). See `CHANGELOG.md` and `docs/`.

## Layout

```
panel/                  The admin panel (the product)
  app/Core/             Router, Config, Database, Session, ErrorHandler,
                        EnvironmentCheck, MigrationRunner, Installer, Currencies
  app/Domain/           Catalog, Booking, Finance, Clients, People, Reports, Settings
  app/Sync/             KB mapper, endpoint client, sync log (S5)
  app/Shared/           Validation, Codes, AuditLog, SoftDelete
  config/               config.example.php (real config.php is installer-written, gitignored)
  public/               Web root: index.php, install/ wizard, uploads/
  src/                  Frontend source (built to static assets at release)
  tests/                Smoke test + synthetic data (demo-tagged, no real data)
  tools/migration/      SQLite -> MySQL harness, mapping.json, sql/ migrations
kb/                     Public KB viewer (services = home) + Bearer write endpoint
docs/                   API-CONTRACT-DRAFT.md (SRS/SDD live here — parallel track)
```

## Fixed decisions (owner, 2026-12-06)

- Stack PHP+MySQL, full SDLC + Agile + modular; a human developer must be
  able to reproduce and modify it without an AI agent.
- The product ships **empty**; Jamalek's current data loads as one instance
  for the server deploy. Every sold center = its own instance, its own KB
  generated from its own catalog.
- KB sync is **immediate on save** (no review); the KB admin button is
  removed; the KB home page is Services; dashboard images sync to the KB;
  all Jamalek data is dynamic; footer: ComInt Solutions —
  Comintsolutions@gmail.com.
- The 4 prices are **confirmed** on absorption: dark-circles-hollow-combo
  2,000 / exosomes-eye 2,000 / mesobotox 4,000 / mesofiller 4,000 EGP
  (`price_status='confirmed'`).
- No physical delete, ever. No test accounts in the package.

## Install

See [INSTALL.md](INSTALL.md) — upload, run the browser wizard
(`panel/public/install/`), done. No shell needed.

## Development

```sh
php -l $(find panel kb -name '*.php')   # syntax check every PHP file
php panel/tests/smoke.php               # no-DB smoke test
php panel/tools/migration/migrate.php --dry-run   # migration diff report
```

Migration work needs a read-only copy of the legacy `app.db` OUTSIDE the
repo at `../jamalek-admin-panel-v2-work/app.db` (sibling directory; see
`panel/tools/migration/README.md`). It holds real password hashes and
client data — it must never enter the tree, a release zip, or git.
Pass `--db=path/to/app.db` to point the harness elsewhere.
A live MySQL server is **not** required for the dry-run; the harness
validates the mapping and generates the SQL dump without one.

## Releases

Numbered zips + CHANGELOG.md; keep the last working zip for rollback.
`main` is the release branch; every approved change is committed and pushed.
