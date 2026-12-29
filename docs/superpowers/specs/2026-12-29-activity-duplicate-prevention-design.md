# Activity Duplicate Prevention Design

## Intent
Prevent Admin BGTK from creating duplicate activities by title while retaining the existing unique activity-code rule.

## Goals and constraints
- Reject titles matching another activity after trimming surrounding whitespace and comparing without case sensitivity.
- Allow an activity to retain its own title during edits.
- Validate on the server and return a field-level title error.
- Preserve the existing unique code validation and database contents.

## Approaches
- Add normalized title uniqueness validation in the shared activity service: selected. It covers both create and update requests and avoids UI-only bypass.
- Add only client-side form checking: rejected because requests can bypass the form.
- Add a database unique index: rejected for this narrowly scoped change because case/whitespace normalization needs a schema strategy and existing duplicates need a migration decision.

## Scope
Modify `ActivityService::validated()` and feature tests for duplicate create, case/space normalization, and editing the same record. No data cleanup or schema migration.
