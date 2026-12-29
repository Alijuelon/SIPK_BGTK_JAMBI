# Finance Role Menu Design

## Intent
Replace the Panitia Keuangan dashboard's current menu groups with the requested finance workflow while preserving its existing visual design.

## Goals and constraints
- Organize menu entries under Anggaran & Tarif, Verifikasi SPJ, Pembayaran, and Laporan & Arsip.
- Reuse current working routes for RAB validation, claim verification, nominative generation/documents, SAKTI CSV, and SPJ archive download.
- Clearly mark items without a supporting route as unavailable, without dead links or implying the feature exists.
- Keep existing pages/routes; replace only dashboard menu presentation.
- Retain the existing design tokens and components.

## Approaches
- Replace the current four generic menu cards with four workflow groups and direct actions: selected. It makes requested tasks visible while reusing existing routes and avoids extra navigation layers.
- Keep existing menu and add a separate feature list: rejected because the old menu remains and the dashboard becomes duplicated.
- Build missing financial workflows now: rejected because the request is specifically to update the menu; missing items must not be represented as working features.

## Scope
Update the Panitia Keuangan dashboard menu in `resources/js/pages/Panitia/Keuangan.vue` and add focused coverage using the current backend/dashboard feature test conventions. No route deletion, backend workflow implementation, or schema changes.
