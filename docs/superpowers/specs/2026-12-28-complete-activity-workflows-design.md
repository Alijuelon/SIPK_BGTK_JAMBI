# Complete Activity Workflows Design

## Intent
Extend the existing manual local/testing seeder so the single ongoing sample activity has linked example data across all activity workflows, making each major module testable without creating accounts or roles.

## Goals
- Populate application profiles/documents/reviews and selection history; assessment questions, answers, and surveys; claim receipts/history and nominative finance records; task submissions; RTL; certificates, archive, attendance/audits; facilitator recap and outgoing-mail records.
- Preserve existing users, roles, master data, current activity identity, and `ongoing` status.
- Keep reruns idempotent and validate relationships in tests before refreshing the local DB.

## Non-goals
- Do not change user accounts, roles, or master/reference data.
- Do not mark the activity complete or alter application state solely to make every post-activity workflow appear finalized.
- Do not add uploaded binary files; use clearly named seed-path metadata consistent with existing sample records.

## Approaches
- Expand `SingleActivitySeeder`: chosen because it remains one manual, repeatable command and one consistent fixture.
- Add a second supplemental seeder: rejected because isolated/repeated runs can leave partial or mismatched activity data.
- Add UI features to support the data: rejected; this request is data coverage, not product behavior.

## Design
Extend `database/seeders/SingleActivitySeeder.php` with related records for each identified workflow and expand its feature test to assert counts and foreign-key relationships. Use existing 12 participants and existing staff. Keep the current mixed states (including one passed participant), but do not complete the activity. Run focused and full test suites, then rerun the idempotent seeder against confirmed local `sipk_bgtk` and verify account/role preservation.

## Builder calls
- Use the schema's existing fields and table relationships; no migrations or new dependencies.
- Treat storage paths as fixture metadata; do not create fake binary uploads.
- Seed all 12 applications with profiles/review history; vary document and workflow states where valid.
