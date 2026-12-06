# INSTALL.md — Jamalek Admin Panel v2

> Target: any shared host with **PHP ≥ 8.1 + MySQL/MariaDB** (Namecheap
> Stellar Plus and equivalents). No persistent process, no shell/SSH, no
> Composer, no build step on the host. Cloudflare in front is supported.

## 0. What you need before you start

1. The release zip (`JamalekAdminPanel-vX.Y.Z.zip`) — small, no `.git`,
   no test data, no 1.1 GB snapshot.
2. A MySQL database + user on the host (cPanel → MySQL Databases).
   Note the database name, username, password and host (usually
   `localhost`).
3. The public URL where the panel will live
   (e.g. `https://example.com/panel/`) and the KB URL
   (e.g. `https://example.com/knowledge/`).

## 1. Upload

1. Unzip the release locally.
2. Upload the contents so that:
   - `panel/public/` is the web root **if the host allows a subfolder as
     document root** (preferred), or
   - the whole `panel/` tree is uploaded and `panel/public/` is reached
     at `https://example.com/panel/public/` (works too; `app/` and
     `config/` stay above the web root either way).
3. Upload `kb/` to the KB location (e.g. `public_html/knowledge/`).

## 2. Run the installer wizard (browser, no shell)

1. Open `https://example.com/panel/public/install/` (or `.../install/`
   under your layout).
2. **Step 0 — Lock check.** If the system is already installed, the
   wizard shows "already installed" and no form at all. The lock file
   is `panel/config/installed.lock`.
3. **Step 1 — Environment check.** 20 checks, shown row by row: PHP
   version (≥ 8.1), extensions (`pdo`, `pdo_mysql`, `mbstring`,
   `json`, `openssl`, `fileinfo`, `curl`, `gd` or `imagick`, optional
   `intl`), writable `config/` + `storage/` + `public/uploads/` +
   `kb/images/` + `kb/data/backups/`, `upload_max_filesize` ≥ 2MB,
   `post_max_size` ≥ 10MB, `memory_limit` ≥ 128M, HTTPS, and that no
   `config.php` exists yet. A failed **blocking** check stops the
   install with a message naming the gap; the three warnings (`intl`,
   low memory, plain HTTP) never block. Fix anything red, then
   continue.
4. **Step 2 — Database + host settings.** Enter the MySQL credentials
   (host, port, database, user, password), the optional table prefix,
   and the host paths; the wizard tests the connection for real —
   including a CREATE probe — before continuing. Enter the KB URL and
   panel URL. Leave the KB secret empty to generate a random one (copy
   it — it must match the KB side).
5. **Step 3 — Connection test result.** The result of the test from
   step 2, shown immediately. No step forward until it passes.
6. **Step 4 — First admin.** Username + display name + e-mail +
   password (≥ 12 chars, mixed case, digit, symbol). This is the only
   account created; there are no test accounts.
7. **Step 5 — Organization, currency, branches.** Organization name
   (ar/en), currency (25-currency list), phone/WhatsApp/address,
   language style, client word, and at least one branch (key, name,
   city, address, hours, slot interval).
8. **Step 6 — Summary before execution.** Every setting entered, for
   review, with an explicit confirm button. "Back" edits any step
   without losing the entered values.
9. **Step 7 — Execute + success report.** Runs the migration files
   (`panel/tools/migration/sql/0001…0007`) in order, once each, creates
   the admin and the organization/branches, writes
   `panel/config/config.php` (0600, nested shape — see below), generates
   the center's first (empty) KB JSON, and locks the installer with
   `panel/config/installed.lock`. Any failure in this step rolls back
   fully (created tables dropped, `config.php` deleted — never a
   half-installed system). A KB-generation failure only warns in the
   success report and does not fail the install — the KB can be
   generated later from Settings.

Steps 2–5 only collect and validate; nothing is written to the
database before step 7. Opening a later step directly by URL redirects
to the highest completed step.

The wizard refuses to run again afterwards. To re-run it, delete
`panel/config/installed.lock` by hand (and `config.php` if you
want a truly fresh install — the wizard never overwrites a live config).

### The generated `config.php` (nested shape)

Step 7 writes `panel/config/config.php` in the nested shape (SDD §7.3):

```php
return [
  'db'      => ['host', 'port', 'name', 'user', 'password', 'prefix', 'charset'],
  'paths'   => ['panel_root', 'storage', 'kb_root', 'kb_json', 'kb_images', 'kb_endpoint'],
  'kb_secret' => '…',          // shared secret with the KB endpoint
  'kb_url'  => 'https://example.com/knowledge/',
  'app_url' => 'https://example.com/panel/',
  'session' => ['name', 'idle_timeout', 'cookie_secure', 'cookie_httponly', 'cookie_samesite'],
  'limits'  => ['image_max_bytes', 'json_max_bytes', 'multipart_max_bytes', 'image_max_px', 'kb_backups_keep'],
  'app_key' => '…',
];
```

The file carries an `APP_RUNNING` guard (a direct request returns 403)
and is written with permissions `0600`. `panel/config/config.example.php`
shows the same shape with placeholders. Environment variables
(`JAP_DB_HOST`, `JAP_DB_PORT`, `JAP_DB_NAME`, `JAP_DB_USER`,
`JAP_DB_PASS`, `JAP_DB_PREFIX`, `JAP_KB_SECRET`, `JAP_KB_URL`,
`JAP_APP_URL`) override the file values when set.

## 3. Configure the KB side

1. Copy `kb/config.example.php` to `kb/config.php` on the host.
2. Set `kb_secret` to the **same value** the installer wrote (step 2/7)
   and `json_path` to where the KB JSON lives.
3. The KB JSON itself is generated by the installer in step 7 (empty
   catalog with the center's `clinic` + `meta` data). The full catalog
   sync fills it from the panel (S5). Until then the viewer shows the
   empty center page — that is expected on a fresh install.

## 4. Verify

- Open the panel URL: the login page appears (S1+; in S0 the shell page).
- Open the KB URL: the services table appears once synced.
- Check `panel/config/config.php` exists and is `0600`; check
  `panel/config/installed.lock` exists.

## 5. Update / rollback

- Upload the new release zip (same layout), keep the previous working
  zip beside it. Re-running the installer is NOT needed for updates;
  migrations for the new version run from the panel (S6 update flow).
- Rollback: restore the previous zip + the MySQL dump from before the
  update. Backup procedure (MySQL dump + `public/uploads/` folder) is
  documented in the admin guide (S6).

## Troubleshooting

- **"Could not connect" (step 2):** wrong host/database/user/password.
  On Namecheap the host is usually `localhost`; the database user must
  be added to the database with all privileges.
- **Environment check fails on extensions:** enable them in cPanel →
  Select PHP Version → Extensions.
- **`config/` not writable:** set the folder to 0755 (or 0775 if the
  host runs PHP as a different user); never 0777.
- **Installer locked:** see step 2 note — remove
  `panel/config/installed.lock` by hand.
- **KB viewer shows "not available yet":** the JSON has not been
  generated/synced yet (S5) or `json_path` in `kb/config.php` is wrong.
