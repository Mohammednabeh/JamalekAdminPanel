# API Contract — DRAFT (v0.1.0-S0)

> **DRAFT.** The final contract is owned by the SDD (S1/S2) — this
> document mirrors SDD v1.0 §4 (panel API) and §5.4 (KB endpoint)
> literally. Updated 2026-12-06 (N1 fix): auth unified on Bearer,
> envelope, error codes, base path and sync endpoints now match the
> SDD exactly. Nothing here is an endpoint yet — the panel API is
> built in S1. This document fixes the shape (envelope, auth, errors)
> so frontend and backend never drift, and inventories the endpoints
> implied by the study's integration points.

## Envelope

Every response is JSON with this shape (SDD §4.2):

```json
// success
{"ok": true, "data": {...}, "meta": {"page": 1, "per_page": 25, "total": 106, "total_pages": 5}}
// failure
{"ok": false, "error": {"code": "VALIDATION_FAILED", "message": "...", "details": {...}, "request_id": "req_9f2c…"}}
```

- `data` is the resource, a list, or a page object. For a single
  operation it is the object itself; for a create it is the created
  object in full (including `id` and the generated code).
- `meta` appears only on paginated lists.
- `details` carries field-level validation errors (`{"field": "reason"}`).
- `request_id` is unique per request and is logged in the host error
  log — support asks for the `request_id`, not a screenshot.

**KB endpoint exception (SDD §5.4.3, literal):** a successful KB
write does NOT use `data`/`meta`. It returns
`{"ok": true, "applied": <n>, "backup": "<name>", "generated": {...}}`
(see "KB endpoint" below). Its error bodies use the failure envelope
above.

## Authentication

- **Panel API:** server-side session cookie (same-site, httponly,
  `session.use_strict_mode`, regenerated on login). No tokens in
  localStorage. Every request carries the branch scope of the session;
  endpoints reject out-of-scope branches with 403 `BRANCH_FORBIDDEN`.
  Every request that changes data (POST/PUT/PATCH/DELETE) carries the
  `X-CSRF-Token` header with the session token; missing or wrong token
  → 403 `CSRF_INVALID`. Read requests (GET) need no CSRF (SDD §4.3.1).
- **KB write endpoint (`kb/api.php`):** Bearer, no session (SDD
  §4.3.2 / §5.4.1). One standard header only — no custom headers
  (DC-06: custom headers risk Cloudflare 403s):
  `Authorization: Bearer <kb_secret>`. The secret is shared between
  panel config and KB config; the installer generates it. Missing or
  wrong token → 401 `KB_UNAUTHORIZED`, and the attempt is logged on
  the host (IP + time + first 8 chars of the presented token).
  No HMAC, no timestamp header, no signature. Body > 2 MB →
  413 `PAYLOAD_TOO_LARGE`.

## Error codes

SDD §4.4 (full list). Codes marked `*` are the KB endpoint-specific codes (§4.4):

| HTTP | code | meaning |
|---|---|---|
| 400 | `BAD_REQUEST` | malformed request (invalid JSON, unknown action, structurally missing fields) |
| 401 | `UNAUTHENTICATED` | no / expired panel session |
| 401 | `KB_UNAUTHORIZED` | KB endpoint token missing / wrong |
| 403 | `FORBIDDEN` | session lacks the required permission |
| 403 | `BRANCH_FORBIDDEN` | resource outside the session branch |
| 403 | `CSRF_INVALID` | missing / wrong CSRF token on a mutating request |
| 404 | `NOT_FOUND` | unknown route or id |
| 405 | `METHOD_NOT_ALLOWED` * | KB endpoint accepts POST only |
| 409 | `CONFLICT` | unique-code collision, version conflict |
| 413 | `PAYLOAD_TOO_LARGE` | payload over the limit (JSON > 2 MB, image > 2 MB) |
| 422 | `VALIDATION_FAILED` | input validation failed (`details` names every field and reason) |
| 422 | `IDEMPOTENCY_KEY_REQUIRED` * | missing idempotency key — write to the KB endpoint without an `Idempotency-Key` header (S5 spec, §5.4.5) |
| 423 | `ACCOUNT_LOCKED` | account temporarily locked (5 failed logins / 300 s) |
| 429 | `RATE_LIMITED` | too many requests (reserve; login: 10/min per IP) |
| 500 | `INTERNAL` | server error; never leaks internals; details go to the error log only |
| 500 | `NOT_CONFIGURED` * | KB secret not configured on the host |
| 502 | `SYNC_FAILED` | KB sync failed (service saved; sync pending) |

## Endpoint inventory (from the study's integration points)

Base: `/panel/api/v1` (SDD §4.1). All panel endpoints require a
session + permission; the `perm` column names the legacy permission
key (41-permission catalog). The KB endpoint lives outside this base
(see "KB endpoint" below).

### Auth & session (S1)

| method + path | perm | notes |
|---|---|---|
| `POST /auth/login` | — | username+password; regenerates session id |
| `POST /auth/logout` | جلسة | destroys session |
| `GET /auth/me` | جلسة | current user, roles, permitted branches |

### Catalog (S2)

| method + path | perm | notes |
|---|---|---|
| `GET /services` | `services:view` | list; `?branch=` scope; soft-deleted excluded |
| `POST /services` | `services:manage` | **upsertService** — service + detail lines + terms mirror + device/treatment links, one transaction; **the sync trigger** |
| `GET /services/{id}` | `services:view` | |
| `POST /services/copy` | `services:manage` | **copyServices** — "نسخة من" with full profile |
| `DELETE /services/{id}` | `services:manage` | soft delete only |
| `POST /services/{id}/restore` | `services:manage` + `deleted:restore` | management only |
| `GET /categories` | `services:view` | |
| `POST /categories` | `services:manage` | **upsertServiceCategory** — sync trigger |
| `GET /devices` · `POST /devices` | `devices:manage` | **upsertDevice** — sync trigger on link change |
| `GET /treatments` · `POST /treatments` | `treatments:manage` | **upsertTreatment** — sync trigger on link change |
| `POST /offers` | — (غير معرَّف في §4.8) | **upsertOffer** — offer price derives from line prices; **no KB position** (out of sync scope); يُعرَّف في §4.8 في S1 |

### Booking & clients (S3)

| method + path | perm | notes |
|---|---|---|
| `GET /bookings` · `POST /bookings` | `bookings:view` (GET) / `bookings:create` (POST) | price is a snapshot; never rewritten by service price changes |
| `PUT /bookings/{id}` | `bookings:edit` | **updateBooking** — may edit the stored price snapshot |
| `GET /clients` · `POST /clients` | `clients:view` (GET) / `clients:create` (POST) | basic membership auto-assigned on register |
| `GET /clients/{id}/statement` | `clients:view` | membership purchase = two lines, net zero |

### Finance (S4)

| method + path | perm | notes |
|---|---|---|
| `POST /payments` | `payments:create` | code `P<DDMMYYYY>-<serial>`; proof upload to host folder |
| `POST /payments/{id}/void` | `payments:void` | reversing movement, never physical delete |
| `POST /payments/{id}/refund` | `refunds:create` | linked refund, reason required |
| `GET /reports/*` | `reports:view` | totals locked behind reports perm + branch scope |

### People & settings (S1)

| method + path | perm | notes |
|---|---|---|
| `GET /users` · `POST /users` | `permissions:manage` | |
| `GET /groups` · `POST /groups` | `permissions:manage` | group grants enable |
| `PUT /settings` | `settings:manage` | **saveOrganization** — sync trigger (clinic + meta in KB) |
| `GET /settings/branches` · `POST /settings/branches` | `settings:manage` | per-branch rules |

### Sync (S5) — SDD §4.8 final set

| method + path | perm | notes |
|---|---|---|
| `POST /sync/ingest/dry-run` | `settings:manage` | dry-run diff report for absorption (row by row) — no writes |
| `POST /sync/ingest/apply` | `settings:manage` | apply the approved diff (`{diff_report_id}`) |
| `POST /sync/verify` | `settings:manage` | periodic verification (diff) — report only, no auto-fix |
| `GET /sync/log` | `settings:manage` | sync log (from `kb_sync_log`) |
| `GET /sync/images/orphans` | `services:manage` | orphan-image list for manual cleanup (§6) |

### KB endpoint (S5, lives on the host — `kb/api.php`)

| method + path | auth | notes |
|---|---|---|
| `POST kb/api.php` | Bearer (above) | `{"action":"replace","data":{...}}` or `{"action":"upsert_service","service":{...}}`; atomic write + backup + log. Success (SDD §5.4.3): `{"ok":true,"applied":<n>,"backup":"<name>","generated":{...}}` — `applied` = services written (replace) or 1 (upsert_service); `backup` = pre-write backup basename ("" when no file existed). Every write is logged to `kb/data/sync_changes.log`. |

**KB endpoint notes (SDD §5.4):**

- Size limits: JSON ≤ 2 MB → 413 `PAYLOAD_TOO_LARGE`; multipart
  (one image) ≤ 10 MB total; single image ≤ 2 MB (§5.4.2).
- Content validation (§5.4.3 step 1): no duplicate service `id`s,
  `price.amount` numeric or absent — failure → 422
  `VALIDATION_FAILED`, live file untouched. Malformed JSON →
  400 `BAD_REQUEST` (§4.4).
- Non-POST → 405 `METHOD_NOT_ALLOWED`.
- **Declared gaps (S5 work, NOT implemented):** `Idempotency-Key`
  handling + `sync_keys.json` (§5.4.5, R20); multipart image upload
  (§5.4.6) — the endpoint is JSON-only until S5; MD/DOCX
  regeneration after each write (§5.4.4) — recorded as `pending_s5`
  in the log; rate limiting 30 req/min per IP → 429 (§5.4.1);
  public filtered GET read (§5.4.7) — GET currently returns 405.
- **Resolved in fix round 2 (2026-12-06, N1/N2 — former open items, removed):** SDD §5.4 now names the built path `POST <kb_url>/api.php` (O-07 closed; the old default `knowledge/endpoint/sync.php` is abolished), and §5.4.3 step 1 is split the same way as §4.4 (400 for malformed JSON, 422 for content validation). No open item remains on the KB endpoint path or the 400/422 split.

## Versioning

- The contract is versioned with the release (`v0.1.0-S0` → `v0.2.0-S1` …).
- Breaking changes bump the minor version and are listed in CHANGELOG.md.
- The legacy implicit `getSnapshot` contract is retired: no endpoint
  returns an untyped snapshot; every shape is declared here first.
