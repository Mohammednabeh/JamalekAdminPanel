# Settings (S1)

Organization, branches, hours, currency, language, goals.

- Tables: `meta`, `branches`.
- Key rules:
  - ALL Jamalek data is dynamic (settings/database) — nothing static in
    code. That includes: org name (ar/en), currency (from the 25-currency
    list in `Core/Currencies.php`), language style, client word, branches
    (name/address/hours/working days/interval/enable), monthly goal,
    producer footer (ComInt Solutions — Comintsolutions@gmail.com).
  - Branch/appointment rules are configurable per branch; new branches are
    addable; the monthly goal is editable.
  - `saveOrganization` is a sync trigger (S5): org/branch/hours/phone/
    currency/language changes update the `clinic` + `meta` sections of the
    KB JSON — which still holds stale clinic data (فيلا 75, hours
    10:30–18:00) until the first sync after cutover.
  - Hours never appear on the (client) homepage — only at booking.
