# Dashboard Panitia Charts Design

## Intent
Make the panitia dashboard's activity and role summary easier to scan with modern interactive charts and KPI cards.

## Goals
- Show total, active, and completed activity KPIs.
- Show monthly activity counts in a smooth line chart using actual activity dates.
- Show assignment counts by role in an interactive donut chart.
- Keep the existing action list and count badges.

## Non-goals
- No new filters, date controls, or activity metrics.
- No fabricated monthly values for periods without records.
- No dependency additions.

## Constraints
- Follow the existing `DESIGN.md` palette and dashboard conventions.
- Use the installed ECharts dependency and existing chart patterns.
- Keep charts responsive and provide accessible labels/tooltips.

## Approaches
- CSS-only bars: minimal, but not the requested interactive line and donut charts.
- Existing ECharts integration: smooth line and donut, interactive tooltips, reuses project dependency. Selected.
- Add another charting library: unnecessary dependency and inconsistent with the project.

## Design
Add monthly activity counts to the panitia dashboard response, calculated from assigned activities' available dates. Render three KPI values plus an ECharts smooth line chart for monthly counts and an ECharts donut for role distribution inside the existing summary card. Keep the action badges unchanged. Months with no source records are not represented as invented values.

## Open implementation decisions
Use the existing `BarChart.vue` lifecycle/responsive pattern as a reference, but keep the new chart rendering scoped to this dashboard to avoid changing other chart users. Test backend aggregation in `PanitiaDinamisTest.php`; run typecheck, targeted lint, and Hallmark sloplint.
