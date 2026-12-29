# Complete Activity Workflows Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Fill the existing ongoing activity's major workflows with linked sample data while preserving all accounts, roles, and master data.
**Architecture:** Extend the current idempotent manual seeder and its feature test; no schema changes or new dependencies. Verify with the focused test and full suite before rerunning on local `sipk_bgtk`.
**Tech Stack:** Laravel query builder, Eloquent, Pest, MySQL locally and SQLite in tests.
**Spec:** `docs/superpowers/specs/2026-12-28-complete-activity-workflows-design.md`

## Global Constraints
- Preserve users, roles, master/reference data, and activity `ongoing` status.
- Use existing 12 participants and existing staff; never create accounts.
- Keep manual seeder idempotent; use no binary uploads or schema changes.
- Confirm local environment and database name before touching `sipk_bgtk`.

## Review Focus
- FK/unique conflicts in repeat runs: second invocation must succeed and keep exactly one row per intended unique workflow record.
- Fabricated record paths mistaken for files: assert sample paths are metadata only and do not claim files exist.
- Workflow rows linked to wrong users/applications/activity: assert key foreign-key linkage for every module.
- Invalid/terminal state combinations: keep activity ongoing and verify claims, assessments, submissions, RTL, and certificates carry coherent mixed states.
- Account/role side effects: snapshot user IDs and user-role pairs and compare after seed.

---

### Task 1: Cover application, selection, assessment, and survey workflows
**Files:**
- Modify: `database/seeders/SingleActivitySeeder.php`
- Modify: `tests/Feature/SingleActivitySeederTest.php`
**Interfaces:**
- Consumes: Existing activity, applications, classes, participant IDs, staff IDs, and test fixture.
- Produces: Application profile/document/review/status histories, selection proposal/items/history, assessment questions/options/evaluations/answers, and survey completion/response records.
- [ ] **Step 1: Add assertions first** for 12 linked application profiles, application docs/review/selection rows, assessment questions/options/evaluations/answers, and survey records.
- [ ] **Step 2: Run focused test** with `php artisan test --filter='SingleActivitySeederTest'`; verify it fails for the missing workflow rows.
- [ ] **Step 3: Add minimum linked records** in the seeder using valid existing application IDs and participant/staff IDs, with varied draft/submitted/reviewed outcomes.
- [ ] **Step 4: Run focused test**; expected all new assertions pass.

### Task 2: Cover finance, task submissions, RTL, certificates, and archive
**Files:**
- Modify: `database/seeders/SingleActivitySeeder.php`
- Modify: `tests/Feature/SingleActivitySeederTest.php`
**Interfaces:**
- Consumes: Task 1 linked activity/application/evaluation IDs.
- Produces: Claim receipt/history, budget commitment, nominative list/items, task submission, RTL report/attachments/reminders, certificates, and archive bundle records.
- [ ] **Step 1: Add relationship and count assertions** for each listed workflow; verify status mixtures and that existing account IDs own records.
- [ ] **Step 2: Run focused test** and observe expected failures for missing rows.
- [ ] **Step 3: Insert valid related records** with stable unique values and fixture paths (no file creation).
- [ ] **Step 4: Add rerun assertion** ensuring second invocation replaces data and does not violate uniqueness or duplicate results.
- [ ] **Step 5: Run focused test**; expected pass.

### Task 3: Cover attendance/audits, facilitator recap, and outgoing mail
**Files:**
- Modify: `database/seeders/SingleActivitySeeder.php`
- Modify: `tests/Feature/SingleActivitySeederTest.php`
**Interfaces:**
- Consumes: Existing session, attendance, participant, facilitator, committee, and certificate IDs.
- Produces: Attendance confirmation/audit, assessment audit where applicable, session attendee, facilitator recap, outgoing-mail register, and signing-batch linkage where valid.
- [ ] **Step 1: Add assertions** for representative linked records and account/role snapshots after first and second runs.
- [ ] **Step 2: Run focused test** and verify missing-row failure.
- [ ] **Step 3: Seed the smallest complete set** that satisfies each table's required fields and foreign keys.
- [ ] **Step 4: Run focused test**; expected pass.

### Task 4: Full verification and local database refresh
**Files:**
- No source changes unless a test-proven defect is found.
**Interfaces:**
- Consumes: Passing expanded seeder test.
- Produces: Expanded sample data in confirmed local `sipk_bgtk`, with unchanged users and roles.
- [ ] **Step 1: Run** `php artisan test --filter='SingleActivitySeederTest'`; expected pass.
- [ ] **Step 2: Run** `php artisan test`; expected entire suite pass.
- [ ] **Step 3: Confirm** runtime environment is `local` and database is `sipk_bgtk`; snapshot user and role IDs/counts.
- [ ] **Step 4: Run** `php artisan db:seed --class=SingleActivitySeeder`.
- [ ] **Step 5: Verify** one ongoing activity, linked rows across all named modules, and unchanged user/role snapshots.
