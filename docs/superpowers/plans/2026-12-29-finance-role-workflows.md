# Panitia Keuangan Workflows Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Implement and connect the Panitia Keuangan RAB, SPJ verification, payment, nominative, SAKTI export, and archive workflows.
**Architecture:** Extend the existing finance service/controller and data model; deliver vertical slices with feature tests before changing UI. Preserve existing policy gates and financial records, then connect the dashboard to verified working routes.
**Tech Stack:** Laravel, PHP, PostgreSQL, Inertia, Vue 3, TypeScript, existing PDF/export dependencies.
**Spec:** `docs/superpowers/specs/2026-12-29-finance-role-workflows-design.md`

## Global Constraints
- Preserve current design tokens and role/assignment authorization.
- Reuse existing finance tables and routes where possible.
- Persist only required missing facts; inspect current schema before migrations.
- Do not present unsupported or fabricated data as verified.
- Do not claim SAKTI template compatibility without a supplied target format.
## Review Focus
- RAB approval must block registration until approval, and reject invalid MAK/tariff.
- Participant document verification and revisions must be scoped to assigned activities and record notes.
- Speaker/committee documents must not be inferred from attendance; show missing evidence explicitly.
- Payment date/proof and paid state must remain consistent for participant and facilitator nominative items.
- PDF archive must identify missing inputs and never silently omit required records.
---

### Task 1: RAB review and approval gate
**Files:** `FinanceController.php`, activity registration controller/service, routes, finance/activity UI, relevant feature tests.
**Interfaces:** Consume existing `budget_lines`, `budget_commitments`, `activities`, `registration` status. Produce authorized finance decision action and persisted approval state used to gate registration.
- [ ] Add failing feature tests for successful RAB approval, invalid MAK/tariff rejection, and registration blocked until approved.
- [ ] Run the tests and confirm the expected missing behavior.
- [ ] Implement the smallest server-side approval state/action and connect the UI.
- [ ] Run focused tests and related registration tests.

### Task 2: Participant and speaker/committee SPJ verification
**Files:** finance controller/service, routes, `Finance/Index.vue` and relevant SPJ pages, feature tests; migrations only if required after schema inspection.
**Interfaces:** Consume existing claims/receipts, `financial_profiles`, application documents, attendance records, and committee assignments. Produce per-document valid/returned status with notes and an activity-scoped revision queue.
- [ ] Add failing tests for document valid/revision transitions, notes, and cross-activity authorization.
- [ ] Confirm failures, then implement using existing document storage and access patterns.
- [ ] Connect participant and speaker/committee verification UI to real records.
- [ ] Run finance, document-security, and role tests.

### Task 3: Nominative documents and payment disbursement date
**Files:** nominative/payment schema if needed, `FinanceController.php`, `FinanceDocumentService.php`, `Finance/Nominative.vue`, tests.
**Interfaces:** Consume generated nominative rows and current proof/reference fields. Produce persistent transfer date, payment proof, and paid status across participant/facilitator entries, plus printable nominative and receipt documents.
- [ ] Add failing tests for transfer date, proof, paid status, and generated document output.
- [ ] Inspect current tables before any migration; implement missing field only if absent.
- [ ] Implement controller/service and UI updates.
- [ ] Run payment, finance document, and authorization tests.

### Task 4: SAKTI export and complete SPJ PDF archive
**Files:** export/document services, controller, routes, UI, feature tests.
**Interfaces:** Consume saved nominative, payment, claim, attendance, and document records. Produce CSV export plus a per-activity PDF archive containing sourced available documents and an explicit missing-document index.
- [ ] Add failing tests for export content/type and archive PDF content-type, membership, authorization, and missing inputs.
- [ ] Check installed export/PDF dependencies and reuse them; do not add dependencies without necessity.
- [ ] Implement and expose the outputs from the workflow menu.
- [ ] Run archive/export and access-control tests.

### Task 5: Dashboard synchronization and final verification
**Files:** `RoleDashboardController.php`, `Panitia/Keuangan.vue`, `ActorSimplificationTest.php`.
**Interfaces:** Consume verified routes/statuses from Tasks 1–4. Produce menu actions for all six requested workflows; no unavailable placeholder remains for implemented features.
- [ ] Add failing dashboard assertions for the six real destinations and status labels.
- [ ] Connect only verified routes and real persisted status.
- [ ] Run focused feature tests, `npm run types:check`, `npm run build`, and Hallmark sloplint.
- [ ] Click through the six workflows if local app/browser access is available; otherwise report that limitation.
