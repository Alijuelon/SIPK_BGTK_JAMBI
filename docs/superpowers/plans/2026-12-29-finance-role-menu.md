# Finance Role Menu Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Replace the Panitia Keuangan dashboard menu with the requested grouped finance workflow.
**Architecture:** Keep the existing dashboard page and design system. Replace generic navigation cards with four menu groups, linking only to existing supported routes and rendering unavailable features as non-interactive labels.
**Tech Stack:** Laravel, Inertia, Vue 3, TypeScript, Tailwind CSS.
**Spec:** `docs/superpowers/specs/2026-12-29-finance-role-menu-design.md`

## Global Constraints
- Preserve existing design tokens and components.
- Replace only the dashboard menu presentation; do not delete existing pages/routes.
- No dead links and no unsupported feature claims.
- No backend workflow or schema changes.

## Review Focus
- Each listed route must actually exist; unavailable menu rows must not be anchors or buttons.
- Keep existing `positions` role navigation available.
- Preserve mobile wrapping and keyboard semantics.
- Maintain dashboard data/action queue behavior outside the replaced menu.
- Ensure existing routes still open from their newly named menu entries.
---

### Task 1: Replace Panitia Keuangan dashboard menu
**Files:**
- Modify: `resources/js/pages/Panitia/Keuangan.vue`
- Test: existing dashboard/role feature tests in `tests/Feature/ActorSimplificationTest.php`
**Interfaces:**
- Consumes: existing `activities`, `actions`, and `queue` props and current routes.
- Produces: four groups titled `Anggaran & Tarif`, `Verifikasi SPJ`, `Pembayaran`, `Laporan & Arsip` with supported links and clearly disabled unavailable rows.
- [ ] **Step 1:** Inspect current route targets for RAB validation, SPJ verification, nominative, payment status, SAKTI CSV, and archive bundle. Pin existing dashboard behavior in a focused feature test if no suitable assertion exists.
- [ ] **Step 2:** Replace old section-card labels/links with the four requested groups. Route RAB to the existing activity finance/budget page, claim verification to the existing finance claim panel, nominative and payment to the existing nominative page, SAKTI to existing CSV export, and archive to existing bundle. Mark unsupported Master Tarif/SBM and dedicated SPJ document verification as `Belum tersedia` without interaction.
- [ ] **Step 3:** Run the relevant role feature test and `npm run types:check`.
- [ ] **Step 4:** Run `npm run build` and `node /home/ali-juelon/.agents/skills/hallmark/scripts/sloplint.mjs resources/js/pages/Panitia/Keuangan.vue`.
