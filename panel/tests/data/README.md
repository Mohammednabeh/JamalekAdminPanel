# Test data — SYNTHETIC ONLY

Everything in this directory is invented for tests. Names, phones and
amounts are obviously fake and tagged `demo`. **No real client data, no
real prices, no test accounts** — the shipped product installs empty and
the installer creates the first (and only) admin.

- `branches.json` — two demo branches.
- `services.json` — four demo services with prices (one `starting_from`,
  one without a confirmed price).
- `clients.json` — two demo clients (fake 010 numbers, clearly marked).
- `organization.json` — a demo organization (not Jamalek).

Used by: the smoke test's DB leg (via the installer, not by direct
inserts) and by S1+ feature tests. Nothing here is ever loaded by the
installer automatically.
