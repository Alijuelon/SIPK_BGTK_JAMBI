# Monitoring Activity Cards Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Make admin monitoring activities compact and neatly arranged inside one outer card.
**Architecture:** Change only the list layout in `Monitoring.vue`. Preserve status groups, values, routes, and actions.
**Tech Stack:** Vue 3, Tailwind CSS.
**Spec:** `docs/superpowers/specs/2026-12-29-monitoring-activity-cards-design.md`
## Global Constraints
- Keep all activity information and actions.
- Do not change global `TaskCard.vue` behavior.
- Keep responsive layout and existing status colors.
## Review Focus
- No activities match a status group: omit empty group headings.
- Long titles/metadata: wrap without horizontal overflow.
- Narrow viewport: statistics and action controls wrap without clipping.
- All detail, print, recap, and graduation actions remain wired.
- Existing empty and filtered-empty state remains intact.
---
### Task 1: Compact monitoring activity list
**Files:**
- Modify: `resources/js/pages/AdminBgtk/Monitoring.vue`
- Test: existing verification only; layout is presentational.
**Interfaces:**
- Consume existing `groups` computed value and `TaskCard` slots.
- Preserve all current action handlers and URLs.
- [ ] Replace per-group outer `Panel` wrappers with one panel around grouped content.
- [ ] Reshape each `TaskCard` into a compact responsive arrangement; preserve content and actions.
- [ ] Run `npm run types:check`, `npm run build`, and scoped Hallmark `sloplint`.
