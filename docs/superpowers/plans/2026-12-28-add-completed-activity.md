# Add Completed Activity Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Manual seed profile creates one completed activity with role-linked workflow data through official correspondence, alongside its existing activity.
**Architecture:** Reuse `CompletedActivitySeeder` from `ManualFlowSeeder`; keep each seeder independently callable and preserve the existing draft activity. Test the integrated profile and rerun stability.
**Tech Stack:** Laravel seeders, Eloquent, query builder, Pest.
**Spec:** `docs/superpowers/specs/2026-12-28-complete-activity-workflows-design.md`

## Global Constraints
- Preserve existing users, roles, master/reference data, current activity identity, and `ongoing` status.
- Keep reruns idempotent and validate relationships in tests before refreshing the local DB.
- Do not add uploaded binary files; use clearly named seed-path metadata consistent with existing sample records.

## Review Focus
- Manual seed reruns must not duplicate completed activity or mail: assert stable activity and outgoing-mail counts.
- Each committee position must link to completed activity and correspondence: assert four positions and linked official letters/registers.
- Existing activity must survive unchanged: assert both activity codes/statuses.

---

### Task 1: Integrate completed workflow in manual profile
**Files:**
- Modify: `database/seeders/ManualFlowSeeder.php`
- Modify: `tests/Feature/ManualFlowSeederTest.php`
**Interfaces:** Uses existing `CompletedActivitySeeder::run()`; no new public API.
- [ ] Add test assertions for completed activity, four linked committee positions, official letters and outgoing-mail rows; adjust current sole-activity/rerun counts.
- [ ] Run focused test and confirm expected failure.
- [ ] Call `CompletedActivitySeeder` after manual ongoing/draft activity setup.
- [ ] Run focused test and full test suite.
