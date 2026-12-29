# PJ Menu and Workflow Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Replace the PJ navigation with the six requested destinations and deliver the approval, monitoring, evaluation, and archive behavior.
**Architecture:** Reuse existing PJ assignment-scoped controller patterns and current operational/graduation endpoints. Add the smallest persistent KAK approval workflow and expose evaluation/archive as read-only PJ pages with assignment-scoped queries and authorized downloads.
**Tech Stack:** Laravel, Inertia, Vue 3, Pest, existing application components and database.
**Spec:** `docs/superpowers/specs/2026-12-29-pj-menu-workflow-design.md`
## Global Constraints
- Only activities assigned to the authenticated user as PJ may appear in PJ pages or be acted on.
- Admin submits KAK; PJ approval is required before Keuangan processes budget.
- Existing Pimpinan/TTE final approval remains unchanged.
- Preserve other roles and shared routes; replace PJ navigation only.
- Reuse existing dependencies, UI shell, and design tokens.
## Review Focus
- Non-PJ committee member reaches PJ endpoint: assert 403.
- KAK returned or incomplete: assert budget validation remains blocked.
- KAK approved by assigned PJ: assert budget validation can proceed.
- Survey has zero responses: assert an honest empty state and no fabricated aggregate.
- PJ requests another activity's document: assert denied/not found.
---

### Task 1: Persistent KAK approval gate
**Files:**
- Inspect and modify `database/migrations/*` only if current columns do not represent the gate.
- Modify `app/Http/Controllers/ActivitySupportController.php` or focused existing controller for Admin submit and PJ decision.
- Modify `app/Http/Controllers/FinanceController.php` for budget gate.
- Modify `routes/web.php` for Admin submit and PJ approve/return endpoints.
- Test `tests/Feature/ActivityManagementTest.php` and `tests/Feature/RoleAccessTest.php` or focused existing feature tests.
**Interfaces:**
- Admin can submit KAK for a draft activity.
- Assigned PJ can approve or return with a required note on return.
- Finance budget validation rejects pending/returned KAK and permits approved KAK.
- [ ] Write tests for submit, approve, return, reassignment/foreign PJ access, and budget gate.
- [ ] Run focused tests and confirm expected failures.
- [ ] Implement minimum persistence and authorization using existing activity/document audit conventions.
- [ ] Run focused tests and confirm pass.

### Task 2: PJ menu and route destinations
**Files:**
- Modify `resources/js/config/role-menu.ts`.
- Modify `app/Http/Controllers/RoleDashboardController.php` and `routes/web.php` only for PJ destinations lacking routes.
- Test `tests/Feature/RoleMenuConfigTest.php` and PJ route access feature tests.
**Interfaces:**
- PJ menu groups: Monitoring Kegiatan (Daftar Semua Kegiatan, Monitoring Kinerja Panitia), Persetujuan (Validasi Rencana Kegiatan, Validasi Kelulusan & Laporan), Evaluasi & Arsip (Rekap Evaluasi Penyelenggaraan, Arsip Kegiatan).
- Other Panitia positions retain their current menu and routes.
- [ ] Add assertions for exact PJ labels/URLs and unchanged non-PJ menu behavior.
- [ ] Implement menu groups and connect each item to a real destination.
- [ ] Run focused tests.

### Task 3: PJ monitoring and approval pages
**Files:**
- Modify existing `resources/js/pages/Panitia/Pj/Monitoring.vue` and `Persetujuan.vue`.
- Add controller payloads or endpoints only where current payload lacks requested live metrics.
- Test relevant PJ pages and action authorization.
**Interfaces:**
- Kinerja uses actual participant verification, attendance review, and SPJ completion data.
- Approval page separates KAK queue from graduation/final-report work and preserves existing actions.
- [ ] Test metrics and empty states with assigned activities only.
- [ ] Implement data/UI changes using current application components.
- [ ] Verify all buttons navigate or submit real actions.

### Task 4: Evaluation and archive pages
**Files:**
- Add `resources/js/pages/Panitia/Pj/Evaluasi.vue` and `Arsip.vue`.
- Modify `RoleDashboardController.php` and `routes/web.php` for assignment-scoped datasets/download routes as needed.
- Test a populated survey, no-response state, allowed file access, and cross-activity denial.
**Interfaces:**
- Evaluation aggregates actual survey responses by PJ-assigned activity.
- Archive exposes read-only document/report metadata and authorized downloads.
- [ ] Add feature tests for aggregate correctness, empty state data, and access boundaries.
- [ ] Implement read-only pages and links to existing secured downloads where possible.
- [ ] Run focused tests.

### Task 5: Verification
**Files:**
- No additional source files expected.
- Run full Pest suite and `npm run build`.
- Browser-check every PJ menu destination, KAK submit/decision, responsive layout, and console errors.
- [ ] Run full suite and build; fix regressions in scope.
- [ ] Run browser checks for PJ and confirm non-PJ menus remain intact.
