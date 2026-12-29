# Panitia Ketua Workflows Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give Panitia Ketua one activity detail page with six working workflows for setup/RAB, team, participants, monitoring, graduation, and final report.

**Architecture:** Extend `PanitiaActivityController`'s position-specific tabs and payload dispatch, reusing existing services, controllers, and embedded Vue pages where possible. Add only the missing persistence and endpoints for Ketua-owned activity changes, operational issue reports, and report evaluation narrative. Keep all new writes position-authorized in their controllers and preserve existing policy and role-matrix semantics.

**Tech Stack:** Laravel 12, Inertia, Vue 3 + TypeScript, Pest, Node E2E, existing PDF and storage services.

**Spec:** Confirmed in conversation summary: six Ketua workflows, Pendekatan A, preserve `CommitteeAccess`, `ActivityPolicy`, and `PanitiaPositionMatrixTest` invariants.

## Global Constraints

- Preserve existing `CommitteeAccess`, `ActivityPolicy`, and `PanitiaPositionMatrixTest` invariants unless the Ketua workflow explicitly requires an aligned change.
- Ketua setup submission must not replace draft-owner `ActivityPolicy::update` or `submit` behavior for `admin_bgtk` and draft creators.
- Panitia position determines authority per activity; do not use a user's default position for write authorization.
- Reuse the existing `activity_committees`, `session_facilitators`, `proposed_facilitators`, `activity_rab_items`, and `session_attendees` data.
- Keep the six tabs reachable at `/panitia/kegiatan/{activity}?menu=...`; embedded pages hide their standalone chrome.
- Do not add dependencies or rewrite unrelated role workflows.

## Review Focus

- A Ketua can only edit/submit setup for an activity where their per-activity position is `ketua`; PJ, Anggota, Keuangan, and unassigned users cannot use the new writes. Test every unauthorized role.
- Setup submission and report submission are idempotency-sensitive; concurrent or repeated submissions must not overwrite timestamps, duplicate notifications, or lose existing draft/RAB data. Test repeat requests.
- A session, facilitator, RAB item, or issue ID from another activity must not be readable or mutable through this activity's route. Test cross-activity IDs.
- Existing participants, graduation decisions, and report approvals must remain intact when the Ketua tab shell and payloads change. Extend the role-matrix and lifecycle tests.
- Empty activities and activities with no sessions, facilitators, RAB items, or evaluations must render usable empty states without failing PDF generation. Test each payload and report rendering.

---

### Task 1: Ketua tabs and list navigation

**Files:**
- Modify: `app/Http/Controllers/PanitiaActivityController.php`
- Modify: `resources/js/pages/Panitia/ActivityDetail.vue`
- Modify: `resources/js/pages/Panitia/Ketua/Kegiatan.vue`
- Modify: `resources/js/lib/back.ts`
- Test: `tests/Feature/PanitiaKetuaWorkflowTest.php`
- Test: `tests/e2e/panitia-activity-menu.test.mjs`

**Interfaces:**
- Produces six Ketua menu keys: `pengaturan`, `tim`, `peserta`, `pembelajaran`, `kelulusan`, `laporan-akhir` (keep `presensi` as its own existing tab only if needed for the required attendance recap; do not remove existing tab coverage).
- `PanitiaActivityController::section()` dispatches the new keys to focused payloads or existing controllers; `ActivityDetail.vue` maps each displayed key to a real component.

- [ ] **Step 1: Write failing tests** for Ketua's six menu entries, per-activity access, fallback menu, and `/panitia/kegiatan/${row.id}?menu=` links.
- [ ] **Step 2: Run tests** with `php artisan test tests/Feature/PanitiaKetuaWorkflowTest.php --compact` and `node tests/e2e/panitia-activity-menu.test.mjs`; confirm failures are missing menu/routes, not setup errors.
- [ ] **Step 3: Implement tab routing and link updates** using existing embedded components. Remove only obsolete Ketua mappings from `useActivityBack`; route embedded back links to the dynamic activity page when an activity ID is available.
- [ ] **Step 4: Run the same tests** and confirm pass, including unchanged facilitator-only access assertions.

### Task 2: Pengaturan Kegiatan & RAB

**Files:**
- Modify: `routes/web.php`
- Modify: `app/Http/Controllers/PanitiaActivityController.php`
- Modify: `app/Http/Controllers/ActivitySupportController.php`
- Modify: `app/Support/CommitteeAccess.php` only if a narrowly scoped helper is required
- Create: `resources/js/pages/Panitia/ActivitySettings.vue`
- Test: `tests/Feature/PanitiaKetuaWorkflowTest.php`

**Interfaces:**
- Read payload includes schedule, quota, targets, requirements, RAB items/total, workflow status, and `canManage`.
- Add an activity-scoped update endpoint for schedule/quota/targets/requirements, a submit-to-PJ-and-Keuangan endpoint, and allow Ketua to use existing RAB endpoints without granting the same permission to other positions.
- Submission records explicit status and timestamps, audits the transition, and notifies the assigned PJ and Keuangan through the existing notification service.

- [ ] **Step 1: Add failing feature tests** for Ketua edits, validation, RAB CRUD, successful submission, repeat submission, and forbidden writes by other positions.
- [ ] **Step 2: Run the focused test** and verify the expected authorization/route failures.
- [ ] **Step 3: Implement validation and transactional writes**; constrain all RAB item queries by `activity_id`. Preserve existing draft workflow and `budget_validated_at` logic.
- [ ] **Step 4: Build the settings/RAB tab** with labelled controls, validation feedback, disabled submitted state, actual RAB actions, and empty state.
- [ ] **Step 5: Run feature tests and `npm run build`**; expect all focused tests and build to pass.

### Task 3: Tim Panitia & Narasumber

**Files:**
- Modify: `app/Http/Controllers/PanitiaActivityController.php`
- Modify: `app/Http/Controllers/RoleDashboardController.php` only if reuse of its current team payload is needed
- Modify: `resources/js/pages/Panitia/Ketua/TimPanitia.vue`
- Create: `resources/js/pages/Panitia/ActivityTeam.vue` only if the existing global team page cannot be embedded without changing its contract
- Test: `tests/Feature/PanitiaKetuaWorkflowTest.php`

**Interfaces:**
- Team payload lists committee names, positions, and assignment letter metadata from `activity_committees`; facilitator roster combines `session_facilitators` with `activities.proposed_facilitators` and identifies each session.
- This workflow is read-only; do not add editing or assignment powers not requested.

- [ ] **Step 1: Add failing payload assertions** for committee rows, session facilitators, proposed facilitators, and empty collections.
- [ ] **Step 2: Run the focused tests** and verify missing payload failures.
- [ ] **Step 3: Add the smallest activity-scoped payload** and render it in the `tim` tab and existing Ketua team page as appropriate.
- [ ] **Step 4: Re-run focused tests and `npm run build`**; expect pass.

### Task 4: Approval Peserta

**Files:**
- Modify: `app/Http/Controllers/ParticipantController.php`
- Modify: `resources/js/pages/Participants/Index.vue`
- Test: `tests/Feature/PanitiaKetuaWorkflowTest.php`
- Test: `tests/Feature/PanitiaPositionMatrixTest.php` only to assert existing position boundaries remain unchanged

**Interfaces:**
- Reuse `QuotaService` and existing selection proposal/confirmation flow. Expose the `Approve Peserta` action only to Ketua when applicant documents have been reviewed and the applicant has an eligible status.
- Keep Anggota's document review ability and prevent Anggota/PJ/Keuangan from confirming participants.

- [ ] **Step 1: Add failing tests** for document-review prerequisite, eligible status, quota bounds, selected/confirmed state, and unauthorized positions.
- [ ] **Step 2: Run focused tests** and confirm the missing approval behavior.
- [ ] **Step 3: Implement the narrow approval action** through `QuotaService`, preserving its existing audit/notification semantics.
- [ ] **Step 4: Add a clearly named `Approve Peserta` control** in the existing participants tab, with actual submission and validation feedback.
- [ ] **Step 5: Run participant and position-matrix tests plus `npm run build`**; expect pass.

### Task 5: Monitoring Kelas & Presensi

**Files:**
- Modify: `database/migrations/<timestamp>_create_activity_technical_issues_table.php`
- Modify: `app/Http/Controllers/AttendanceReviewController.php`
- Modify: `app/Http/Controllers/LearningScheduleController.php`
- Modify: `routes/web.php`
- Modify: `resources/js/pages/Attendance/Recap.vue`
- Modify: `resources/js/pages/Panitia/Learning.vue`
- Test: `tests/Feature/PanitiaKetuaWorkflowTest.php`

**Interfaces:**
- Attendance recap includes participant/session JP data plus `session_attendees` for facilitator/committee attendance.
- Add activity-scoped technical issue create/list support with fields `class_session_id` (nullable, same activity), `description`, `status`, `reported_by`, and timestamps; Ketua can report, committee can view. Use the existing activity/team context, not a separate ticketing subsystem.

- [ ] **Step 1: Add failing tests** for daily staff attendance visibility, issue creation/listing, validation, cross-activity session rejection, and non-Ketua write denial.
- [ ] **Step 2: Run focused tests** and verify missing payload/endpoint failures.
- [ ] **Step 3: Create the minimal issue table and authorized endpoints**; retain existing session-attendance and facilitator permissions.
- [ ] **Step 4: Render attendance and issue reporting in the relevant tabs** with empty and validation states.
- [ ] **Step 5: Run focused tests and migration rollback/forward checks**; expect pass.

### Task 6: Validasi Kelulusan

**Files:**
- Modify: `app/Http/Controllers/GraduationController.php`
- Modify: `resources/js/pages/Graduation/Index.vue`
- Test: `tests/Feature/PanitiaKetuaWorkflowTest.php`
- Test: `tests/Feature/PanitiaPositionMatrixTest.php`

**Interfaces:**
- Expose per-participant attendance JP/percentage and facilitator scores already calculated by `GraduationRecommendationService`.
- Ketua's `Setujui Kelulusan` action records decisions and forwards the completed decisions to PJ; PJ remains the only finalizer. Reuse the existing graduation result lifecycle and do not conflate forwarding to finance with forwarding to PJ.

- [ ] **Step 1: Add failing tests** for displayed JP/scores, Ketua decision/forward action, missing decisions/blockers, repeat forwarding, and PJ-only finalization.
- [ ] **Step 2: Run focused tests** and verify missing forwarding behavior.
- [ ] **Step 3: Implement a distinct, audited forward-to-PJ state** without changing `can_decide`/`can_finalize` policy semantics.
- [ ] **Step 4: Render the review data and `Setujui Kelulusan` action** only when `permissions.can_decide` allows it.
- [ ] **Step 5: Run graduation and position-matrix tests plus build**; expect pass.

### Task 7: Laporan Pelaksanaan Kegiatan

**Files:**
- Modify: `database/migrations/<timestamp>_add_evaluation_narrative_to_activities.php`
- Modify: `app/Models/Activity.php`
- Modify: `app/Http/Controllers/GraduationController.php`
- Modify: `app/Services/ArchiveService.php`
- Modify: `resources/js/pages/Graduation/Index.vue`
- Test: `tests/Feature/PanitiaKetuaWorkflowTest.php`

**Interfaces:**
- Ketua can generate the draft with `ArchiveService::generateFinalReport`, save evaluation narrative, and submit it to PJ using the existing report lifecycle.
- The generated PDF includes escaped evaluation narrative; existing uploaded-report handling and PJ approval remain intact.

- [ ] **Step 1: Add failing tests** for draft generation, narrative save/render in PDF HTML, escaping, Ketua-only submit, and PJ review lifecycle compatibility.
- [ ] **Step 2: Run focused tests** and verify missing narrative/draft behavior.
- [ ] **Step 3: Add the nullable narrative field and activity-scoped save endpoint**, and include escaped narrative in generated report output.
- [ ] **Step 4: Add the final-report tab controls** for generation, narrative editing, and submit-to-PJ, with submitted state.
- [ ] **Step 5: Run focused tests and `npm run build`**; expect pass.

### Task 8: Full verification

**Files:**
- Test: `tests/Feature/PanitiaKetuaWorkflowTest.php`
- Test: `tests/Feature/PanitiaPositionMatrixTest.php`
- Test: `tests/e2e/panitia-activity-menu.test.mjs`

- [ ] Run `php artisan test`; expect the full Pest suite to pass.
- [ ] Run `npm run build`; expect no TypeScript or bundler errors.
- [ ] Run `node tests/e2e/panitia-activity-menu.test.mjs`; expect all route/menu and embedded-page assertions to pass.
- [ ] Run the project's `sloplint.mjs`; expect zero Floor failures and zero unresolved Reflex warnings.
- [ ] Verify the resulting UI at narrow and desktop widths, including keyboard focus, empty data, validation failures, and disabled/submitted states.

