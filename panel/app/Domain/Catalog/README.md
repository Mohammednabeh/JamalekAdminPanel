# Catalog (S2)

Services, categories, devices, treatments — and prices.

- Tables: `services`, `service_categories`, `service_detail_lines`,
  `service_terms`, `service_devices`, `service_treatments`, `devices`,
  `treatments`, `device_branches`.
- Key rules:
  - One write path: `upsertService` writes the service + its detail lines +
    the `service_terms` mirror + device/treatment links together. A sync
    must reproduce all four writes, never `services` alone.
  - Price lives in `services.price_egp` (reference) — booking prices are
    snapshots in `bookings.price_egp` and never change when a service price
    changes. `price_kind` is `fixed` | `starting_from` | `none`;
    `price_status` is `confirmed` | `needs_confirmation` (never display a
    `needs_confirmation` price as confirmed).
  - `services.kb_id` is the link to the Knowledge Base (101/101 in the
    legacy data). No price-only action exists — every price change goes
    through the service upsert, which is the sync trigger (S5).
  - S2 also runs the KB absorption: the 4 confirmed prices
    (dark-circles-hollow-combo 2,000 / exosomes-eye 2,000 / mesobotox 4,000 /
    mesofiller 4,000, `price_status='confirmed'`) + the Emergency Glass Skin
    expansion + the plasmage source — with a dry-run diff first.
- Images (new in v2): `services.image_path` (migration 0006); upload in the
  service editor, files stored in a host folder, path synced to the KB.
