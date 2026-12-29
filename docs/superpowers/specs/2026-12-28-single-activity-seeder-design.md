# Single Activity Seeder Design

## Intent
Replace all prior activity data with one complete ongoing sample activity for the 12 existing participant accounts, while preserving users, roles, and master data.

## Goals
- Provide two classes with three sessions each, learning materials, tasks, assessments, attendance, claims, one certificate, and supporting activity administration data.
- Keep the seeder manual, idempotent, and limited to local/testing environments.
- Prove data replacement and preservation with feature tests before running against the local `sipk_bgtk` database.

## Non-goals
- Do not modify `DatabaseSeeder` or recreate accounts/roles.
- Do not mark the activity completed or issue certificates to every participant.
- Do not touch remote/production databases.

## Constraints
- Exactly 12 existing participant accounts; at least four existing committee accounts plus existing admin and facilitator accounts.
- Delete activity-owned rows only, using an explicit list of tables; preserve users, roles, and master data.
- Run all deletion and recreation in one transaction; verify final account/role counts and activity module data.

## Approaches
- Explicit activity-owned table list: chosen for a reviewable deletion boundary and predictable preservation.
- Runtime discovery of every table with `activity_id`: rejected because it can erase unrelated/master data and truncate tables without activity ownership.
- Manually delete only the three currently known activities: rejected because it leaves orphaned dependent data and is not reliably repeatable.

## Design
Use `database/seeders/SingleActivitySeeder.php`, invoked manually and guarded to local/testing environments. Expand `tests/Feature/SingleActivitySeederTest.php` to use a realistic fixture (four committee accounts) and assert old activity data is replaced, all required modules are populated, and user/role records are unchanged. Run focused and full test suites before a separately reviewed manual local-DB execution and post-run verification.

## Builder calls
- Fix table inventory/foreign-key ordering in the seeder rather than weakening preservation assertions.
- Do not execute against `sipk_bgtk` until tests pass and the target database is confirmed immediately before execution.
