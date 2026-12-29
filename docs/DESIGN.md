---
name: SIPK BGTK Soft Blue Glass Panels
colors:
  primary: "#3B6FD4"
  primary-dark: "#2F5FC0"
  primary-light: "#4A7FE3"
  chart-active: "#5B8DEF"
  chart-inactive: "#D6E4FB"
  background-start: "#EEF4FF"
  background-end: "#DCEAFB"
  bg-base-top: "#F2F6FF"
  bg-base-mid: "#E9F1FC"
  bg-base-bottom: "#F8F0F3"
  bg-blob-blue: "rgba(91,141,239,0.30)"
  bg-blob-mint: "rgba(110,214,200,0.32)"
  bg-blob-peach: "rgba(255,196,150,0.34)"
  bg-blob-rose: "rgba(247,170,190,0.28)"
  bg-blob-gold: "rgba(244,205,110,0.22)"
  text: "#17233C"
  text-secondary: "#4A5874"
  text-muted: "#6B7893"
  surface: "#FFFFFF"
  surface-soft: "#F3F6FC"
  border: "#E3EAF6"
  input-border: "#DCE3F0"
  success: "#15803D"
  warning: "#B45309"
  danger: "#B91C1C"
  tag-blue: { bg: "#E6EEFD", text: "#2F5FC0" }
  tag-teal: { bg: "#DDF3F1", text: "#0F766E" }
  tag-amber: { bg: "#FDF0DC", text: "#9A5B0A" }
  tag-rose: { bg: "#FCE6EC", text: "#A12A4B" }
  tag-green: { bg: "#E1F4E7", text: "#15803D" }
  tag-slate: { bg: "#EDF1F7", text: "#475569" }
  tag-red: { bg: "#FDE8E8", text: "#B91C1C" }
typography:
  fontFamily: Plus Jakarta Sans
  page-title: { fontSize: 20px, fontWeight: 700 }
  card-title: { fontSize: 14px, fontWeight: 700 }
  body: { fontSize: 13px, fontWeight: 400 }
  small: { fontSize: 12px, fontWeight: 400 }
  button: { fontSize: 13px, fontWeight: 600 }
  menu: { fontSize: 13px, fontWeight: 500 }
  table-head: { fontSize: 11px, fontWeight: 600 }
  table-cell: { fontSize: 12px, fontWeight: 500 }
  tag: { fontSize: 11px, fontWeight: 600 }
  stat: { fontSize: 24px, fontWeight: 700 }
rounded:
  panel: 28px
  card: 20px
  inner: 16px
  input: 10px
  button: 12px
  pill: 999px
shadows:
  card: "0 1px 2px rgba(23,35,60,0.04), 0 8px 24px rgba(59,111,212,0.08)"
  halo: "0 12px 40px rgba(47,95,192,0.12)"
spacing:
  unit: 8px
  card-padding: 16px
  gap: 12px
  halo-padding: 6px
---

# Style
Formal, clean, modern, soft blue. Frosted glass frames holding solid white cards (frame-in-frame). Compact, readable type and generous spacing. All UI text in Indonesian.
The visual reference uses purple accents. Replace every purple with the soft blue palette here.

# Background
Colorful but calm and formal: a pastel mesh gradient, never saturated. Applies to the whole app (public, auth, and logged-in pages) so every screen feels the same. Only the background gets these extra hues; components keep the blue palette.
- Base: linear gradient at 160deg from bg-base-top (0%) through bg-base-mid (50%) to bg-base-bottom (100%).
- Mesh: five soft radial blobs layered on the base, each fading to transparent by 55 to 65% of its radius.
  - blue (bg-blob-blue) at the top left, about 12% x and 8% y, radius about 45% of the viewport width
  - mint (bg-blob-mint) at the top right, about 88% x and 12% y
  - gold (bg-blob-gold) near the center, about 50% x and 45% y, radius smaller, very subtle
  - peach (bg-blob-peach) at the bottom right, about 85% x and 80% y
  - rose (bg-blob-rose) at the bottom left, about 10% x and 88% y
- Pale sky-blue wave at the very bottom is optional and sits under the blobs.
- Implementation: one fixed, non-scrolling layer made of CSS gradients only (no large blur filters or images), behind all content. On mobile reduce blob radius by about 30%. Optional very slow drift of the blobs (40s or longer, transform only) that is disabled when prefers-reduced-motion is set.
- Limits: maximum five hues as listed, low saturation, no purple or lavender, no neon, no dark areas. Text placed directly on the background (page titles, subtitles) must keep a contrast of at least 4.5:1 against the actual pixels behind it. Verify by sampling pixels at the worst point.
- The frosted Panels (white 45% with blur) pick up these colors softly. Cards inside stay solid white.

# Surfaces: Panel (frame-in-frame)
- Panel (outer frame): white at 45% opacity, 20px backdrop blur, 1px white border at 70%, radius 28px, padding 6px, halo shadow. Used only for top-level blocks (dashboard widgets, tables, filter panels, form sections, top bar, sidebar).
- Card (inner surface): solid white, radius 20px, padding 16px, card shadow. Sits inside the Panel.
- Never nest more than two levels. Items inside a card (list rows, task cards) use a 1px border and soft shadow only, no halo.
- Soft inner card (messages, detail summaries): gradient from white to surface-soft, radius 16px.
- Modals and drawers: a Panel with a Card; backdrop overlay is deep blue at 30% with 4px blur.
- If backdrop-filter is unsupported, the Panel falls back to white at 75% with no blur.

# Components
- Card header: title (card-title) on the left, a round "more" icon button (three dots) on the right. Optional subtitle in text-muted below the title.
- Tags (chips): pill, 11px, soft tint background with dark text from the tag colors. Removable variant uses tag-slate with an x icon.
- Status pill: pill with soft tint and text, never color alone. Success = tag-green (Valid, Lulus, Cair, Terhubung). Warning = tag-amber (Menunggu, Perlu Revisi, Diproses, Manual). Danger = tag-red (Ditolak, Gagal, Dicabut). Info = tag-blue. Neutral = tag-slate.
- Buttons: radius 12px, 40px high (44px on mobile). Primary is solid primary with white text, one per screen; a full-width primary with a plus icon ends list cards ("Tambah ..."). Secondary is white with a 1px border and text color. Icon button is a 36px round white button with a border. Destructive is danger text with a soft red tint.
- Inputs: white, 1px input-border, radius 10px, 40px high (44px on mobile), label above, leading search icon for search fields, chevron for selects. Focus is a 2px primary ring at 35% opacity (thin, never a thick colored outline). Error shows a danger border and a message below.
- Multi-select: chosen values appear as removable tag-slate chips inside the field.
- Range slider: thin track in chart-inactive, selected range in primary, two round white handles with a primary border, values shown at both ends.
- Checkbox and radio: radius 6px, primary when checked.
- Filter panel: sections with small labels, then controls, footer with Reset (secondary) and Terapkan (primary). Collapsible on mobile.
- Table (inside a Card): toolbar above (search, filter select, primary action), header row in table-head with sort icons, rows 52px with 1px bottom lines only (no vertical lines), hover surface-soft, optional checkbox column, numbers right-aligned and tabular, status pills in the last column, pagination below. On mobile each row becomes a list card.
- List/task card: top row of tags, bold title, two-line description in text-secondary, footer with avatar and small icon counters and a time-left label.
- Member row: avatar (32px, round), name and email, and a compact dropdown on the right (permission or role).
- Stat card: small label, large number (stat), optional trend chip (green up, red down) in tag colors, helper text in text-muted. On role dashboard pages the card wrapper uses `.dashboard-compact`: tighter padding/radius (panel 4px/18px, card 10px/13px), stat 20px, and a smaller empty state, so dashboards stay dense; other pages keep the base sizes.
- Charts: rounded bars with chart-active for the highlighted item and chart-inactive for the rest, soft grid lines, tooltip as a white mini card.
- Icons: thin line icons, one set only (`@lucide/vue`, stroke 1.75, token colors). Use the shared components so icons stay consistent: `PageHeader` / `CardHeader` / `StatCard` / `EmptyState` (`:icon`), `DetailItem` (detail rows), `<Input :icon>` and `InputIcon` (leading icon inside fields). Decorative icons are `aria-hidden="true"`; icon-only buttons need `aria-label`. Avatars are round.
- Skeletons: soft shimmer in surface-soft. Empty states: icon, short text, one action.

# Layout
- Public and auth pages: top bar as a Panel with placeholder logo, pill menu, and Masuk/Daftar. Login and public certificate verification have no menu, one centered Panel with a Card.
- Logged-in app (all roles):
  - Sidebar: the glossy blue rail sits inside a Panel frame (frame-in-frame, padding 6px, radius 32px) floating on the left with a 12px margin. Rail inside: 72px wide, radius 26px, gradient from primary-light (top) to primary-dark (bottom) at about 92% opacity, a soft diagonal white highlight in the upper area, a 1px inner top light edge, a faint inner bottom shade, and a blue-tinted shadow. White thin-line icons, contrast at least 3:1.
  - Rail order: round white logo, Beranda, role menu items (Notifikasi is NOT in the sidebar), then pinned at the bottom Pengaturan (Profil, Keamanan Akun, Keluar) and Bantuan.
  - Active item: glossy rounded square with white 22% fill, a lighter top edge, a thin white ring and a soft glow. Hover: white 12%. Inactive icons: white at 80%.
  - Every item has a tooltip. A toggle expands the rail to 232px with labels (remembered). Items not built yet are dimmed and labeled "Segera".
  - Top bar: a Panel with a solid white inner bar (radius 20px, 56px high). Left: sidebar toggle, page title and breadcrumb. Center: wide search field with surface-soft fill and no border (Ctrl+K). Right: date chip (white, 1px border, calendar icon), role switcher chip for multi-role users, notification bell with an unread badge (opens a dropdown of recent notifications with "Lihat semua"; the full list is a normal page), user avatar. Notifikasi lives only here and in the mobile top bar, never as a menu item.
  - Content: a 12-column grid with a 12px gap. Each block is a Panel with a Card. No large outer frame around the whole page.
  - Content starts at the sidebar frame's right edge plus 20px, and the top bar shares the same left edge. The page header (title and subtitle) sits 20px below the top bar and aligns with the left edge of the white Cards, not the glass frame.
  - Tablet (768 to 1279px): same sidebar. Mobile (below 768px): no sidebar. Slim top bar plus a floating glossy blue pill bottom navigation inside a Panel, up to 5 items, the last item "Lainnya" opens the full menu as a drawer.
- Page title is 20px with a 13px subtitle. Page starts with a title on the left and the primary button on the right, then Panels.
- Tables become list cards on mobile, touch targets at least 44px, sticky primary action on mobile forms. On mobile Panel padding is 6px and Card padding 16px.

# Menu per role
(Shown as icons in the rail; Beranda is always first. Notifikasi is not a menu item.)
- Public: Beranda, Program, Pengumuman, Cek Sertifikat, Masuk, Daftar
- Peserta: Beranda, Program, Kegiatan Saya, Sertifikat, Profil
- Panitia: Beranda, Kegiatan, Peserta, Pembelajaran, Surat (actions depend on position: PJ, Ketua, Anggota, Keuangan)
- Fasilitator: Beranda, Jadwal, Materi, Penilaian, Profil
- Keuangan (PPK, PPSPM, Bendahara, Staf): Beranda, Anggaran, Klaim, Nominatif, SPJ
- Pimpinan / Plh: Dashboard, Persetujuan, Tanda Tangan, Sertifikat
- Admin BGTK: Beranda, Akun, Kegiatan, Monitoring, Master Data
- Super Admin: Beranda, Akun Admin, Keamanan, Integrasi, Audit Log
- Users with several roles get a role switcher in the top bar.

# Status badges
- Participant: Draf, Diajukan, Perlu Revisi, Valid, Ditolak, Calon Peserta, Cadangan, Konfirmasi Hadir, Peserta Aktif, Mundur, Diganti, Lulus, Tidak Lulus
- Program: Draf, Menunggu Persetujuan, Dibuka, Berjalan, Selesai, Diarsipkan

# Typography scale
Compact and readable: page title 20, card title 14, body and inputs 13, small 12, table head 11, table cell 12, tag 11, stat 24. Never below 11px, and body text never below 12px. Menu labels 13px.

# After login
Every login lands on the dashboard of the active role. For multi-role users, use the last active role.

# Motion (in code)
- GSAP for page entrance, counters and charts. Motion for button, modal, dropdown and badge feedback.
- 150 to 600ms. Respect prefers-reduced-motion.

# Do not
No purple or lavender (even though the reference uses it), no neon or saturated backgrounds, no dark theme, no new colors outside the tokens, no halo around items inside a card, no official government logos.

## Navigation

- Tombol `Kembali` di halaman anak menu (detail/sub-halaman) memakai `BackButton.vue` lewat prop `backHref` di `PageHeader`, ditempatkan di atas judul agar selalu terlihat sebelum aksi kanan.
