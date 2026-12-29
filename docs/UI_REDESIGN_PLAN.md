# Rencana Redesign UI — SIPK BGTK Soft Blue Glass Panels

Tanggal: 2026-12-23
Acuan: `DESIGN.md` (diperbarui), `docs/AGENT_RULES.md`, gambar referensi (`public/design_dashboard.png`, hanya acuan gaya), `docs/PRD.md`
Sifat tugas: **tampilan saja** — tidak mengubah logika bisnis, route, policy, maupun skema database. Tidak ada migration.
Status: **Tahap 0 (audit & rencana) — menunggu persetujuan user sebelum Tahap 1.**

---

## 0. Ringkasan keputusan desain

- Palet baru dari front matter `DESIGN.md` (biru lembut + 7 pasangan tag pastel). **Tanpa ungu**, tanpa mode gelap, tanpa warna di luar token, tanpa logo kementerian resmi.
- Struktur dua tingkat: **Panel** (bingkai kaca: putih 45%, blur 20px, border putih 70%, radius 28px, padding 8px, halo shadow) berisi **Card** (putih solid, radius 20px, padding 20px, card shadow). Tidak boleh lebih dari dua tingkat.
- Item di dalam Card (baris daftar, kartu tugas) memakai border 1px + soft shadow saja (tanpa halo).
- Kartu lunak (pesan, ringkasan detail): gradien putih → `surface-soft`, radius 16px.
- Modal/Drawer: Panel + Card; overlay biru tua 30% + blur 4px.
- Fallback tanpa `backdrop-filter`: Panel menjadi putih 75% tanpa blur.
- Semua nilai mentah (hex, radius, bayangan, ukuran huruf, jarak) hanya di satu berkas token di `resources/css/`; komponen tidak memuat hex.

---

## 1. Inventaris saat ini

### 1.1 Token & CSS

| Hal | Kondisi sekarang | Catatan rencana |
|---|---|---|
| Token warna | `resources/css/app.css` blok `:root` (hex) + `@theme inline` Tailwind v4 | Pindah seluruh nilai mentah ke `resources/css/tokens.css`; `app.css` hanya `@import` + mapping `@theme inline` + utilitas permukaan |
| Nilai di komponen | **54 file** Vue memuat hex langsung (`#17233C` 166×, `#4A5874` 139×, `#D6E4FB` 105×, `#3B6FD4` 93×, `#E3ECFA` 65×, `#B91C1C` 42×, `#EEF4FF` 38×, `#B45309` 27×, `#15803D` 17×, `#F5F8FE` 15×, dll.) | Semua diganti token/utilitas tema; target akhir 0 hex di `resources/js` |
| Ungu | 0 kemunculan ungu/violet/indigo/fuchsia di kode | Dipertahankan; audit `page-audit.js` mengecek hue 250–310 |
| Mode gelap | `color-scheme: light`, tetapi ada ~20 file dengan kelas `dark:` (termasuk `components/ui`) | Bersihkan `dark:` di komponen yang dipakai; tidak mengaktifkan dark mode |
| Permukaan | `.glass-surface` (putih 60%, blur 16px, border 85%, radius dari komponen), `.app-rail` (gradien biru) | Ganti dengan kelas `.panel`, `.card-surface`, `.soft-inner`, `.app-rail` (glossy sesuai DESIGN.md), fallback diperbarui |
| Font | Plus Jakarta Sans via Google Fonts + `--font-sans` | Dipertahankan; tambah token tipografi (page-title 24/700, card-title 16/700, body 14/400, table-head 12/600, table-cell 13/500, tag 11/600, stat 30/700) |
| Radius | `--radius: 1.25rem` + turunan `lg/md/sm` | Tambah token radius: panel 28, card 20, inner 16, input 10, button 12, pill 999, frame rail 32, rail 26 |
| Bayangan | hardcoded `shadow` Tailwind / `.glass-surface` | Token `--shadow-card` dan `--shadow-halo` persis DESIGN.md |
| Latar | gradien `#EEF4FF → #DCEAFB` + satu gelombang bawah | Tambah dua blob blur (biru & teal ±15%) + gelombang langit pucat, sama di semua layar |

### 1.2 Komponen bersama yang ada (`resources/js/components`)

| Komponen | Baris | Dipakai di | Nasib rencana |
|---|---|---|---|
| `GlassCard.vue` | 1 | 33 halaman | Diganti `Panel` + `Card`; dihapus setelah migrasi |
| `PageHeader.vue` | 15 | 35 halaman | Dipertahankan sebagai pembungkus judul + aksi, direstyle |
| `StatusBadge.vue` | 39 | 20 halaman | Diganti `StatusPill` (nama baru sesuai DESIGN.md); alias tipis sementara lalu dihapus |
| `EmptyState.vue` | 4 | 22 halaman | Di-upgrade (ikon, teks pendek, satu aksi) |
| `StatCard.vue` | 4 | 16 halaman | Di-upgrade (label, angka `stat`, trend chip green/red, helper text) |
| `DataTable.vue` | 5 | 1 halaman | Ditulis ulang: toolbar, sort, checkbox, paginasi, mode kartu mobile |
| `Stepper.vue`, `FileUpload.vue`, `ProgressBar.vue`, `AlertError.vue`, `InputError.vue`, `TextLink.vue`, `PasswordInput.vue`, `Breadcrumbs.vue` | kecil | beberapa | Dipertahankan, direstyle ke token (tanpa hex) |
| `AppSidebar.vue`, `AppSidebarHeader.vue`, `AppShell.vue`, `AppContent.vue`, `NavUser.vue`, `NavMain.vue`, `NavFooter.vue` | — | shell | Ditulis ulang/disesuaikan di Tahap 2 |
| `AppHeader.vue` | — | layout header lama | Cek pemakaian; dihapus bila tidak terpakai |
| `AppLogo.vue`, `PublicLogo.vue` | — | publik + shell | `PublicLogo` memakai gambar logo Kementerian resmi → bertentangan dengan DESIGN.md ("no official government logos", "placeholder logo") — lihat §9 |
| `design.ts` | 4 | tipe tabel | Diganti tipe `DataTable` baru |

### 1.3 Primitif shadcn-vue yang tersedia (`resources/js/components/ui`)

`alert`, `avatar`, `badge`, `breadcrumb`, `button`, `card`, `checkbox`, `collapsible`, `dialog`, `dropdown-menu`, `input`, `input-otp`, `label`, `navigation-menu`, `select`, `separator`, `sheet`, `sidebar`, `skeleton`, `sonner`, `spinner`, `tooltip`.
**Belum ada**: `textarea`, `slider` (untuk RangeSlider), `radio-group` (jika perlu), `command` (pencarian Ctrl+K; bisa tetap modal input sederhana). Rencana menambah `ui/slider` dan `ui/textarea` mengikuti gaya shadcn-vue (berbasis reka-ui yang sudah terpasang, tanpa paket baru).

### 1.4 Shell & layout saat ini

- `app.ts`: `PublicLayout` untuk halaman publik + `Styleguide`; `AuthLayout` untuk `auth/*`; `SettingsLayout` di dalam `AppLayout` untuk `settings/*`; selain itu `AppLayout`.
- `AppLayout` → `AppSidebarLayout`: `AppShell` (`SidebarProvider`) + `AppSidebar` (rail biru floating, collapsible 72/232px) + `AppContent` + `AppSidebarHeader` (top bar `glass-surface`) + bottom nav mobile + Sheet "Lainnya" + `Toaster`.
- `AppSidebar`: grup menu dari `useRoleNav`/`config/role-menu.ts`, logo, bantuan, `NavUser` di footer. Belum ada urutan menu persis DESIGN.md, item "Segera" sebagian, tooltip sudah ada.
- Top bar sekarang: tombol toggle sidebar, judul + breadcrumb, tombol cari (buka modal), chip tanggal, tombol peran (hanya jika >1 peran), notifikasi, avatar. Belum ada bilah putih di dalam Panel, pencarian tengah `surface-soft`, tepi kiri yang sama dengan konten.
- `PublicLayout`: header sticky lama + 5 menu + Masuk/Daftar + footer; belum berbentuk Panel + pil menu.
- `AuthSimpleLayout`/`AuthCardLayout`/`AuthSplitLayout`: perlu disatukan menjadi satu Panel + Card terpusat (tanpa menu) untuk login dan verifikasi sertifikat publik; halaman reset/daftar memakai pola publik.

### 1.5 Halaman (73 file Vue)

| Kelompok | Kelompok halaman | File |
|---|---|---|
| Publik | Beranda, Program, Pengumuman, Cek Sertifikat, Cek GTK, Error | `Welcome.vue`, `Programs/Index.vue`, `Programs/Show.vue`, `Announcements/Index.vue`, `Announcements/Show.vue`, `Certificates/Index.vue`, `CekGtk.vue`, `Error.vue`, `Styleguide.vue` |
| Autentikasi | Login, daftar, lupa/reset sandi, verifikasi email, konfirmasi, 2FA, OTP | `auth/*` (8 file) |
| Peserta | Beranda, pendaftaran, kegiatan saya, tugas, tes, survei, RTL, presensi, nilai, klaim | `Dashboard.vue`, `Applications/Mine|Wizard|Tasks|TaskDetail|MyScores|Claims.vue`, `Assessments/Instructions|Take|Survey.vue`, `Rtl/Index|Show.vue`, `Attendance/Scan|History.vue`, `Graduation/Result.vue` |
| Panitia | Beranda, pembelajaran, bank soal, tugas, rekap nilai, hasil survei, kepatuhan RTL, peserta, presensi, kelulusan, surat, keuangan | `Panitia/Dashboard|Learning|BankSoal|Tasks|ScoreRecap|SurveyResults|RtlCompliance.vue`, `Participants/Index.vue`, `Attendance/*` (6), `Graduation/Index.vue`, `OfficialDocuments/Index|Signer.vue`, `Finance/Index.vue`, `Assessments/Preview.vue` |
| Fasilitator | Beranda/jadwal, materi, penilaian, peserta, RTL, ringkasan | `Facilitator/Index|Materials|GradingQueue|Participants|Rtl|Summary.vue` |
| Admin BGTK | Beranda, akun, kegiatan, persetujuan, pengumuman, delegasi, data master | `AdminBgtk/Dashboard|Accounts|Activities|ActivityForm|ActivityApproval|ActivityReview|Announcements|Delegations|Master.vue` |
| Super Admin | Beranda, akun admin, keamanan/integrasi, audit | `SuperAdmin/Dashboard|Admins|Audit|Integrations.vue` |
| Pimpinan/Plh | Beranda/persetujuan | `Pimpinan/Dashboard.vue`, `AdminBgtk/ActivityApproval|ActivityReview.vue` + `OfficialDocuments/Signer.vue` |
| Keuangan | Beranda/anggaran/klaim/SPJ | `Keuangan/Dashboard.vue`, `Finance/Index.vue`, `Applications/Claims.vue`, `OfficialDocuments/Index.vue` |
| Pengaturan | Profil, keamanan, tampilan | `settings/Profile|Security|Appearance.vue` |

Pola yang dipakai sekarang: `GlassCard` untuk hampir semua blok, `PageHeader`, `StatusBadge`, `StatCard` lama, tabel HTML manual, form dengan input mentah + hex. Tidak ada impor `@/components/ui/card` di halaman.

### 1.6 Perkakas pembuktian

- `tests/e2e/design/` ada (parser `rules.ts`, `page-audit.js`, `pages.mjs`, fixture, axe-core 4.10.2, runner MCP) — **audit read-only**, bukan `npm run test:design`.
- `package.json` belum punya skrip `test:design`, belum ada `@playwright/test`/`@axe-core/playwright`.
- **`rules.ts` masih membaca teks `DESIGN.md` lama** (`Cards: white at N%`, `Tables, forms, modals... white at N%`, `Status badges: Green = ...`, `Internal staff`, `Participant`). Dengan `DESIGN.md` baru beberapa nilai menghasilkan `NaN` (opacity/blur/border, menu peran, label status). Ini **wajib** diperbarui di Tahap 4 agar membaca nilai baru (`Panel`: putih 45%, blur 20px, border putih 70%, radius 28px; `Card`: radius 20px, padding 20px; rail 72px, expanded 232px, bingkai rail padding 6px radius 32px, margin 12px; top bar dalam 56px; tag & menu peran baru). Ambang kontras, aturan axe, sentuhan 44px, dan larangan tetap **tidak dilonggarkan**.

---

## 2. Token & tema (Tahap 1)

### 2.1 Berkas

- **Baru**: `resources/css/tokens.css` — satu-satunya tempat nilai mentah:
  - Warna: `primary`, `primary-dark`, `primary-light`, `chart-active`, `chart-inactive`, `background-start`, `background-end`, `text`, `text-secondary`, `text-muted`, `surface`, `surface-soft`, `border`, `input-border`, `success`, `warning`, `danger`, 7 pasang `tag-*` (bg/text).
  - Tipografi: `page-title`, `card-title`, `body`, `table-head`, `table-cell`, `tag`, `stat` (ukuran + berat), `fontFamily`.
  - Radius: `panel 28`, `card 20`, `inner 16`, `input 10`, `button 12`, `pill 999`; tambahan layout: `rail-frame 32`, `rail 26`.
  - Bayangan: `card`, `halo`.
  - Jarak: `unit 8`, `card-padding 20`, `gap 16`, `halo-padding 8`; tambahan: rail frame padding 6, rail margin 12, top bar 56, konten mulai tepi kanan bingkai rail + 12.
  - Overlay modal: biru tua 30% + blur 4px.
- **Diubah**: `resources/css/app.css`
  - `@import './tokens.css';` lalu `@theme inline` memetakan token ke variabel Tailwind (`--color-*`, `--radius-*`, `--shadow-*`, `--text-*`, `--spacing-*`).
  - Kelas permukaan: `.panel` (putih 45%, blur 20px, border putih 70%, radius 28px, padding 8px, `--shadow-halo`), `.panel-flat` (tanpa halo untuk top bar? tetap Panel), `.card-surface` (putih solid, radius 20px, padding 20px, `--shadow-card`), `.soft-inner` (gradien putih→surface-soft, radius 16px), `.app-rail` (gradien `primary-light`→`primary-dark` 92%, highlight diagonal atas, tepi atas terang 1px, shade bawah, shadow kebiruan), `.modal-overlay` (biru tua 30%, blur 4px).
  - Fallback `@supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px)))` → `.panel` putih 75% tanpa blur.
  - Latar body: gradien vertikal + dua blob blur biru/teal ±15% + satu gelombang biru langit pucat di bawah (posisi fixed, pointer-events none).
  - Hapus token lama yang tidak terpakai (`--rail-from/to` diganti token baru) dan pastikan tidak ada `.dark`.
- **Komponen**: tidak boleh ada hex/rgb mentah; hanya utilitas token (`bg-primary`, `text-muted-foreground`, `rounded-card`, `shadow-halo`, `bg-white/45`, dll.) atau `var(--...)`.
- `vite.config.ts`: tidak perlu ubah; `components.json` tetap. Font Plus Jakarta Sans tetap.

Catatan kontras: pasangan tag dari DESIGN.md dipakai apa adanya untuk pill/tag (teks di atas tint). Semua teks lain memakai `text`, `text-secondary`, `text-muted` di atas putih/permukaan kaca sesuai aturan audit (target WCAG AA 4.5:1 / 3:1 untuk besar). Bila audit menemukan pasangan gagal, yang disesuaikan hanya latar/ukuran yang masih dalam token (bukan mengubah ambang).

---

## 3. Komponen (Tahap 1)

Semua komponen dasar memakai shadcn-vue/reka-ui yang sudah ada; komponen baru adalah komposisi/pembungkus, bukan membuat ulang primitif.

### 3.1 Komponen baru (`resources/js/components` atau `components/ui`)

| Komponen | Berkas usulan | Dasar | Isi / varian |
|---|---|---|---|
| **Panel** | `components/Panel.vue` | div + `.panel` | Bingkai kaca; prop `as`, `padding`; fallback otomatis; boleh berisi Card atau konten |
| **CardHeader** | sesuaikan `components/ui/card/CardHeader.vue` + `components/CardHeader.vue`? | `ui/card` | `title`, `subtitle`, slot `actions` dengan tombol bulat titik tiga (`more`) |
| **TagChip** | `components/TagChip.vue` | span | tone `blue|teal|amber|rose|green|slate|red`, `removable` (tag-slate + x), ukuran 11/600 |
| **StatusPill** | `components/StatusPill.vue` | TagChip | Pemetaan status → tone: sukses (`Valid`, `Lulus`, `Cair`, `Terhubung`) hijau; peringatan (`Menunggu`, `Perlu Revisi`, `Diproses`, `Manual`) amber; bahaya (`Ditolak`, `Gagal`, `Dicabut`) merah; info biru; netral slate. Tidak mengandalkan warna saja (selalu teks) |
| **Button** | sesuaikan `components/ui/button` | shadcn Button | Varian `primary`, `secondary`, `icon` (36px bulat putih berborder), `destructive` (teks danger + tint merah), `full-width-plus` (primer lebar penuh + ikon plus di akhir kartu daftar); tinggi 40px / 44px mobile; radius 12px; fokus ring 2px primary 35% |
| **Input / Select / Checkbox** | sesuaikan `ui/input`, `ui/select`, `ui/checkbox` + `components/FormField` opsional | shadcn | Tinggi 40/44, border `input-border`, radius 10, label di atas, ikon cari di kiri, chevron select, ring fokus tipis, galat border danger + pesan |
| **MultiSelect** | `components/MultiSelect.vue` | field + TagChip | Nilai terpilih sebagai chip `tag-slate` removable di dalam field; dropdown dari `ui/select`/popover |
| **RangeSlider** | `components/RangeSlider.vue` + `components/ui/slider` (baru) | reka-ui Slider | Track tipis `chart-inactive`, rentang `primary`, dua pegangan bulat putih berborder primary, nilai di kedua ujung |
| **FilterPanel** | `components/FilterPanel.vue` | Panel + Card | Seksi berlabel kecil → kontrol; footer Reset (secondary) + Terapkan (primary); collapsible di mobile |
| **DataTable** | tulis ulang `components/DataTable.vue` | tabel + `Card` | Toolbar (cari, select filter, aksi primer), header `table-head` + sort, baris 52px garis bawah 1px, hover `surface-soft`, kolom checkbox opsional, angka rata kanan tabular, StatusPill kolom akhir, paginasi; di mobile tiap baris menjadi kartu daftar; tetap kompatibel dengan pemakaian yang ada (Columns/Rows) lalu diperluas |
| **TaskCard** | `components/TaskCard.vue` | Card/soft item | Baris tag atas, judul tebal, deskripsi 2 baris `text-secondary`, footer avatar + penghitung ikon kecil + label sisa waktu |
| **MemberRow** | `components/MemberRow.vue` | div | Avatar 32px bulat, nama + email, dropdown ringkas di kanan (peran/izin) |
| **Avatar** | sesuaikan `ui/avatar` | shadcn | Bulat; fallback initials |
| **StatCard** | upgrade `components/StatCard.vue` | Panel/Card | Label kecil, angka `stat` 30/700, trend chip (hijau naik/merah turun dari tag), helper `text-muted`; kompatibel dengan prop lama (`label`, `value`, `detail`) |
| **MessageCard** | `components/MessageCard.vue` | `.soft-inner` | Kartu pesan/ringkasan detail gradien putih→surface-soft radius 16 |
| **Skeleton** | sesuaikan `ui/skeleton` | shadcn | Shimmer lembut `surface-soft` |
| **EmptyState** | upgrade `components/EmptyState.vue` | div | Ikon, teks pendek, satu aksi; prop lama tetap |
| **Modal** | `components/Modal.vue` | `ui/dialog` | Overlay biru 30% + blur 4px; isi Panel + Card; fokus/Esc/restore |
| **Drawer** | `components/Drawer.vue` | `ui/sheet` | Sama seperti Modal dari samping/bawah, berbingkai Panel |
| **Tooltip** | pakai `ui/tooltip` | shadcn | Wajib untuk semua item rail ikon |

### 3.2 Komponen yang diubah

- `GlassCard.vue`: dipertahankan sementara sebagai pembungkus `Panel`+`Card` agar halaman lama tidak rusak; **dihapus** di akhir Tahap 3 setelah 0 pemakaian.
- `StatusBadge.vue`: dialihkan ke `StatusPill` (API sama `status`), lalu dihapus setelah migrasi.
- `PageHeader.vue`: judul kiri + aksi kanan; tipografi page-title 24/700.
- `AppLogo.vue`, `PublicLogo.vue`: memakai placeholder logo (lihat §9).
- `AlertError.vue`, `InputError.vue`, `Stepper.vue`, `FileUpload.vue`, `ProgressBar.vue`, `TextLink.vue`, `PasswordInput.vue`, `Breadcrumbs.vue`: tokenisasi + radius/ukuran baru.
- `components/ui/*` yang dipakai (button, card, input, select, checkbox, dialog, sheet, tooltip, skeleton, avatar, badge, dropdown-menu): sesuaikan kelas token, radius, tinggi, hapus `dark:`.
- `composables/useRoleNav.ts`: urutan menu mengikuti DESIGN.md; item tanpa route nyata tetap "Segera" (dimmed).

### 3.3 Halaman `/styleguide`

Ditulis ulang: latar baru, Panel/Card, dan **semua komponen dengan semua state**: default, hover, fokus (ring), nonaktif, galat, memuat (skeleton/spinner), kosong; TagChip semua warna + removable; StatusPill semua status peserta & program; Button semua varian; Input/Select/MultiSelect/RangeSlider/Checkbox (normal, fokus, galat, nonaktif); FilterPanel (terbuka & mobile); DataTable (toolbar, sort, checkbox, paginasi, mode kartu mobile); TaskCard; MemberRow; StatCard + trend; MessageCard; Modal; Drawer; Tooltip; Skeleton; EmptyState. Teks Indonesia.

---

## 4. Shell (Tahap 2)

- **Sidebar**: bingkai `Panel` (padding 6px, radius 32px, float kiri margin 12px) berisi rail 72px radius 26px glossy (gradien `primary-light` atas → `primary-dark` bawah 92%, highlight diagonal putih, tepi atas terang 1px, shade bawah, shadow kebiruan). Logo bulat putih di atas; urutan: Beranda, Notifikasi (badge belum baca), item peran, lalu pinned bawah Pengaturan (Profil, Keamanan, Keluar) dan Bantuan. Item aktif: kotak membulat glossy putih 22% + tepi atas lebih terang + ring tipis putih + glow halus; hover putih 12%; ikon putih 80%; kontras ikon ≥3:1. Tooltip setiap item. Toggle memperluas rail ke 232px berlabel (diingat, mis. cookie/localStorage), item belum ada dimmed + "Segera".
- **Top bar**: Panel dengan bilah putih solid radius 20px tinggi 56px. Kiri: toggle sidebar, judul halaman + breadcrumb. Tengah: pencarian lebar `surface-soft` tanpa border (Ctrl+K). Kanan: chip tanggal putih berborder + kalender, chip pengalih peran untuk multi-peran, tombol notifikasi, avatar. Panel top bar berbagi tepi kiri yang sama dengan konten.
- **Grid konten**: grid 12 kolom gap 16px; tiap blok Panel berisi Card; tanpa bingkai luar besar. Konten mulai di tepi kanan bingkai sidebar + 12px, minimal kanan sama dengan tepi bingkai sidebar + 12px (sesuai DESIGN.md: "Content starts at the sidebar frame's right edge plus 12px, and the top bar shares the same left edge"; tepi kanan viewport diberi margin 12px).
- **Tablet 768–1279px**: sidebar yang sama (rail tetap).
- **Mobile <768px**: tanpa sidebar; top bar slim; navigasi bawah pil biru glossy mengambang di dalam Panel (maks 5 item: 4 menu pertama + "Lainnya" membuka Drawer menu lengkap). Panel padding 6px, Card padding 16px; target sentuh ≥44px; aksi primer sticky di form.
- **Publik/autentikasi**: top bar Panel berisi logo placeholder, menu pil, Masuk/Daftar; halaman login & verifikasi sertifikat publik tanpa menu = satu Panel + Card terpusat; halaman auth lain memakai kerangka publik sederhana; `Error.vue` mandiri dengan tema sama.
- Menyimpan state rail (lebar) dan preferensi tanpa mengubah logika bisnis. `docs/AGENT_RULES.md` mencatat `docs/SCREENS.md` tetapi berkas itu tidak ada — tidak dibuat dalam tugas tampilan.

---

## 5. Migrasi halaman (Tahap 3, per kelompok peran)

Pola seragam:
- Dashboard → `StatCard` (grid) + `Card`/Panel; grafik memakai bar rounded `chart-active`/`chart-inactive`.
- Daftar → `DataTable` di dalam satu `Card` di dalam `Panel`; filter → `FilterPanel`; pencarian di toolbar.
- Daftar kegiatan/tugas → `TaskCard`.
- Pengelolaan akun & hak akses → `MemberRow`.
- Form → Panel + Card per seksi; Input/Select/MultiSelect/RangeSlider/Checkbox berlabel; tombol primer satu per layar; aksi utama selebar kartu pada kartu daftar.
- Detail/ringkasan → `MessageCard`; state muat → `Skeleton`; kosong → `EmptyState`; galat → AlertError/InputError token.

Urutan kelompok:

1. **Publik & autentikasi**: `Welcome`, `Programs/Index|Show`, `Announcements/Index|Show`, `Certificates/Index`, `CekGtk`, `Error`, `auth/Login|Register|ForgotPassword|ResetPassword|VerifyEmail|ConfirmPassword|TwoFactorChallenge|Otp`; `PublicLayout`, `AuthLayout`, layout auth.
2. **Peserta**: `Dashboard`, `Applications/Mine|Wizard|Tasks|TaskDetail|MyScores|Claims`, `Assessments/Instructions|Take|Survey`, `Rtl/Index|Show`, `Attendance/Scan|History`, `Graduation/Result`, `settings/Profile|Security|Appearance`.
3. **Panitia & Fasilitator**: `Panitia/Dashboard|Learning|BankSoal|Tasks|ScoreRecap|SurveyResults|RtlCompliance`, `Facilitator/Index|Materials|GradingQueue|Participants|Rtl|Summary`, `Participants/Index`, `Assessments/Preview`, `Attendance/Review|Recap|Summary|Screen`, `Graduation/Index`, `OfficialDocuments/Index|Signer`, `Finance/Index`.
4. **Admin BGTK & Super Admin**: `AdminBgtk/Dashboard|Accounts|Activities|ActivityForm|ActivityApproval|ActivityReview|Announcements|Delegations|Master`, `SuperAdmin/Dashboard|Admins|Audit|Integrations`.
5. **Pimpinan/Plh**: `Pimpinan/Dashboard` + tampilan persetujuan/tanda tangan yang dipakai bersama (`AdminBgtk/ActivityApproval|ActivityReview`, `OfficialDocuments/Signer`).
6. **Keuangan**: `Keuangan/Dashboard`, `Finance/Index`, `Applications/Claims`, `OfficialDocuments/Index` (bagian keuangan), `Graduation`/`Rtl` yang relevan.
7. **Styleguide** (selesai di Tahap 1), lalu **hapus komponen lama** yang 0 pemakaian (`GlassCard`, `StatusBadge`, `AppHeader`, `design.ts` lama, komponen auth split tak terpakai, `PlaceholderPattern` bila tak terpakai) — tidak menghapus file yang masih dipakai.

Setiap kelompok diuji ulang (Pest, build, screenshot) sebelum lanjut. Tidak ada perubahan controller/policy/route; hanya props Inertia yang sudah ada dipakai. Bila sebuah halaman butuh data tambahan untuk tampilan (mis. penghitung), dihindari atau diminta persetujuan dulu.

---

## 6. Pembuktian (Tahap 4)

- **Belum ada** `npm run test:design`; belum memasang `@playwright/test`/`@axe-core/playwright`. Sesuai instruksi, **tidak** memasang paket tanpa izin; gunakan **fallback**: Playwright MCP (sudah tersedia) untuk screenshot + ukur:
  - halaman utama dari 3 peran (publik/peserta, panitia/fasilitator, admin/keuangan) di 360/768/1280 px;
  - simpan ke `docs/ui-review/` (folder baru `redesign/`, tidak menimpa baseline lama);
  - laporkan ukuran & warna terukur: warna tombol utama, radius Panel dan Card, tepi kiri top bar & konten (harus sama), lebar rail (72/232), tinggi top bar (56), skor kontras;
  - wajib 0 scroll horizontal, 0 error console, kontras ≥ WCAG AA, dan jalankan ulang `page-audit.js` (dengan `rules.ts` baru) pada halaman yang sudah dimigrasi.
- **Perbarui `tests/e2e/design/rules.ts`** (pembaca aturan saja) agar membaca nilai baru:
  - permukaan: `Panel` putih 45%, blur 20px, border putih 70%, radius 28px, padding 8px, halo; `Card` putih solid, radius 20px, padding 20px, card shadow; fallback putih 75%;
  - layout: rail 72px, expanded 232px, bingkai padding 6px radius 32px margin 12px, top bar 56px, celah 12px, mobile bottom nav ≤5 item, target sentuh 44px;
  - tag/warna, tipografi, menu peran baru (`Publik`, `Peserta`, `Panitia`, `Fasilitator`, `Keuangan`, `Pimpinan/Plh`, `Admin BGTK`, `Super Admin`), status badges (daftar peserta & program), `do not`.
  - Sesuaikan `page-audit.js` hanya untuk pembaca baru (selector `.panel`, `.card-surface`, kelas rail, top bar Panel), **tanpa** menurunkan ambang kontras, mematikan axe, atau melonggarkan aturan lain.
- Bila user mengizinkan pemasangan `@playwright/test` + `@axe-core/playwright`, skrip `npm run test:design` ditambahkan di Tahap 4 (perlu persetujuan terpisah karena menambah dependency and `package.json`).
- Verifikasi wajib tiap akhir tahap: `php artisan test` (Pest), `./vendor/bin/pint --test` pada file tersentuh (tidak mengubah file PHP bila tidak perlu), Larastan pada file terdampak, `npm run types:check`, `npm run build`, cek grep: 0 hex di `resources/js`, 0 ungu, 0 `dark:`, 0 mock bisnis (tidak relevan, dipertahankan).
- Catatan: tugas ini tidak menyentuh PHP sama sekali (kecuali tidak ada perubahan), jadi Pint/Larastan diharapkan tetap lulus; tetap dijalankan sebagai bukti.

---

## 7. Berkas yang direncanakan

**Baru**
- `resources/css/tokens.css`
- `resources/js/components/Panel.vue`, `CardHeader.vue` (bila perlu pembungkus), `TagChip.vue`, `StatusPill.vue`, `MultiSelect.vue`, `RangeSlider.vue`, `FilterPanel.vue`, `TaskCard.vue`, `MemberRow.vue`, `MessageCard.vue`, `Modal.vue`, `Drawer.vue`
- `resources/js/components/ui/slider/*`, `resources/js/components/ui/textarea/*` (gaya shadcn-vue)
- `docs/UI_REDESIGN_PLAN.md` (dokumen ini)

**Diubah**
- `resources/css/app.css`, `resources/js/app.ts` (layout pemetaan bila perlu, progress color token)
- `resources/js/components/ui/{button,card,input,select,checkbox,avatar,skeleton,dialog,sheet,tooltip,badge}`
- `resources/js/components/{PageHeader,StatCard,EmptyState,DataTable,GlassCard(sementara),StatusBadge(sementara),AppLogo,PublicLogo,Breadcrumbs,Stepper,FileUpload,ProgressBar,AlertError,InputError,TextLink,PasswordInput}.vue`
- shell: `layouts/app/AppSidebarLayout.vue`, `components/{AppSidebar,AppSidebarHeader,AppShell,AppContent,NavUser,NavFooter,NavMain}.vue`, `layouts/PublicLayout.vue`, `layouts/AuthLayout.vue` + varian auth, `layouts/settings/Layout.vue`
- `resources/js/config/role-menu.ts`, `composables/useRoleNav.ts` (urutan/label menu)
- `resources/js/pages/Styleguide.vue`, seluruh halaman pada §5 (bertahap)
- `tests/e2e/design/rules.ts`, `tests/e2e/design/page-audit.js` (pembaca aturan saja)

**Dihapus (setelah 0 pemakaian, akhir Tahap 3)**
- `resources/js/components/GlassCard.vue`, `resources/js/components/StatusBadge.vue`, `resources/js/components/AppHeader.vue` (bila tak terpakai), `resources/js/components/design.ts` lama, varian `layouts/auth/AuthSplitLayout.vue` / `AuthCardLayout.vue` yang tidak lagi dipakai, komponen lama lain yang terbukti yatim.

**Tidak disentuh**: controller, service, policy, route, model, migration, schema DB, seeder, test PHP (kecuali tidak ada perubahan logika).

---

## 8. Tahapan & titik berhenti

| Tahap | Isi | Berhenti untuk tinjau |
|---|---|---|
| 0 | Audit + rencana ini | **Sekarang** |
| 1 | Token (`tokens.css`, `app.css`), komponen dasar + varian + state, fallback, `/styleguide` lengkap | Setelah selesai, tunjukkan styleguide + hasil ukur token/komponen |
| 2 | Shell: rail glossy dalam Panel, top bar Panel + bilah putih, grid/tepi, mobile bottom nav, publik/auth | Setelah selesai, tunjukkan screenshot 360/768/1280 |
| 3 | Migrasi halaman per kelompok peran + hapus komponen lama | Setelah tiap kelompok/akhir tahap |
| 4 | Pembuktian: `rules.ts`/`page-audit.js`, screenshot & pengukuran, audit axe/kontras, test/typecheck/build, laporan | Akhir |

---

## 9. Temuan/konflik yang perlu keputusan user sebelum Tahap 1

1. **Logo resmi Kementerian**: `PublicLogo.vue` memuat `/Kementerian Pendidikan Logo.png`, padahal DESIGN.md melarang logo pemerintah resmi dan meminta "placeholder logo". Usulan: ganti dengan placeholder logo SIPK (lingkaran putih berisi mark/initial) di top bar publik, sidebar, dan auth; gambar kementerian tidak dipakai lagi. Jika logo resmi harus tetap ada (mis. kewajiban institusi), mohon konfirmasi.
2. **Menu `Cek GTK`**: menu publik di DESIGN.md tidak mencantumkan `Cek GTK`, tetapi halaman dan route `/cek-gtk` ada (fitur D7). Usulan: pertahankan tautan `Cek GTK` di menu publik (atau pindahkan ke footer) — tidak menghapus route.
3. **Menu peran vs route nyata**: beberapa item wajib DESIGN.md belum punya halaman (mis. Keuangan "Anggaran/Klaim/Nominatif/SPJ" terpisah, Pimpinan "Sertifikat", Super Admin "Keamanan"). Usulan sama seperti keputusan D6 sebelumnya: tampilkan item yang belum ada sebagai nonaktif berlabel "Segera", yang ada diarahkan ke route nyata. Menu sidebar akan mengikuti daftar DESIGN.md per peran.
4. **`npm run test:design`**: belum ada. Usulan default: tidak memasang paket baru; gunakan fallback Playwright MCP + `page-audit.js` yang sudah ada. Bila ingin skrip permanen, saya perlu izin memasang `@playwright/test` + `@axe-core/playwright` dan menambah skrip di `package.json`.
5. **Pengaturan (`Profil`, `Keamanan`, `Keluar`, `Bantuan`)**: DESIGN.md menaruhnya pinned di bawah rail; halaman `/help` belum ada (route bantuan belum dicek). Usulan: `Bantuan` membuka drawer/modal bantuan (seperti sekarang) atau item "Segera" bila tidak diinginkan.
6. **`docs/SCREENS.md`** disebut di `AGENT_RULES.md` tetapi tidak ada di repo; tidak dibuat dalam tugas ini.

---

## 10. Laporan akhir yang akan diberikan

Daftar komponen dibuat/diubah, halaman yang sudah/belum dimigrasi, temuan yang tidak sesuai DESIGN.md, hasil ukur (warna tombol utama, radius Panel/Card, tepi kiri top bar & konten, lebar rail), screenshot 360/768/1280, hasil test/typecheck/build, dan catatan untuk `docs/BACKEND_TODO.md` bila ada hal backend yang tertunda.
