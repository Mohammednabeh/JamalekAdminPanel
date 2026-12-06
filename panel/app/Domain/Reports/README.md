# Reports (S4)

Reports, totals, statements.

- Built on: `bookings`, `payments`, `expenses`, `audit_log`,
  `cashback_ledger`, `gift_ledger`, `loyalty_events`.
- Key rules:
  - Totals are locked behind the reports permission + entry-branch scope.
  - Financial statements NEVER show voided originals + reversals by
    default; management only may request a statement showing deleted
    movements.
  - A restored expense accepts a new void (owner's decision, 2026-11-17).
  - Reports read from MySQL only — no second reporting store in v1.
