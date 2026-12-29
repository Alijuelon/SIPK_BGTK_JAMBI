# Monitoring activity cards

Use one outer panel for the admin monitoring activity list. Keep the existing status groups and all activity data/actions, but render each activity as a compact row-like card with its title/status, date and quota, metrics, and actions arranged in a responsive grid. Keep the existing status color semantics. No global card component changes.

Chosen approach: localize layout changes to `resources/js/pages/AdminBgtk/Monitoring.vue`; changing `TaskCard.vue` globally risks unrelated screens, while the existing slot supports this local layout.
