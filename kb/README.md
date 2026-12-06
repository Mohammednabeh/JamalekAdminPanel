# KB viewer + write endpoint (S0)

- `index.php` — public read-only viewer. Default view is SERVICES
  (owner's decision). No login, no admin surface.
- `api.php` — the ONLY writer of the KB JSON. Bearer-authenticated POSTs
  from the panel (see `panel/app/Sync/KbClient.php`): `replace` (whole file)
  or `upsert_service` (one service, the S5 immediate-write path). Atomic
  write, pre-write backup (last 10), append-only write log
  (`data/sync_changes.log`).
- `config.example.php` — copy to `config.php` (gitignored) and set the real
  `kb_secret` (must match the panel) and `json_path`.
- `data/` — the per-instance JSON store. It is GENERATED from the owning
  center's catalog (S5 sync), never shipped. Backups + write log live here
  too; the whole directory is gitignored.
- Removed on purpose (vs the legacy Staging/): `dashboard.php`, `admin.php`,
  `users.php`, `logout.php`, the admin-only buttons and the login link.
  The panel is the only writer now.

KnowledgeSources MD/DOCX regeneration after each write is S5 work — the
endpoint logs it as `pending_s5` until then (see `api.php`).
