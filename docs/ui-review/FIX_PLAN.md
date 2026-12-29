# FIX_PLAN — Perbaikan Temuan Audit Desain

Tanggal: 2026-12-22
Acuan: `docs/AGENT_RULES.md`, `docs/ui-review/REPORT.md`, `docs/ui-review/report.json`, `DESIGN.md`, `PRD.md`
Status: **menunggu persetujuan user — belum ada kode aplikasi yang diubah.**

## 0. Batasan dan hal yang perlu keputusan user

Tugas meminta perbaikan **tampilan saja** (tanpa ubah logika bisnis, route, policy, skema DB). Beberapa temuan tidak bisa diselesaikan murni di tampilan. Sesuai `docs/AGENT_RULES.md`, saya berhenti dan minta keputusan sebelum mengerjakan:

| Kode | Hal | Kenapa di luar "tampilan saja" | Usulan default |
|---|---|---|---|
| **D1** | Aktivasi `npm run test:design` | Skrip belum ada; butuh `npm i -D @playwright/test @axe-core/playwright`, `playwright.config.ts`, spec test, dan menambah `package.json` (audit sebelumnya dilarang memasang paket). | Pasang `@playwright/test` + `@axe-core/playwright` sebagai devDependency, tambah skrip `test:design`, pakai Chromium sistem `/usr/bin/chromium` atau unduh browser Playwright bila perlu. |
| **D2** | Perbaikan akar DS-01 (HTTP 500) | Perlu sentuh backend: `AuthorizesRequests` pada base Controller, relasi `TaskDefinition::submissions`, null-guard `CommitteeAccess`. Tidak mengubah route/policy/skema, tetapi mengaktifkan policy yang sudah ada. | Izinkan perbaikan bug backend minimal ini (tanpa ubah policy/skema/route) + test HTTP. |
| **D3** | DS-16 cache setelah logout | Butuh header `Cache-Control: no-store` untuk respons terautentikasi (middleware), atau cukup mitigasi frontend (`router.replace`, `pageshow`/bfcache reload). | Utamakan header `no-store` (middleware kecil) + mitigasi frontend. Bila tidak diizinkan, kerjakan mitigasi frontend dan catat di `BACKEND_TODO.md`. |
| **D4** | DS-05 `APP_NAME` | Mengubah `APP_NAME=Laravel` → `SIPK BGTK` di `.env`, `.env.example`, fallback `config/app.php` (bukan murni token tampilan). | Ubah ketiganya; fallback kode `SIPK BGTK`. |
| **D5** | DS-18 konflik `DESIGN.md`: "No sidebar" vs rail 232/72px | `DESIGN.md` tidak boleh saya ubah sendiri; implementasi memakai rail sidebar + bottom nav. | **Opsi A (rekomendasi):** pertahankan rail, perbaiki celah lebar wrapper 84→72px, dan user memperbarui `DESIGN.md` (atau biarkan sebagai catatan). **Opsi B:** hapus rail dan buat top bar sesuai `DESIGN.md` (perubahan shell besar, risiko regresi tinggi). |
| **D6** | DS-04 menu peran | Beberapa item wajib `DESIGN.md` tidak punya halaman/route nyata (mis. daftar Sertifikat milik peserta; Pembelajaran/Peserta untuk sebagian peran internal). Menambah route di luar batas tugas. | Item tanpa halaman nyata ditampilkan nonaktif berlabel "Segera" (bukan tautan mati), item lain diarahkan ke route nyata sesuai hak akses. Alternatif: izinkan tambah route/halaman. |
| **D7** | Repo bukan git repo | Tidak bisa commit terpisah per kelompok seperti diminta. | Catat perubahan per kelompok di `docs/ui-review/FIX_LOG.md` (atau bagian laporan akhir) beserta file & temuan; tidak melakukan `git init` tanpa izin. |

## 1. Aktivasi `npm run test:design` (bukti eksekusi)

Kondisi sekarang: `package.json` belum punya skrip `test:design`; belum ada `node_modules/@playwright/test`; harness lama hanya berupa kode runner MCP di `tests/e2e/design/.runners/`.

Rencana (setelah D1 disetujui):

1. `npm i -D @playwright/test @axe-core/playwright` (versi terbaru tersedia: 1.66.1 / 4.14.1).
2. Tambah `playwright.config.ts` di `tests/e2e/design/`:
   - `baseURL: http://localhost:8000`, 1 worker (hindari rebutan sesi/DB), retries 0;
   - memakai aplikasi lokal yang berjalan (`php artisan serve` + Vite dev) atau `webServer` dengan `reuseExistingServer: true`;
   - `use.launchOptions.executablePath` ke `/usr/bin/chromium` bila kompatibel (fallback `npx playwright install chromium`).
3. Buat `tests/e2e/design/design.spec.ts` yang memakai ulang `pages.mjs`, `page-audit.js`, `rules.ts`, dan `vendor/axe.min.js` (axe-core 4.10.2) — **tanpa menurunkan ambang/aturan**:
   - iterasi peran × halaman × viewport (360/768/1280/1440) dan login sebagai tiap peran (akun demo lokal);
   - pemeriksaan gagal untuk: status HTTP/console/pageerror, axe WCAG 2 A/AA + kontras + label, dan seluruh cek `page-audit.js` (primary >1, off-palette, radius/tinggi input, permukaan form, touch <44, tabel mobile, overflow, skip link, heading, teks Inggris, enum mentah, hydration mismatch);
   - uji khusus DS-02 (403/404/419/429/500/503), DS-15 (fokus dialog, Esc, restore fokus — keyboard nyata via Playwright), DS-16 (logout lalu Back), DS-17 (judul topbar), DS-18 (lebar rail) ;
   - simpan screenshot hasil ke `docs/ui-review/screens-after/` (tidak langsung menimpa `baseline/`), hasil JSON ke `docs/ui-review/raw-after/`;
   - bandingkan visual terhadap `baseline/manifest.json` hanya sebagai laporan; baseline diperbarui terpisah dengan alasan tertulis.
4. Tambah skrip `"test:design": "playwright test --config tests/e2e/design/playwright.config.ts"`.
5. Siapkan data uji: jalankan `php tests/e2e/design/seed-audit-data.php` + tambah fixture assessment survei (DS-19) dan pastikan `pages.mjs` memakai path benar.

## 2. Daftar akar masalah (urut jumlah halaman terdampak & keparahan)

Data dari `report.json`/`raw/*.json`: 106 role-page, 66 halaman unik, 424 record page×viewport, axe 79 halaman (36 pelanggaran), rubrik 64 skor 2 / 252 skor 1 / 36 skor 0.

### Kelompok A — Kritis

#### A1. DS-01 — 7 halaman 500 (7 role-page, 28 record)
- **Akar masalah:**
  1. `app/Http/Controllers/Controller.php` tidak memakai trait `AuthorizesRequests`, padahal 4 controller memanggil `$this->authorize(...)` → `BadMethodCallException`. Ini menjelaskan `/tes/1`, `/survei/1`, `/panitia/assessment/1/preview`, `/sesi/1/presensi/review`, `/sesi/1/presensi/rekap`, `/sesi/1/qr`.
  2. `TaskDefinition` tidak punya relasi `submissions()` padahal `TaskDefinitionController` memanggil `withCount('submissions')` dan `$task->submissions()->exists()`; tabel `task_submissions` terhubung lewat `evaluations_and_tasks` (`task_definition_id`).
  3. `CommitteeAccess::isCommitteeMember(User $user, int $activityId)` menerima `null` pada data/route tertentu → TypeError; perlu guard `?int`.
  4. Halaman 500 lokal menampilkan debug Laravel (`APP_DEBUG=true`), bukan `Error.vue`.
- **Perbaikan:** tambah trait `AuthorizesRequests`; definisikan relasi `TaskDefinition::submissions()` yang sesuai skema (via `EvaluationTask`/`task_definition_id`, tanpa ubah skema); guard null pada `CommitteeAccess`; tangani `Throwable` 500 di `bootstrap/app.php` agar non-debug memakai halaman `Error.vue` tanpa detail internal. Tambah test HTTP per halaman.
- **File:** `app/Http/Controllers/Controller.php`, `app/Models/TaskDefinition.php`, `app/Support/CommitteeAccess.php`, `bootstrap/app.php` (bila disetujui), test baru di `tests/Feature/`.
- **Estimasi:** menutup DS-01 (7/7 role-page) setelah D2 disetujui. Catatan: `/survei/1` akan menjadi 404 karena assessment 1 bertipe `pre_test`; perlu fixture survei (DS-19).

#### A2. DS-02 — halaman 403/404/419/429/500/503 blank / shell salah
- **Akar masalah:** `resources/js/app.ts` mengembalikan `AppLayout` untuk komponen `Error` (default), lalu `AppSidebar`/`NavUser` mengakses `page.props.auth.user` padahal render exception tidak selalu menyertakan shared props → `TypeError: Cannot read properties of undefined (reading 'user')`. 403 tampil memakai kerangka aplikasi dengan label "Dashboard".
- **Perbaikan:** daftarkan `Error` sebagai halaman mandiri **tanpa layout aplikasi** (`app.ts` → layout null/standalone), pastikan `Error.vue` memakai heading, teks Indonesia, tombol kembali yang berfungsi, tema gelas sama; jadikan `NavUser`/`AppSidebarHeader` defensif terhadap `auth`/`user` undefined; verifikasi shared props minimal di handler exception. Uji status 403/404/419/429/500/503.
- **File:** `resources/js/app.ts`, `resources/js/pages/Error.vue`, `resources/js/components/NavUser.vue`, `resources/js/components/AppSidebarHeader.vue`, `bootstrap/app.php` (bila perlu).
- **Estimasi:** menutup DS-02 untuk semua status galat.

### Kelompok B — Tinggi

#### B1. DS-03 — hydration mismatch (80/80 role-page internal)
- **Akar masalah:** Inertia 3 dev SSR (`@inertiajs/vite`) merender HTML server (`data-server-rendered="true"`), lalu klien hidrasi ulang. Perbedaan SSR vs klien berasal dari shell responsif dan komponen yang hanya-klien: `SidebarProvider` memakai `useMediaQuery` (server dianggap desktop, klien mobile → `Sheet`/DialogRoot berbeda), ID acak reka-ui/Dialog, state sidebar dari cookie, dan ikon/atribut yang berbeda saat SSR.
- **Perbaikan:** samakan markup awal SSR/klien di shell (hindari percabangan `isMobile` saat render awal; render `ClientOnly`/`afterMount` untuk komponen khusus klien; ID deterministik/`useId` konsisten SSR-klien; perbaiki rendering ikon/Dialog/Sheet); audit ulang seluruh halaman internal sampai nol `Hydration completed but contains mismatches` dan nol peringatan hydration Vue.
- **File:** `resources/js/components/ui/sidebar/SidebarProvider.vue`, `Sidebar.vue`, `resources/js/layouts/app/AppSidebarLayout.vue`, `resources/js/components/AppSidebar.vue`, `resources/js/components/AppSidebarHeader.vue`, `resources/js/components/NavUser.vue`, `resources/js/components/ui/sheet/*`, `resources/js/components/ui/dialog/*`, `resources/js/app.ts` (plus komponen lain yang terbukti mismatch dari hasil test).
- **Estimasi:** menutup DS-03 (target 80/80 halaman tanpa error hydration).

#### B2. DS-06 — input/select tanpa label (21 URL, 26 role-page, 104 record; axe 9 `label` + 9 `select-name`)
- **Akar masalah:** halaman memakai `<input>`/`<select>` mentah (placeholder saja) atau `Input` shadcn tanpa `<Label>`; tidak ada pola field bersama yang memaksa label.
- **Perbaikan:** buat komponen field bersama (label + kontrol + error) atau wajibkan `<Label :for>` di semua form; lengkapi `aria-label` untuk filter/pencarian/checkbox; ganti input mentah ke `Input`/`Select`/`Textarea` + label. Daftar halaman: `/admin-bgtk/accounts`, `/admin-bgtk/activities/create`, `/admin-bgtk/announcements`, `/admin-bgtk/master/regions`, `/approval/activities`, `/approval/activities/2`, `/fasilitator/rtl`, `/fasilitator/sesi/1/materi`, `/fasilitator/sesi/1/rekap`, `/kegiatan/1/daftar`, `/kegiatan/1/keuangan`, `/kegiatan/1/klaim`, `/kegiatan/1/surat`, `/panitia/kegiatan/1/pembelajaran`, `/panitia/kegiatan/1/pendaftar`, `/pendaftaran/1/rtl`, `/pengumuman`, `/program`, `/sesi/1/tugas`, `/super-admin/admins`, `/tte/antrean`.
- **File:** halaman terkait (`AdminBgtk/Accounts.vue`, `ActivityForm.vue`, `Announcements.vue`, `Master.vue`, `ActivityApproval.vue`, `Facilitator/Rtl.vue`, `Materials.vue`, `Summary.vue`, `Applications/Wizard.vue`, `Claims.vue`, `Finance/Index.vue`, `OfficialDocuments/Index.vue`, `Signer.vue`, `Panitia/Learning.vue`, `Participants/Index.vue`, `Rtl/Show.vue`, `Announcements/Index.vue`, `Programs/Index.vue`, `Applications/Tasks.vue`, `SuperAdmin/Admins.vue`), komponen `ui/label`, `ui/input`, `ui/select`, `ui/textarea`.
- **Estimasi:** menutup DS-06 (axe `label`/`select-name` = 0; `inputsNoLabel` = 0).

#### B3. DS-07 — kontras di bawah WCAG AA (46 URL terukur; axe 20 halaman; 182 elemen, 14 pasangan warna)
- **Akar masalah:** pemakaian token sebagai teks di atas latar gelas/transparan: `#3B6FD4` pada `#EBF0FB` 4.17, `#3B6FD4` pada `#EEF4FF` 4.31; badge status memakai tint 12% (`#15803D/#E3F0E8` 4.26; `#B45309/#F6EAE1` 4.25); warna hardcoded `#DBEAFE`, `#E7000B/#FEF2F2`, label `AKSES CEPAT DEMO`; teks kecil beranda/pengumuman.
- **Perbaikan (tetap dalam palet, tanpa warna baru):**
  - turunkan tint badge status ke 5–7% (perhitungan: success/warning di 6–7% = 4.57–4.64:1) atau latar putih untuk teks kecil;
  - untuk teks aksen kecil di atas gelas/background gunakan `#17233C`/`#4A5874` (rasio 5.56–14.72), bukan `text-primary`; `primary` dipertahankan untuk tombol/isi solid (putih di atas primary 4.76);
  - ganti `#DBEAFE` → putih/`#EEF4FF` sesuai latar (putih di atas primary 4.76); `#E7000B/#FEF2F2/#FFE2E2` → `danger #B91C1C` di latar putih (6.47); label demo login → teks gelap;
  - audit ulang dengan axe (color-contrast = 0) dan pemeriksaan kontras elemen (0 isu).
- **File:** `resources/css/app.css` (token/tint), `resources/js/components/StatusBadge.vue`, `resources/js/components/Button`/`Badge`, `resources/js/pages/Welcome.vue`, `Announcements/Index.vue`, `auth/Login.vue`, `settings/*`, halaman dengan `text-primary` di atas gelas, komponen peringatan.
- **Estimasi:** menutup DS-07 (0 pelanggaran axe color-contrast, 0 isu kontras elemen).

#### B4. DS-09 — tabel tidak jadi kartu di mobile & overflow (5 halaman tabel; 9 role-page; overflow 11 URL; `/program` 768)
- **Akar masalah:** 5 halaman masih memakai `<table>` mentah (bukan `DataTable` yang sudah punya kartu mobile): `AdminBgtk/Dashboard.vue`, `Graduation/Index.vue` (2 rute), `SuperAdmin/Admins.vue`, `OfficialDocuments/Signer.vue` (tte/antrean); ditambah grid/input yang melewati lebar kartu di `Facilitator/Materials.vue`, `Pimpinan/Dashboard.vue`, `Applications/Claims.vue`, `Applications/Wizard.vue`, `OfficialDocuments/Index.vue`, `Panitia/Learning.vue`, `Participants/Index.vue`, dan grid `/program` di 768.
- **Perbaikan:** perluas `DataTable.vue` (atau varian kartu) dan migrasikan 5 halaman tabel mentah ke komponen responsif (kartu di <sm, tabel di ≥sm); perbaiki `min-w-0`/`w-full`/grid agar input+tombol tidak melewati kartu; perbaiki layout `/program` pada 768px; uji `hScroll`, `overflowEls`, tabel di 360.
- **File:** `resources/js/components/DataTable.vue`, `AdminBgtk/Dashboard.vue`, `Graduation/Index.vue`, `SuperAdmin/Admins.vue`, `OfficialDocuments/Signer.vue`, `Facilitator/Materials.vue`, `Pimpinan/Dashboard.vue`, `Applications/Claims.vue`, `Wizard.vue`, `OfficialDocuments/Index.vue`, `Panitia/Learning.vue`, `Participants/Index.vue`, `Programs/Index.vue`.
- **Estimasi:** menutup DS-09 (0 tabel mentah di 360, 0 overflow, 0 hScroll di 360/768).

#### B5. DS-04 — menu per peran menyimpang & tautan mati (berlaku semua role-page)
- **Akar masalah:** `resources/js/config/role-menu.ts` memuat item duplikat/salah tujuan: "Notifikasi" → `#notifikasi` (id tidak ada), "Bantuan" → `/help` (404), panitia 4 item ke `/panitia`, peserta "Tugas & Tes" = "Kegiatan Saya", "Sertifikat" → `/cek-sertifikat`; menu internal tidak sesuai `DESIGN.md`; tombol ciut sidebar ber-sr-only Inggris "Toggle sidebar".
- **Perbaikan:** susun ulang `roleMenus` sesuai `DESIGN.md` (internal: Beranda, Kegiatan, Peserta, Pembelajaran, Keuangan, Sertifikat sesuai hak akses; peserta: Beranda, Program, Kegiatan Saya, Sertifikat, Profil); petakan ke route yang benar-benar ada; hilangkan tautan mati (`#notifikasi`, `/help` → pakai dialog Bantuan/aksi, bukan link 404); cegah aktif ganda; terjemahkan label sr-only; item tanpa halaman nyata → nonaktif "Segera" (sesuai D6).
- **File:** `resources/js/config/role-menu.ts`, `resources/js/composables/useRoleNav.ts`, `resources/js/components/AppSidebar.vue`, `AppSidebarHeader.vue`, `layouts/app/AppSidebarLayout.vue`, `ui/sidebar/*.vue`.
- **Estimasi:** menutup DS-04 (kecuali keputusan D6 untuk item tanpa halaman).

#### B6. DS-05 — teks Inggris & judul "Laravel" (settings 4 peran × 2 halaman; semua 361 judul 200)
- **Akar masalah:** halaman/komponen settings, 2FA, passkeys, hapus akun masih teks Inggris (`Profile settings`, `Name`, `Email address`, `Save`, `Delete account`, `Warning`, `Security settings`, `Current password`, `Enable 2FA`, `Passkeys`, `TwoFactorChallenge`); `APP_NAME=Laravel` dipakai di judul semua halaman.
- **Perbaikan:** terjemahkan semua string UI ke Indonesia, ganti heading/breadcrumb (selaraskan DS-13); `APP_NAME`/`VITE_APP_NAME` → `SIPK BGTK` dan fallback `appName` (sesuai D4).
- **File:** `resources/js/pages/settings/Profile.vue`, `Security.vue`, `Appearance.vue`, `layouts/settings/Layout.vue`, `components/ManageTwoFactor.vue`, `ManagePasskeys.vue`, `PasskeyRegister.vue`, `PasskeyVerify.vue`, `PasskeyItem.vue`, `TwoFactorSetupModal.vue`, `TwoFactorRecoveryCodes.vue`, `DeleteUser.vue`, `pages/auth/TwoFactorChallenge.vue`, `.env`, `.env.example`, `config/app.php`, `resources/js/app.ts`.
- **Estimasi:** menutup DS-05 (0 hit teks Inggris pada halaman yang diaudit; 0 judul berakhiran "Laravel").

### Kelompok C — Sedang

#### C1. DS-08 — >1 tombol primary per layar (17 URL / 28 role-page / 112 record)
- **Akar masalah:** halaman memakai `bg-primary`/Button default untuk banyak aksi (mis. `/program` 10, `/pengumuman` 9, `/panitia/kegiatan/1/pendaftar` 4, dashboard 2).
- **Perbaikan:** tetapkan satu CTA primary per layar (biasanya aksi utama di header), ubah aksi lain ke `secondary`/`outline`/`ghost`/tautan; buat komponen/varian CTA bersama agar konsisten.
- **File:** `resources/js/components/ui/button/index.ts`, halaman: `Welcome.vue`, `Programs/Index.vue`, `Programs/Show.vue`, `Announcements/Index.vue`, `Certificates/Index.vue`, `Eligibility/Index.vue`, `auth/Login.vue`, `Dashboard.vue`, `AdminBgtk/Dashboard.vue`, `Keuangan/Dashboard.vue`, `Panitia/Dashboard.vue`, `Panitia/Learning.vue`, `Participants/Index.vue`, `Pimpinan/Dashboard.vue`, `SuperAdmin/Dashboard.vue`, `OfficialDocuments/Signer.vue`, `Facilitator/Index.vue`.
- **Estimasi:** menutup DS-08 (`primaryButtonCount` ≤ 1 di semua halaman/viewport).

#### C2. DS-10 — warna di luar palet (44 URL)
- **Akar masalah:** `app.css` mendefinisikan `--rail-from: #2f5fc0`, `--rail-to: #1e4494`, `--muted: #e8f0fc`; bottom-nav hardcoded `#2F5FC0`/`#1E4494` di `AppSidebarLayout.vue`; warna error settings `#e7000b/#fef2f2/#ffe2e2`; `#1447e6` di halaman penilaian; `#dbeafe` di beranda; `#3B6FD4` overlay dsb.
- **Perbaikan:** ganti semua ke token palet (`primary #3B6FD4`, `chart-active #5B8DEF`, `chart-inactive #D6E4FB`, `background-start #EEF4FF`, `background-end #DCEAFB`, `text #17233C`, `text-secondary #4A5874`, `success #15803D`, `warning #B45309`, `danger #B91C1C`, putih/netral); rail/bottom-nav memakai `primary` solid + teks putih (kontras 4.76); hapus warna turunan di luar palet.
- **File:** `resources/css/app.css`, `layouts/app/AppSidebarLayout.vue`, `components/AppSidebar.vue`, `pages/settings/Profile.vue`, `components/DeleteUser.vue`, `pages/Panitia/ScoreRecap.vue`/`GradingQueue.vue`, `pages/Welcome.vue`, halaman dengan hex hardcoded (cek daftar dari raw).
- **Estimasi:** menutup DS-10 (`offPalette` = 0).

#### C3. DS-11 — token radius, tinggi input, permukaan form (130+ input; 15 URL formSurface; kartu 20/16/28)
- **Akar masalah:** `Input.vue` `h-9 rounded-md`, `SelectTrigger` `h-9 rounded-md`, `Button` `h-9/rounded-md`, `Textarea` belum seragam; 60+ halaman memakai `rounded-*` ad hoc; `GlassCard`/wrapper `AppLayout` memakai radius 28px; form dibungkus `glass-surface` 60% padahal `DESIGN.md` meminta 92% untuk form.
- **Perbaikan:** set `Input`/`SelectTrigger` `h-11 rounded-xl` (44px, 12px), `Textarea` `rounded-xl`, `Button` pill/ukuran konsisten; buat utilitas `.surface-readable` (putih 92%) + komponen `FormCard`; migrasikan form 15 URL ke permukaan 92%; seragamkan radius kartu 20px (wrapper layout 28→20); ganti input mentah yang belum standard.
- **File:** `resources/css/app.css`, `components/ui/input/Input.vue`, `ui/select/SelectTrigger.vue`, `ui/textarea/Textarea.vue`, `ui/button/index.ts`, `components/GlassCard.vue` (atau `FormCard.vue` baru), `layouts/AppLayout.vue`, halaman form terkait (`AdminBgtk/Accounts.vue`, `ActivityForm.vue`, `Master.vue`, `CekGtk.vue`, `CekGtk`/`Certificates/Index.vue` verifikasi, `Facilitator/Materials.vue`, `Applications/Wizard.vue`, `Finance/Index.vue`, `OfficialDocuments/Index.vue`, `Panitia/Learning.vue`, `Attendance/Scan.vue`, `settings/Profile.vue`, `SuperAdmin/Admins.vue`, dtk).
- **Estimasi:** menutup DS-11 (input 12px/44px, kartu 20px, formSurface ≥92%).

#### C4. DS-12 — target sentuh <44px (94 role-page di 360)
- **Akar masalah:** tombol ikon `size-10`/`size-9`/`size-8` di topbar/sidebar, avatar 42px, tautan "Masuk"/"Daftar" 36px di `PublicLayout.vue`, input publik 40px, target bottom-nav.
- **Perbaikan:** jadikan ukuran minimum 44px (`min-h-11 min-w-11`) untuk tombol ikon, avatar, input, tautan publik/paginasi, item bottom-nav; naikkan default Button/Input size via komponen bersama; uji `touchCount` = 0 pada 360.
- **File:** `resources/js/components/ui/button/index.ts`, `ui/input/Input.vue`, `AppSidebarHeader.vue`, `NavUser.vue`, `layouts/PublicLayout.vue`, `layouts/app/AppSidebarLayout.vue`, `components/Breadcrumbs.vue`/`Pagination`, halaman publik (`Welcome.vue`, `Programs/Index.vue`, `Announcements/Index.vue`, `Certificates/Index.vue`, `Eligibility/Index.vue`, `auth/Login.vue`), komponen `NavFooter`, `AppSidebar`.
- **Estimasi:** menutup DS-12 (0 target <44px di 360).

#### C5. DS-13 — skip link publik, urutan heading settings, label Inggris
- **Akar masalah:** `PublicLayout.vue` tidak punya skip link; `settings/Profile.vue` memakai `h1.sr-only` "Profile settings" yang bahasa Inggris dan urutan heading melompat.
- **Perbaikan:** tambah skip link "Lewati ke konten" + `id="main-content"` di `PublicLayout.vue`; jadikan heading utama terlihat & berurutan, terjemahkan; pastikan label Bahasa Indonesia.
- **File:** `layouts/PublicLayout.vue`, `pages/settings/Profile.vue`, `Security.vue`, `layouts/settings/Layout.vue`, `components/Heading.vue`.
- **Estimasi:** menutup DS-13.

#### C6. DS-14 — nilai enum mentah (9 URL / 12 role-page)
- **Akar masalah:** halaman menampilkan nilai mentah (`pending_approval`, `active_participant`, `surat_pemanggilan`, `pending_tte`, `admin_bgtk`, `plh_pimpinan`, `uang_harian`, `honor_fasilitator`) tanpa memakai peta label/badge; `lib/status.ts` belum punya label untuk peran/jenis dokumen/komponen biaya; beberapa halaman mencetak `{{ d.doc_type }}`, `u.roles.map(r=>r.role).join(', ')`, `{{ x.status }}`.
- **Perbaikan:** lengkapi `lib/status.ts` dengan peta label Indonesia untuk status, peran, jenis dokumen, jenis biaya; pakai `StatusBadge`/`formatStatusLabel` di semua tabel/kartu; jangan render enum langsung.
- **File:** `resources/js/lib/status.ts`, `components/StatusBadge.vue`, `pages/AdminBgtk/Accounts.vue`, `AdminBgtk/Activities.vue`/`ActivityApproval.vue`, `Graduation/Index.vue`, `Finance/Index.vue`, `OfficialDocuments/Index.vue`, `Signer.vue`, `Applications/Mine.vue`, `Facilitator/Participants.vue`, `Applications/MyScores.vue`, `Participants/Index.vue`.
- **Estimasi:** menutup DS-14 (`rawEnumHits` = 0).

#### C7. DS-15 — dialog Bantuan tidak trap fokus & Esc tidak menutup
- **Akar masalah:** `AppSidebar.vue` membuat modal `div role=dialog` manual tanpa manajemen fokus/Esc; belum memakai komponen Dialog reka-ui.
- **Perbaikan:** ganti modal manual dengan `components/ui/dialog` (DialogRoot/DialogContent/DialogTitle/DialogClose) yang punya fokus awal, focus trap, Esc, restore focus; tambah label/tombol tutup berbahasa Indonesia; uji keyboard nyata lewat Playwright (fokus masuk, Esc menutup, fokus kembali ke pemicu).
- **File:** `resources/js/components/AppSidebar.vue`, `resources/js/components/ui/dialog/*`.
- **Estimasi:** menutup DS-15.

#### C8. DS-16 — Back setelah logout menampilkan cache halaman terautentikasi
- **Akar masalah:** respons HTML terautentikasi hanya `Cache-Control: no-cache, private` (tanpa `no-store`); logout via tautan POST tanpa mitigasi bfcache; halaman bisa dipulihkan dari cache.
- **Perbaikan:** tambah middleware header `Cache-Control: no-store, no-cache, must-revalidate` untuk respons terautentikasi non-aset (perlu D3); gunakan `router.replace`/`router.flushAll()` saat logout dan handler `pageshow` yang reload bila `event.persisted`; uji login → halaman → logout → `goBack()`.
- **File:** middleware baru `app/Http/Middleware/NoStoreAuthenticatedResponses.php` + registrasi `bootstrap/app.php` (bila D3 disetujui), `resources/js/components/UserMenuContent.vue`, `resources/js/app.ts`.
- **Estimasi:** menutup DS-16 (DOM terautentikasi tidak tampil kembali setelah Back).

#### C9. DS-17 — topbar selalu "Dashboard"
- **Akar masalah:** `AppSidebarHeader.vue` menghitung `currentTitle = props.breadcrumbs.at(-1)?.title ?? 'Dashboard'`; halaman tanpa breadcrumbs (kegiatan-saya, admin-bgtk, keuangan, fasilitator, settings, error) jatuh ke hardcode "Dashboard".
- **Perbaikan:** turunkan judul dari breadcrumb bila ada, lalu dari label menu aktif/route saat ini (peta judul halaman); jangan hardcode "Dashboard" sebagai fallback umum; pastikan halaman error memakai label sesuai status (bukan "Dashboard").
- **File:** `resources/js/components/AppSidebarHeader.vue`, `resources/js/composables/useRoleNav.ts`, `resources/js/config/role-menu.ts`, `resources/js/pages/Error.vue` (bila ikut).
- **Estimasi:** menutup DS-17.

#### C10. DS-18 — celah lebar rail 84px vs 72px + konflik "No sidebar" (Rendah)
- **Akar masalah:** `Sidebar.vue` memberi wrapper gap `w-[calc(var(--sidebar-width-icon)+12px)]` (84px) sementara rail ciut 72px; `DESIGN.md` menulis "No sidebar" bertentangan dengan implementasi rail; warna rail di luar palet (lihat DS-10).
- **Perbaikan:** selaraskan lebar wrapper/inset agar tidak ada celah 12px saat ciut; perbaiki warna rail ke palet; **keputusan desain D5** untuk konflik sidebar vs top bar (tidak mengubah `DESIGN.md` tanpa izin).
- **File:** `resources/js/components/ui/sidebar/Sidebar.vue`, `resources/js/components/ui/sidebar/utils.ts`, `resources/js/layouts/app/AppSidebarLayout.vue`, `resources/js/components/AppSidebar.vue`, `resources/js/components/AppSidebarHeader.vue`.
- **Estimasi:** menutup celah & warna; status desain menunggu D5.

### Kelompok D — Info

#### D1. DS-19 — cakupan uji (403 sah, rute uji salah, fixture survei)
- 403 adalah pembatasan peran yang sah; `/kegiatan/1/pendaftar` sudah dikoreksi di `pages.mjs`; `/panitia/survei/1/hasil` 404 karena belum ada assessment bertipe survei.
- **Perbaikan (harness saja):** tambah fixture assessment survei di `tests/e2e/design/seed-audit-data.php` + `audit-fixtures.json`, pastikan path panitia benar, jalankan ulang audit. Tidak mengubah aplikasi.
- **File:** `tests/e2e/design/seed-audit-data.php`, `audit-fixtures.json`, `pages.mjs`.
- **Estimasi:** menutup DS-19.

#### D2. DS-20 — 2FA belum teruji, akun demo lokal (Info)
- `EnsureMandatoryTwoFactor` hanya production; akun demo tidak punya `two_factor_secret`; alur 2FA/passkeys Inggris (ditangani DS-05).
- **Perbaikan:** tidak ubah alur produksi; catat di `docs/BACKEND_TODO.md` (uji E2E 2FA di staging, pastikan seeder demo tidak jalan di produksi) dan siapkan test terpisah bila lingkungan memungkinkan (butuh paket `otplib` → minta izin tambahan bila diinginkan).
- **File:** `docs/BACKEND_TODO.md` (+ test opsional).
- **Estimasi:** tercatat/didokumentasikan; tidak diklaim selesai otomatis.

## 3. Urutan kerja, test, dan baseline

1. **Aktifkan `test:design`** (setelah D1 disetujui) dan jalankan baseline awal untuk merekam kondisi sebelum perbaikan (terpisah dari `baseline/manifest.json`).
2. **Kelompok A (Kritis):** DS-01 → DS-02; test HTTP + test:design; pastikan tidak ada regresi (69 test Pest tetap lolos).
3. **Kelompok B (Tinggi):** DS-03 → DS-06 → DS-07 → DS-09 → DS-04 → DS-05. Setelah tiap sub-kelompok jalankan test terkait + seluruh `npm run test:design`; cek `type:check`, `build`.
4. **Kelompok C (Sedang):** DS-08, DS-10, DS-11, DS-12, DS-13, DS-14, DS-15, DS-16, DS-17, DS-18(sebagian).
5. **Kelompok D:** DS-19 fixture/harness, DS-20 catatan.
6. **Penutup:** `npm run test:design` 3× berturut-turut (catat hasil konsisten/tidak), seluruh `php artisan test`, `npm run types:check`, Pint file PHP berubah, Larastan (catat sisa error pra-eksisting), `npm run build`.
7. **Baseline:** `docs/ui-review/baseline/` tidak diubah selama perbaikan; setelah semua lolos, perbarui manifest dengan alasan tertulis per kelompok (perubahan tampilan disengaja: DS-xx) dan simpan sebelum/sesudah screenshot. Bila ada temuan yang salah/tidak dapat diukur otomatis, buktikan dengan data dan catat terpisah di laporan akhir; rubrik 0/1/2 ditangani dengan screenshot sebelum/sesudah.
8. **Laporan akhir:** `docs/ui-review/REPORT_FIXED.md` berisi perbandingan sebelum/sesudah (jumlah temuan per tingkat & kategori A–E, % kelulusan), daftar akar masalah + perbaikan + file berubah, baseline yang diperbarui + alasan, temuan terbuka/tak terverifikasi otomatis/butuh keputusan user. Karena bukan git repo, catat perubahan per kelompok di `docs/ui-review/FIX_LOG.md` (atau bagian laporan) sesuai D7.

## 4. Perkiraan temuan selesai

| Temuan | Perkiraan setelah perbaikan |
|---|---|
| DS-01 (Kritis) | Selesai bila D2 disetujui; 7/7 role-page tidak 500, 500 menampilkan `Error.vue` ramah |
| DS-02 (Kritis) | Selesai: semua status galat tampil mandiri, tanpa crash |
| DS-03 (Tinggi) | Selesai: 80/80 role-page tanpa hydration mismatch |
| DS-04 (Tinggi) | Selesai kecuali item tanpa halaman (nonaktif "Segera" / tunggu D6) |
| DS-05 (Tinggi) | Selesai (butuh D4 untuk `APP_NAME`) |
| DS-06 (Tinggi) | Selesai: 0 input tanpa label, axe `label`/`select-name` = 0 |
| DS-07 (Tinggi) | Selesai: 0 isu kontras elemen, axe color-contrast = 0 |
| DS-08 (Sedang) | Selesai: ≤1 tombol primary per layar |
| DS-09 (Tinggi) | Selesai: tabel jadi kartu di 360, 0 overflow/hScroll |
| DS-10 (Sedang) | Selesai: 0 warna di luar palet |
| DS-11 (Sedang) | Selesai: input 44px/12px, kartu 20px, form 92% |
| DS-12 (Sedang) | Selesai: 0 target sentuh <44px di 360 |
| DS-13 (Sedang) | Selesai: skip link publik ada, heading berurutan |
| DS-14 (Sedang) | Selesai: 0 enum mentah tampil |
| DS-15 (Sedang) | Selesai: dialog fokus/Esc/restore terverifikasi keyboard |
| DS-16 (Sedang) | Selesai bila D3 disetujui; jika tidak, mitigasi frontend + catatan BACKEND_TODO |
| DS-17 (Rendah) | Selesai: topbar mengikuti halaman |
| DS-18 (Rendah) | Celah & warna diperbaiki; keputusan desain menunggu D5 |
| DS-19 (Info) | Selesai di harness (fixture survei + path benar) |
| DS-20 (Info) | Didokumentasikan di `BACKEND_TODO.md`; tidak diklaim tertutup otomatis |

## 5. Konflik acuan yang dicatat (tidak diubah sendiri)

- `DESIGN.md` Layout: "Desktop: top bar ... No sidebar" bertentangan dengan implementasi rail sidebar 232/72px + bottom nav mobile → **D5**.
- `APP_NAME=Laravel` di `.env/.env.example` dan fallback `config/app.php` → **D4**.
- `docs/AGENT_RULES.md` menyebut PostgreSQL, sementara lingkungan memakai MySQL `sipk_bgtk` (tidak diubah; hanya catatan).
- `docs/SCREENS.md` tidak ada; acuan yang tersedia `PRD.md` & `DESIGN.md` di root.

---

**Menunggu persetujuan:** mohon jawab keputusan **D1–D7** (setuju/tolak/alternatif) agar saya mulai dari Kelompok A tanpa melanggar batas "tampilan saja".
