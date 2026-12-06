# Clients (S3)

Clients, tags, remarks, forms, memberships and packages per client.

- Tables: `clients`, `client_tags`, `client_tag_links`, `client_remarks`,
  `client_forms`, `client_memberships`, `client_packages`.
- Key rules:
  - Every client is placed in the basic membership (عضوية جميلة / classic)
    automatically on registering; it carries no benefits except cashback on
    offers that carry cashback.
  - Client #8's 9,450 EGP balance (from a 10,000 EGP payment on a 550
    booking) is a data question for the owner, not a rule — do not
    "fix" balances in code.
  - Dates display as Egyptian DD/MM/YYYY (owner's preference).
  - Client data is personal: list endpoints are branch-scoped and
    permission-checked; nothing client-identifying is ever logged.
