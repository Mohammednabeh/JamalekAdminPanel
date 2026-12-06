# Finance (S4)

Payments, refunds, expenses, offers, packages, memberships, gift cards,
cashback, loyalty, promotions, retail sales, inventory.

- Tables: `payments`, `payment_methods`, `expenses`, `offers`,
  `offer_lines`, `packages`, `client_packages`, `membership_tiers`,
  `membership_purchases`, `client_memberships`, `gift_cards`,
  `gift_ledger`, `cashback_ledger`, `loyalty_events`, `promotions`,
  `retail_sales`, `inventory_items`, `resources`, `posts`.
- Key rules (owner's decisions, 2026-11-16/17):
  - NO physical deletion anywhere. A financial delete writes a linked
    REVERSING movement (same amount, opposite sign); the original stays
    marked voided. Original + reversal are hidden from normal statements;
    management only may request a statement showing deleted movements.
  - Every code carries today's date + daily serial: PREFIX + DDMMYYYY +
    '-' + serial (e.g. P17122026-001). See `Shared/Codes.php`.
  - Membership purchase shows in the client statement as TWO lines:
    credit "شراء عضوية" + debit "سداد قيمة عضوية", net zero.
  - Totals are locked behind the reports permission + entry-branch scope.
  - Payment proof upload (`payments.proof_blob_key` in legacy) becomes a
    host-folder file in v2; the column stays until the SDD renames it.
  - Offers/packages have NO place in the KB JSON — out of sync scope
    unless the owner decides otherwise.
