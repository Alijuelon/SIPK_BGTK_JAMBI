# Welcome Public Page Redesign

## Intent
Make the public Welcome page easier to scan and more distinctive while helping visitors find an open program, register, or verify a certificate.

## Goals
- Keep all current content, dynamic data, form behavior, and destinations.
- Replace the repeated panel/card rhythm with a more open hero, clearer program and announcement lists, and one strong certificate action area.
- Preserve SIPK BGTK's soft-blue palette, Indonesian copy, mobile reflow, keyboard access, and reduced-motion support.

## Non-goals
- No new sections, claims, statistics, imagery, dependencies, or route changes.
- No redesign of signed-in dashboards or the public header/footer structure.

## Approaches
- Keep the current panel-heavy layout and only tune spacing: lowest risk, but does not address the repeated visual rhythm.
- Rebuild the page around an open hero and content-led sections: chosen because it improves hierarchy without changing the page's behavior or data contract.
- Add custom imagery or a new theme: rejected because no new assets or palette were requested and the existing design system is explicit.

## Design decisions
- Audience: public visitors, especially GTK looking for programs and certificate checks.
- Visual language: editorial-institutional, calm soft blue, not a generic SaaS dashboard.
- Dials: ENERGY 2 / RHYTHM 2 / MOTION 1. Existing reveal motion stays restrained and reduced-motion aware.
- Hero: left-aligned headline and actions beside a compact real process summary; no invented imagery or metrics.
- Sections: program cards become a more scannable list/grid; announcements use clear rows; certificate verification remains the single high-contrast action; FAQ and help stay quiet.
- Why: content-first composition makes real program and verification tasks more prominent while the established colors preserve institutional continuity.

## Files
- `resources/js/pages/Welcome.vue`: page composition and styling only.
- `docs/superpowers/specs/2026-12-28-welcome-redesign-design.md`: approved design record.
- `docs/superpowers/plans/2026-12-28-welcome-redesign.md`: implementation and verification record.
