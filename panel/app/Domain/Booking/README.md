# Booking (S3)

Bookings, sessions, blocked times, waitlist, follow-ups, reviews.

- Tables: `bookings`, `client_sessions`, `blocked_times`,
  `waitlist_entries`, `followups`, `reviews`, `session_status_defs`.
- Key rules:
  - Full booking lifecycle: booked -> confirmed -> session(s) -> completed /
    cancelled, with paid tracking (a booked client must show whether they
    paid — the open question from the build).
  - Booking price is a snapshot (`bookings.price_egp`); changing a service
    price never rewrites history.
  - A session must end by the branch closing time (22:00 rule — awaiting the
    owner's verdict; do not hard-code it until decided).
  - Branch scope: every booking belongs to a branch; users only see their
    permitted branches.
  - Booking stays WhatsApp + human confirmation until the owner says
    otherwise; instant online booking is an open question, not a default.
