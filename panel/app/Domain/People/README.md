# People (S1)

Users, groups, permissions, branch permissions, delegations, staff.

- Tables: `app_users`, `app_roles`, `user_groups`, `user_group_members`,
  `user_branch_permissions`, `staff`, `login_attempts`, `permissions`,
  `delegation_requests`. (`auth_sessions` is NOT recreated in v2 — SDD §3.1:
  PHP file sessions replace it.)
- Key rules:
  - TWO permission levels only (owner's decision). Service display is two
    permissions: general service view for everyone; devices/treatments/
    process for therapist + management only. The catalog is 41 permissions
    after the 2026-11-17 split (tiers:manage, wallet:adjust, client:change).
  - Group grants enable ("أيوه، خلي المجموعة تمكّن").
  - Non-admin delete needs an admin username+password popup; every
    non-admin delete log line names BOTH the authorizing admin and the
    session employee; rejections are logged the same way.
  - Treatments add/delete: management only; therapist edits only via
    delegation. Devices: therapist needs delegation to delete or edit.
  - No test accounts in the shipped package. The installer creates the
    first admin; roles are seeded by migration 0002 (`0002_seed_reference.sql`, admin only).
