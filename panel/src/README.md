# Frontend source (S0 skeleton)

- `api/` — typed client against the API contract (`docs/API-CONTRACT-DRAFT.md`).
- `modules/` — one folder per domain, mirroring `panel/app/Domain/`:
  `catalog/`, `booking/`, `finance/`, `clients/`, `people/`, `reports/`,
  `settings/`. Each module owns its own screens, forms and API calls.
- `shared/` — UI kit (buttons, tables, dialogs, forms), theme, formatting
  (dates DD/MM/YYYY, money with the org currency symbol).
- `app/` — shell: router, auth gate, branch context, navigation.

Build decision (React vs plain JS) is made in the SDD. Either way the
build outputs static files to `panel/public/assets/` and the host serves
them with no persistent process — that is the hard constraint.
