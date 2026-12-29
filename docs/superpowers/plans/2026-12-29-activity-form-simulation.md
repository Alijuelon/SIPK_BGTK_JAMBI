# Activity Form Simulation Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Add a simulation preset button to the Admin BGTK create-activity form.
**Architecture:** Fill the existing Vue form state in place with deterministic sample fields, current date-relative scheduling, and available committee options. Keep normal validation and submit as the only persistence path.
**Tech Stack:** Vue 3, TypeScript, Inertia, existing form controls.
**Spec:** `docs/superpowers/specs/2026-12-29-activity-form-simulation-design.md`

## Global Constraints
- Show the action only when creating an activity.
- Reuse current option data for committee selection.
- Confirm before replacing any non-empty user input.
- Do not create records outside the form.
- Add no dependencies or backend changes.

## Review Focus
- Existing unsaved form data: confirmation cancel must preserve it.
- Empty committee options: preset must not invent or select missing users.
- Editing an activity: preset control must not appear.
- Date rollover/month boundaries: generated dates must remain valid.
- Existing draft restoration: generated values must use the current draft-saving behavior.
---

### Task 1: Simulation preset in ActivityForm
**Files:**
- Modify: `resources/js/pages/AdminBgtk/ActivityForm.vue`
- No frontend test runner is configured; verify through typecheck/build and a manual create-form click-through if available.
**Interfaces:**
- Consumes: existing `form`, `targets`, `requirements`, `committee`, and `props.options` state.
- Produces: local `fillSimulationData(): void` action, shown only when `!isEdit`.
- [ ] **Step 1:** Add `fillSimulationData()` to populate all activity fields, one target, standard requirements for selected mode, and committee rows from available options. On non-empty form, call `window.confirm`; cancel leaves all state unchanged.
- [ ] **Step 2:** Add an accessible `Isi data simulasi` button to the create form header, using the existing `Button` component and design tokens. Keep it hidden in edit mode.
- [ ] **Step 3:** Run `npm run types:check` and `npm run build`.
- [ ] **Step 4:** If the local app is running, click the preset on a blank form, cancel/confirm replacement on a populated form, and verify edit form has no preset.
