# Monitoring Graduation Popup Design

## Intent
Open the existing graduation view as a popup from the Admin BGTK Monitoring card, matching the attendance recap popup and keeping the full-page route available.

## Goals and constraints
- Reuse `Graduation/Index.vue` and the existing `GraduationController::payload()` so displayed data and permission flags stay canonical.
- Add an embedded JSON response for the existing activity graduation URL; the normal request still renders the full page.
- Keep Admin BGTK read-only. Existing mutation policies remain authoritative.
- Show loading and error states; use the shared accessible `Modal` component.
- No new dependencies or duplicate graduation UI.

## Approaches
- Reuse existing graduation page inside a modal, backed by the same payload: selected. Least duplication; preserves the current feature.
- Build a separate read-only modal view: rejected because it duplicates graduation presentation and may drift.
- Keep navigation to the full page: rejected because the request is to show it in a popup.

## Scope
Modify the graduation controller response negotiation and Admin Monitoring card/modal. Add a feature test for embedded JSON while retaining the current page response and authorization. No changes to graduation workflow or role permissions.
