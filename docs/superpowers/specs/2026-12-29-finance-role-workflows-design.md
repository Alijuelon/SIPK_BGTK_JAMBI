# Panitia Keuangan Workflow Design

## Intent
Make the Panitia Keuangan dashboard's six requested work areas lead to real, synchronized finance workflows while retaining the current visual system.

## Goals and constraints
- Validate and approve the activity RAB, including MAK and applicable tariff checks, before registration opens.
- Verify participant SPJ documents (ST, SPD, receipts, bank details) as valid or returned with a revision note.
- Verify speaker/committee SK, NPWP, and attendance evidence against existing attendance records.
- Calculate nominative amounts for daily allowance, transport, honorarium, and PPh 21; print nominative and receipts.
- Record transfer date and proof, then update participant/speaker payment state to paid.
- Export SAKTI data as Excel/CSV and download a complete per-activity SPJ PDF bundle for internal archiving.
- Keep dashboard styling and role/assignment access controls consistent with the current application.
- Do not expose unsupported actions as working links; each workflow state must use stored data and server-side authorization.

## Approaches
- Extend existing finance controllers, tables, documents, and pages in small vertical slices: selected. This reuses current claims, profiles, attendance, tariff, nominative, and export foundations while keeping each stage testable.
- Replace only dashboard labels: rejected because the user explicitly requested synchronized features.
- Build a parallel finance subsystem: rejected because it would duplicate existing workflows and split source-of-truth data.

## Scope
The work is a staged project: RAB approval, SPJ verification, payment date/status, nominative documents and calculation review, SAKTI export format, complete PDF archive bundle, and final dashboard navigation/status integration. Existing features are reused where they already satisfy requirements; schema changes are limited to missing persisted fields and verified against existing tables before migration. Current UI design tokens/components remain in use.

## Builder decisions
- Confirm available source documents and existing per-role authorization before adding any new verification path.
- Do not claim exact SAKTI compatibility unless a target template/spec is available; retain CSV and add XLSX only if the installed dependency supports a reliable output.
- Generate an archive PDF from actual activity/financial/attendance records; exclude documents that cannot be sourced and report them explicitly rather than fabricate content.
