# Welcome Scroll Motion Implementation Plan
> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.
**Goal:** Add restrained, accessible scroll reveals to public Welcome page cards and motion feedback to its menu links.
**Architecture:** Keep the change in `resources/js/pages/Welcome.vue`, reuse installed GSAP, and trigger reveals through `IntersectionObserver` without introducing a plugin or dependency.
**Tech Stack:** Vue 3, GSAP, Tailwind CSS.
**Spec:** `docs/superpowers/specs/2026-12-28-welcome-scroll-motion-design.md`

## Global Constraints
- Respect `prefers-reduced-motion: reduce`.
- Preserve existing layout, content, destinations, and design tokens.
- No new dependencies; animate only `transform` and `opacity`.

## Review Focus
- Reduced-motion preference: render content without hidden or delayed states.
- Sections not initially visible: reveal once when entering viewport.
- Menu links by keyboard: focus feedback must match hover feedback without blocking navigation.
- Empty program/announcement states: keep visible without reveal scripting.
- Repeated page navigation: do not leave stale observers or hidden content.

---

### Task 1: Welcome page motion
**Files:**
- Modify: `resources/js/pages/Welcome.vue`
- Test: existing type check, file lint, and sloplint checks.
**Interfaces:**
- Consumes: installed `gsap`; existing `.public-reveal` section markers.
- Produces: one-time scroll reveals and accessible hover/focus motion on menu links.
- [ ] Use reduced-motion-aware GSAP reveals triggered when `.public-reveal` sections enter the viewport.
- [ ] Add motion feedback to actual menu links with equivalent hover and focus-visible behavior.
- [ ] Verify types, formatting/lint, and scoped sloplint.
