# Laporan Redesign UI — Tahap 3 & 4

Acuan: `DESIGN.md`, `docs/UI_REDESIGN_PLAN.md`. Lingkup: tampilan saja — tanpa perubahan logika bisnis, route, policy, atau skema DB.

## 1. Komponen

Dibuat (baru): `Panel`, `CardHeader`, `TagChip`, `StatusPill`, `DataTable`, `TaskCard`, `MemberRow`, `StatCard`, `MessageCard`, `EmptyState`, `FilterPanel`, `MultiSelect`, `RangeSlider`, `Modal`, `Drawer`, `Heading`, `PasswordInput`, `AppLogo`, `PublicLogo`, `RailItem`, `HelpModal`, `Stepper`, `ProgressBar`, `FileUpload`, `CertificateQr`.

Diubah: `ui/checkbox/Checkbox.vue` (area sentuh 44×44, kotak 16px), `ui/button`, `ui/input`, `ui/select`, `ui/avatar/AvatarFallback.vue` (kontras teks), `TextLink.vue` (target sentuh 44px), `ui/dialog`, `ui/sidebar` (tidak dipakai lagi untuk shell), `ui/tooltip`, `ui/skeleton`, `AppSidebarHeader.vue`, `AppSidebar.vue`, `AppShell.vue`, `UserMenuContent.vue`, `AlertError.vue`, `FormField.vue`, `InputError.vue`, `DeleteUser/ManageTwoFactor/TwoFactorRecoveryCodes/TwoFactorSetupModal/ManagePasskeys/PasskeyRegister/PasskeyItem` (terjemahan Indonesia).

Token & kelas permukaan: `resources/css/tokens.css` (satu-satunya sumber token warna), `resources/css/app.css` (mapping `@theme inline` + `.panel`, `.panel-flush`, `.card-surface`, `.soft-inner`, `.item-surface`, `.app-rail`, `.app-rail-frame`, `.rail-item`, `.rail-divider`, `.modal-overlay`).

## 2. Halaman

- 73 berkas `resources/js/pages/**/*.vue` dimigrasi ke bahasa visual baru; tiap halaman memakai `Panel` (kaca) → `Card` (`.card-surface`) maksimal 2 tingkat.
- Layout: `AppLayout` (+ rail kaca 72/232, default collapsed, bottom nav mobile ≤5 item), `PublicLayout`, `AuthLayout`, `SettingsLayout`, `StandaloneLayout` (Error).
- `app.ts` memetakan layout: `Welcome`, `Programs/*`, `Announcements/*`, `Styleguide`, `auth/*` → `PublicLayout`; `Certificates/Index`, `auth/Login` → `AuthLayout`; `settings/*` → Settings; `Error` → `Standalone`; lainnya `AppLayout`.
- Kitchen-sink: `/styleguide`.

## 3. Pembuktian (Playwright MCP)

Skrip: `tests/e2e/design/rules.ts` (parser `DESIGN.md`), `tests/e2e/design/page-audit.js` (audit browser), `tests/e2e/design/pages.mjs` (peta halaman per peran). `npm run test:design` belum ada; `@playwright/test`/`@axe-core/playwright` tidak dipasang (fallback MCP sesuai rencana).

Hasil sweep 18 peran (semua halaman di `pages.mjs`) pada 360 & 1280 px, plus 768 px untuk 19 halaman kunci (screenshot di folder ini):

- 0 scroll horizontal dokumen di semua halaman.
- 0 error console (kecuali log bawaan browser "Failed to load resource" untuk halaman 404/403 yang memang berstatus 404/403).
- 0 warna di luar palet, 0 warna ungu, 0 `dark:`.
- 0 pelanggaran permukaan: semua `.panel`/`.app-rail-frame` putih 45% + blur 20px + radius benar; semua `.card-surface` solid tanpa blur radius 20px.
- 0 teks kontras < WCAG AA (termasuk komposit gradien).
- 0 input tanpa label/aria-label, 0 ikon-tombol tanpa label, h1 tepat satu per halaman, urutan heading benar.
- Target sentuh 44px terpenuhi; sisa satu pengecualian: tombol hapus `TagChip` 24×24 (memenuhi WCAG 2.5.8 AA, ditandai sebagai pengecualian).
- `npm run types:check` lulus; `npm run build` sukses; `php artisan test` 117 passed (1925 assertions).

Kontras: token disesuaikan sedikit tanpa mengubah palet — `primary #3767CA`, `text-muted #616D88`, `tag-green-text #13723A`, gradien rail → `primary-dark`, fill item aktif `rgb(23 35 60 / 22%)`.

## 4. Temuan (belum sepenuhnya sesuai DESIGN.md / catatan)

1. **Logo** — `/Kementerian Pendidikan Logo.png` (publik/auth) dan `/favicon.jpeg` (rail) tetap dipakai atas keputusan user; ini pengecualian eksplisit aturan "tanpa logo pemerintah resmi".
2. **`<select>` native** — masih ada di 17 halaman (mis. `AdminBgtk/*`, `Finance/Index`, `Graduation/Index`, `Participants/Index`, `Panitia/*`, `auth/Login`). Label opsinya sudah berbahasa Indonesia; komponen `ui/select` (shadcn/reka) tersedia untuk migrasi lanjut.
3. **`DataTable`** — baru dipakai di `SuperAdmin/Audit` dan `Styleguide`; tabel lain masih `<table>` dalam `.overflow-x-auto` (lebar ≥360px => scroll di dalam kartu, dokumen tetap 0 scroll). Bukan pelanggaran tetapi belum seragam.
4. **TagChip 24×24** — tombol hapus chip lebih kecil dari target 44px (WCAG AA 2.5.8 ≥24px terpenuhi).
5. **`Appearance.vue`** — ada tetapi route `/settings/appearance` 404; `Security.vue` tertahan `RequirePassword` (menampilkan halaman konfirmasi kata sandi).
6. **Ditemukan bug backend saat sweep** (tidak diperbaiki; lihat `docs/BACKEND_TODO.md`): `/sesi/{id}/presensi/review` dan `/rekap` 500 untuk sesi lama yang `ClassSession::activity_id`-nya null.
7. **Baseline PHP** — `pint --test` dan PHPStan (179 error) sudah gagal pada file PHP yang tidak disentuh redesign (Fase B); tidak diformat agar tidak mengubah file backend tanpa izin.
8. **Repo bukan git** — commit tertunda.

## 5. Berkas bukti

`docs/ui-review/redesign/*.png` — 19 halaman × 3 lebar (360/768/1280): beranda, login, styleguide, dashboard, profil, akun admin, wilayah master, pendaftar, rekap nilai, pembelajaran, sesi fasilitator, keuangan, keuangan kegiatan, pimpinan, approval, TTE, audit superadmin, 404, 403.
