# Single Activity Seeder Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Replace old activity data with one complete ongoing sample activity while preserving existing users, roles, and master data.
**Architecture:** A manual local/testing seeder clears only an explicit inventory of activity-owned tables in a transaction, then creates the activity and related module data from existing accounts. Feature tests verify replacement and preservation before any local database run.
**Tech Stack:** Laravel, Eloquent, query builder, PHPUnit/Pest.
**Spec:** `docs/superpowers/specs/2026-12-28-single-activity-seeder-design.md`

## Global Constraints
- Seeder is manual; do not change `DatabaseSeeder`.
- Seeder refuses environments other than local/testing.
- Use exactly 12 existing participant accounts; preserve all user and role records.
- Clear only explicitly named activity-owned tables; retain master/reference tables.
- Do not run against `sipk_bgtk` until all tests pass and the target is confirmed immediately before execution.

## Review Focus
- Missing/wrong role accounts: test fails before deletion and leaves existing activity data unchanged.
- Activity-owned tables omitted from clear inventory: test seeds stale rows and asserts they disappear.
- User/role data accidentally cleared or altered: test snapshots IDs and role pairs and compares after run.
- Missing key module rows or relationships: assert classes, sessions, materials, tasks, attendance, claims, assessments, and certificate are present and linked to the new activity.
- Repeated run: assert exactly one activity remains and the second run succeeds with the same 12 participant IDs.

---

### Task 1: Make the regression fixture representative
**Files:**
- Modify: `tests/Feature/SingleActivitySeederTest.php`
- Modify: `database/seeders/SingleActivitySeeder.php`
**Interfaces:**
- Consumes: `SingleActivitySeeder::run(): void`
- Produces: A fixture containing one admin, one facilitator, four committee users, and exactly 12 participants, all with persisted role rows.
- [ ] **Step 1: Expand the test fixture** to create the required staff roles and preserve its existing stale-activity setup.
- [ ] **Step 2: Add assertions** that snapshot all user IDs and user-role pairs; verify both are unchanged after seeding. Assert stale activities are replaced and all 12 existing participant IDs are associated with the new activity.
- [ ] **Step 3: Run the focused test** with `php artisan test --filter='SingleActivitySeederTest'`; expected initial failure identifies the first unmet behavior.
- [ ] **Step 4: Correct role/account selection in the seeder** to accept the fixture's valid existing role names and fail before deletion when prerequisites are absent.
- [ ] **Step 5: Re-run the focused test**; expected pass after remaining tasks complete.

### Task 2: Bound deletion to activity-owned data and make it repeatable
**Files:**
- Modify: `database/seeders/SingleActivitySeeder.php`
- Test: `tests/Feature/SingleActivitySeederTest.php`
**Interfaces:**
- Consumes: Existing Laravel database transaction and seeder entry point.
- Produces: A reviewed explicit list of activity-owned tables, safe deletion in dependency-aware order, and repeatable creation.
- [ ] **Step 1: Inventory activity-owned tables** from migrations and foreign keys; exclude users, roles, and master/reference data.
- [ ] **Step 2: Replace dynamic `SHOW TABLES`/`activity_id` truncation** with the explicit inventory. Prefer transactional deletes respecting foreign keys; avoid `TRUNCATE` because it can implicitly commit and undermine rollback.
- [ ] **Step 3: Add stale dependent-row assertions** for representative tables and verify preservation when prerequisites fail.
- [ ] **Step 4: Add a second-run assertion** proving two invocations leave one activity and the same participant accounts attached.
- [ ] **Step 5: Run focused tests** with `php artisan test --filter='SingleActivitySeederTest'`; expected all assertions pass.

### Task 3: Verify full module coverage and suite
**Files:**
- Modify: `tests/Feature/SingleActivitySeederTest.php`
- Modify: `database/seeders/SingleActivitySeeder.php` only if test evidence requires it
**Interfaces:**
- Consumes: Safe repeatable seeder from Task 2.
- Produces: One ongoing activity with two classes, six sessions, module data, and existing account links.
- [ ] **Step 1: Assert data and relationships** for learning materials, class tasks/task definitions, assessments/settings, session participants/attendance, claims, graduation result/certificate, and activity support/finance records.
- [ ] **Step 2: Run focused tests** with `php artisan test --filter='SingleActivitySeederTest'`; expected pass.
- [ ] **Step 3: Run full suite** with `php artisan test`; expected all existing and new tests pass.

### Task 4: Run and verify against local `sipk_bgtk`
**Files:**
- No source changes unless a test-proven defect is found.
**Interfaces:**
- Consumes: Passing focused and full suites.
- Produces: Exactly one complete activity in the confirmed local database; all original user and role records preserved.
- [ ] **Step 1: Confirm runtime environment and database name** using Laravel configuration without exposing credentials; stop if environment is not local or DB name is not `sipk_bgtk`.
- [ ] **Step 2: Record pre-run user/role counts and IDs** plus activity-owned table counts for comparison.
- [ ] **Step 3: Invoke only `SingleActivitySeeder` manually** with `php artisan db:seed --class=SingleActivitySeeder`.
- [ ] **Step 4: Verify** one ongoing activity, two classes, six sessions, module coverage, 12 existing participants, and unchanged user/role snapshots.
- [ ] **Step 5: Report verification evidence and any limits**; do not run production/remote commands.
