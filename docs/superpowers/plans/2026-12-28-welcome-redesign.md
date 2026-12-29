# Welcome Public Page Redesign Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Make the public Welcome page more modern and easier to scan without changing its data, behavior, or destinations.
**Architecture:** Keep the redesign in the existing Vue page and reuse its props, components, Tailwind utilities, design tokens, and GSAP reveal behavior. Do not add dependencies or assets.
**Tech Stack:** Vue 3, Inertia, Tailwind CSS, GSAP.
**Spec:** `docs/superpowers/specs/2026-12-28-welcome-redesign-design.md`

## Global Constraints
- Preserve current content/data contracts, form behavior, and destinations.
- Follow `DESIGN.md`: soft-blue identity, Indonesian UI, existing tokens, reduced-motion support.
- Add no fabricated metrics, claims, imagery, routes, dependencies, or sections.

## Review Focus
- Empty programs and announcements remain understandable.
- Long program titles and announcement titles wrap without overflow.
- Certificate form remains usable at narrow widths and by keyboard.
- Reduced-motion preference keeps all content visible.
- Existing authenticated and guest actions keep their destinations.

---

### Task 1: Redesign Welcome composition
**Files:**
- Modify: `resources/js/pages/Welcome.vue`
- Test: project type check, scoped lint, Hallmark sloplint, and production build.
**Interfaces:**
- Consumes: existing `programs`, `stats`, `announcements`, `steps`, and `faqs` props and current page routes.
- Produces: same page behavior with a clearer hero and varied, content-led sections.
- [ ] Keep the hero headline, supporting copy, and actions visible as the first-screen focus.
- [ ] Recompose programs and announcements for scanning; retain empty states.
- [ ] Keep certificate verification as the single prominent action area; preserve form method/action/field names.
- [ ] Preserve keyboard focus, mobile targets/reflow, and reduced-motion behavior.
- [ ] Run `npm run types:check`, `npx vp check resources/js/pages/Welcome.vue`, the project sloplint command, and `npm run build`.
