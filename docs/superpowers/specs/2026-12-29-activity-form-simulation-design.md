# Activity Form Simulation Design

## Intent
Help Admin BGTK prepare a complete activity form quickly for manual simulation.

## Goals and constraints
- Add an `Isi data simulasi` action only when creating an activity.
- Fill existing activity fields, target, requirements, and committee using current option data.
- Use clearly labeled sample values and dates relative to today.
- Confirm before replacing entered form data; normal save remains the only persistence action.
- Do not create classes, sessions, participants, or downstream workflow records.
- Keep the existing form, validation, and draft-saving behavior.

## Approaches
- Fill the current form from one explicit action: selected. It is the smallest way to speed up the existing workflow while preserving review and save.
- Seed an end-to-end activity after save: rejected for this request because it changes multiple workflows and creates records beyond the activity form.
- Add a new backend seeder/API: rejected because the existing client-side form already owns all required inputs and option lists.

## Scope
Modify `resources/js/pages/AdminBgtk/ActivityForm.vue`. Add a focused test for generated form values and existing-data confirmation behavior using the project's current frontend test setup, if available. No backend, routes, or schema changes.
