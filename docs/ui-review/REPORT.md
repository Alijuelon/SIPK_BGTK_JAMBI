# Laporan Audit Desain SIPK BGTK

Tanggal: 22 Desember 2026
Lingkungan: `APP_ENV=local`, `http://localhost:8000`, MySQL `sipk_bgtk`, `APP_DEBUG=true`, Vite dev `127.0.0.1:5173`
Mode: **audit saja — tidak ada kode aplikasi yang diubah.**

Data mesin: [`report.json`](./report.json) · Rubrik lengkap: [`rubric.md`](./rubric.md) · Baseline: [`baseline/manifest.json`](./baseline/manifest.json) · Screenshot: `docs/ui-review/screens/` (435 PNG) · Data mentah: `docs/ui-review/raw/*.json`

---

## 1. Ringkasan eksekutif

- **18 peran** diaudit (publik, 17 akun demo termasuk peserta kosong dan 4 varian panitia).
- **106 role-page**, **66 halaman unik**, **424 pengukuran halaman × viewport** pada 360×740, 768×1024, 1280×720, 1440×900.
- Status role-page: **79 OK (200)**, **7 halaman 500**, **14 halaman 403** (pembatasan peran yang sah), **6 404** (2 sengaja diuji + 4 rute uji tidak valid).
- **435 screenshot full-page** tersimpan. **79 halaman** dijalankan axe-core 4.10.2 (WCAG 2 A/AA) pada 1280px; **36 halaman** memiliki pelanggaran.
- **Rubrik visual** (352 record dinilai; 403 dan rute uji salah = N/A): **18,2% skor 2**, **71,6% skor 1**, **10,2% skor 0**.
- Temuan kritis: **7 halaman fungsional 500** dan **semua halaman galat selain 403 tampil kosong (blank)** karena `Error.vue` crash.

### Persentase kepatuhan per area

Persentase = record halaman × viewport yang bebas temuan pada area tersebut (dari 352 record yang dinilai). Angka role-page = halaman utuh yang lolos di keempat viewport.

| Area | Record lulus | % record | Role-page lulus | % role-page |
|---|---|---|---|---|
| A. Tata letak & responsif | 317/352 | **90,1%** | 66/88 | 75,0% |
| B. Token & gaya DESIGN.md | 146/352 | **41,5%** | 14/88 | 15,9% |
| C. Aksesibilitas (axe, kontras, label, heading, skip) | 168/352 | **47,7%** | 28/88 | 31,8% |
| D. Konten, bahasa & navigasi peran | 288/352 | **81,8%** | 72/88 | 81,8% |
| E. State, galat & teknis | 316/352 | **89,8%** | 79/88 | 89,8% |

Cakupan VIEWPORT: 360×740, 768×1024, 1280×720, 1440×900; rail desktop diuji pada lebar 232px dan 72px (ciut).

---

## 2. Ruang lingkup, metode, dan konflik acuan

### Metode
- Audit dijalankan **read-only melalui Playwright MCP** (`browser_run_code_unsafe`) sesuai instruksi user (*gunakan MCP yang sudah ada*) — `@playwright/test`, `@axe-core/playwright`, `otplib` **tidak dipasang**.
- axe-core 4.10.2 disalin ke `tests/e2e/design/vendor/axe.min.js` dan disuntik per halaman.
- Harness di `tests/e2e/design/`: `pages.mjs` (rencana halaman × peran), `page-audit.js` (DOM/layout/token/kontras/a11y/konten), `build-runner.mjs` (generator runner MCP), `seed-audit-data.php` (fixture lokal idempoten), `extract-raw.py`, `analyze.py`, `rules.ts`.
- Fixture fiktif lokal (`*.@demo.local`), tidak ada `migrate:fresh`, tidak ada secret/2FA yang dicetak, tidak ada jalur login pintas baru di aplikasi.
- Semua data mentah per peran ada di `docs/ui-review/raw/<peran>.json` (event console, HTTP, axe, hasil pengukuran DOM).

### Konflik acuan yang ditemukan
1. **Path acuan**: prompt/agent rules menyebut `docs/PRD.md`, `docs/DESIGN.md`, `docs/SCREENS.md`. Di repo, `PRD.md` dan `DESIGN.md` ada di **root**; `docs/SCREENS.md` **tidak ada**. Audit memakai `PRD.md` dan `DESIGN.md` di root.
2. **DESIGN.md Layout**: *"Desktop: top bar ... No sidebar."* Implementasi memakai **rail sidebar 72/232px** di desktop + bottom nav di mobile. Diperlakukan sebagai konflik dokumen vs implementasi (DS-18), bukan pelanggaran tunggal.
3. `docs/AGENT_RULES.md` menyebut PostgreSQL; database aktual **MySQL `sipk_bgtk`**. Tidak diubah.

### Matriks cakupan per peran

| Peran | Halaman | 200 | 403 | 404 | 500 |
|---|---|---|---|---|---|
| publik | 11 | 11 | – | – | – |
| peserta | 14 | 12 | – | – | 2 |
| peserta_kosong | 2 | 2 | – | – | – |
| panitia_pj | 19 | 10 | 3 | 1 | 5 |
| panitia_ketua | 6 | 3 | 2 | 1 | – |
| panitia_anggota | 6 | 3 | 2 | 1 | – |
| panitia_keuangan | 6 | 2 | 3 | 1 | – |
| fasilitator | 6 | 6 | – | – | – |
| admin_bgtk | 10 | 10 | – | – | – |
| super_admin | 5 | 5 | – | – | – |
| keuangan | 3 | 3 | – | – | – |
| ppk | 1 | 1 | – | – | – |
| ppspm | 1 | 1 | – | – | – |
| bendahara | 1 | 1 | – | – | – |
| pimpinan | 7 | 4 | 3 | – | – |
| kepala_balai | 2 | 2 | – | – | – |
| plh | 3 | 3 | – | – | – |
| errors | 3 | – | 1 | 2 | – |

Catatan cakupan:
- `/kegiatan/1/pendaftar` untuk tiga varian panitia adalah **404 karena path uji salah**; rute benar `/panitia/kegiatan/1/pendaftar`. `tests/e2e/design/pages.mjs` sudah dikoreksi.
- `/panitia/survei/1/hasil` 404 karena fixture seed belum memiliki assessment bertipe survei.
- 403 adalah penolakan sah sesuai peran (bukan bug), rinciannya di DS-19.
- Tidak teraudit: `/styleguide` dan halaman-halaman di luar rencana `pages.mjs` (mis. detail entitas lain, state modal, dan varian dinamis yang memerlukan data tambahan).
- `/settings/security` membutuhkan konfirmasi kata sandi (middleware `RequirePassword`); berhasil diaudit setelah konfirmasi untuk `super_admin` dan `peserta`.

---

## 3. Temuan

Format: **ID — tingkat**. "Terukur" berisi angka hasil audit; screenshot dapat dibuka langsung dari path yang dicantumkan.

### DS-01 — Kritis — Tujuh halaman fungsional gagal total (HTTP 500)
- **Terukur**: 7 role-page (28 record 4 viewport) mengembalikan 500: `/tes/1`, `/survei/1` (peserta); `/panitia/kegiatan/1/tugas`, `/panitia/assessment/1/preview`, `/sesi/1/presensi/review`, `/sesi/1/presensi/rekap`, `/sesi/1/qr` (panitia_pj). Log: `AssessmentController::authorize()`, `SurveyController::authorize()`, `AssessmentManagementController::authorize()`, `AttendanceController::authorize()` tidak ada; `TaskDefinition::submissions()` tidak ada; `CommitteeAccess::isCommitteeMember()` menerima `$activityId = null`. Di lokal yang tampil adalah halaman debug Laravel (stack trace, query, cookie).
- **Diharapkan**: halaman berfungsi; bila galat, `Error.vue` 500 yang ramah tanpa detail internal.
- **Acuan**: state galat konsisten; PRD alur ujian/survei/presensi/tugas.
- **Screenshot**: `docs/ui-review/screens/peserta/tes-1-1280x720.png`, `docs/ui-review/screens/peserta/survei-1-1280x720.png`, `docs/ui-review/screens/panitia_pj/panitia-kegiatan-1-tugas-1280x720.png`, `docs/ui-review/screens/panitia_pj/sesi-1-qr-1280x720.png`
- **Saran**: implementasikan policy/authorize, perbaiki relasi `TaskDefinition::submissions()` dan `activityId` sesi; tambahkan test HTTP; matikan `APP_DEBUG` di produksi dan arahkan 500 ke `Error.vue`.

### DS-02 — Kritis — Halaman 404/419/429 kosong (blank); `Error.vue` crash
- **Terukur**: `/halaman-tidak-ada`, `/kegiatan/999999/kelulusan`, `/kegiatan/1/pendaftar` → `#app` kosong, `document.body.innerText` kosong, `pageerror: Cannot read properties of undefined (reading 'user')` di `NavUser.vue` (shared props `auth` tidak tersedia pada render exception, dan `Error.vue` tidak terdaftar sebagai layout mandiri sehingga jatuh ke `AppLayout`). Rate limit 429 (permintaan ke-33 verifikasi sertifikat) juga blank. 419 (POST `/login` tanpa CSRF) mengembalikan 419 dengan shell error yang sama. 403 pengguna login tampil (`errors/super-admin-1280x720.png`) namun di dalam kerangka aplikasi dengan label topbar "Dashboard". 500 menampilkan halaman debug Laravel.
- **Diharapkan**: 403/404/419/429/500/503 tampil sebagai halaman mandiri yang konsisten, berbahasa Indonesia, dengan tombol kembali yang berfungsi, tanpa crash.
- **Acuan**: DESIGN.md (Style/Surfaces/Layout login & verifikasi tanpa menu); Prompt audit (state galat konsisten).
- **Screenshot**: `docs/ui-review/screens/errors/halaman-tidak-ada-1280x720.png`, `docs/ui-review/screens/errors/429-1280x720.png`, `docs/ui-review/screens/errors/super-admin-1280x720.png`, `docs/ui-review/screens/panitia_anggota/kegiatan-1-pendaftar-1280x720.png`
- **Saran**: jadikan `Error` layout mandiri (tanpa AppLayout/NavUser), bagikan props minimum atau jangan bergantung pada `page.props.auth`; uji keenam status.

### DS-03 — Tinggi — Hydration mismatch di 80 role-page internal
- **Terukur**: 80 dari 80 halaman internal yang memuat layout (view 360) menghasilkan console error `"Hydration completed but contains mismatches."` + peringatan Vue (node/attribute/class/id mismatch; atribut `id` reka-ui dan ikon lucide berbeda SSR vs klien).
- **Diharapkan**: nol console error; markup SSR = klien.
- **Acuan**: Prompt audit (tanpa console error).
- **Screenshot**: `docs/ui-review/screens/admin_bgtk/admin-bgtk-360x740.png`, `docs/ui-review/screens/peserta/dashboard-360x740.png`
- **Saran**: hilangkan ID acak dari SSR, gunakan `ClientOnly` untuk komponen khusus klien, samakan render ikon/sidebar.

### DS-04 — Tinggi — Menu per peran menyimpang dari DESIGN.md dan banyak tautan mati
- **Terukur**: semua peran mendapat item "Notifikasi" → `#notifikasi` padahal id target tidak ada di `/dashboard` (`notifikasi=false`). "Bantuan" di `utilityMenu` → `/help` mengembalikan **404**. Panitia: "Kegiatan Saya", "Peserta", "Pembelajaran", "Bank Soal" semuanya ber-href `/panitia` (4 item aktif bersamaan, tujuan sama). Peserta: "Tugas & Tes" juga ke `/kegiatan-saya` (dua item aktif, lihat `peserta_kosong/kegiatan-saya-1280x720.png`); menu "Sertifikat" mengarah ke `/cek-sertifikat` (verifikasi publik), bukan daftar sertifikat milik peserta; menu berisi 8 item vs DESIGN 5 item. Peran internal: `super_admin` tanpa menu Kegiatan/Peserta/Pembelajaran/Keuangan/Sertifikat; `admin_bgtk` tanpa Peserta/Pembelajaran/Sertifikat; keuangan/ppk/ppspm/bendahara hanya Beranda + Notifikasi + Dashboard Keuangan; pimpinan/plh tanpa Sertifikat/Pembelajaran. Tombol ciut sidebar memakai sr-only `"Toggle sidebar"` (Inggris).
- **Diharapkan**: menu internal = Beranda, Kegiatan, Peserta, Pembelajaran, Keuangan, Sertifikat (yang boleh diakses); peserta = Beranda, Program, Kegiatan Saya, Sertifikat, Profil; semua tautan nyata; tidak ada aktif ganda.
- **Acuan**: DESIGN.md "Menu per role"; PRD peran.
- **Screenshot**: `docs/ui-review/screens/peserta_kosong/kegiatan-saya-1280x720.png`, `docs/ui-review/screens/panitia_pj/panitia-1280x720.png`, `docs/ui-review/screens/keuangan/keuangan-1280x720.png`
- **Saran**: susun ulang `resources/js/config/role-menu.ts` per peran dengan href unik, ganti/hapus anchor Notifikasi, buat route `/help` atau arahkan ke dialog, terjemahkan label.

### DS-05 — Tinggi — Teks Inggris dan nama aplikasi "Laravel"
- **Terukur**: `/settings/profile` (4 peran) memuat `Profile settings` (h1 sr-only), `Name`, `Email address`, `Save`, `Delete account`, `Warning`, `Your email address is unverified?`; `/settings/security` memuat `Security settings`, `Security`, `Current password`, `New password`, `Confirm password`, `Save`, `Update password`, `Enable 2FA`, `Passkeys`; komponen 2FA/DeleteUser/TwoFactorChallenge masih Inggris. Pencocokan konten menemukan `Save`/`Delete` pada 8 halaman (4 peran × 2 viewport). Seluruh **361 halaman 200** memiliki akhiran judul **` - Laravel`** (`APP_NAME=Laravel`).
- **Diharapkan**: seluruh teks UI Indonesia; nama aplikasi SIPK BGTK.
- **Acuan**: DESIGN.md "All UI text in Indonesian"; Prompt audit.
- **Screenshot**: `docs/ui-review/screens/peserta/settings-profile-1280x720.png`, `docs/ui-review/screens/super_admin/settings-security-1280x720.png`
- **Saran**: terjemahkan halaman settings/2FA/passkey/dialog hapus akun; set `APP_NAME="SIPK BGTK"`.

### DS-06 — Tinggi — Input/select tanpa label terasosiasi
- **Terukur**: **26 role-page** (104 record) memiliki input tanpa label. Daftar lengkap: `/admin-bgtk/accounts`, `/admin-bgtk/activities/create`, `/admin-bgtk/announcements`, `/admin-bgtk/master/regions`, `/fasilitator/rtl`, `/fasilitator/sesi/1/materi`, `/fasilitator/sesi/1/rekap`, `/tte/antrean` (3 peran), `/kegiatan/1/keuangan`, `/kegiatan/1/surat` (3 panitia), `/panitia/kegiatan/1/pembelajaran`, `/panitia/kegiatan/1/pendaftar`, `/kegiatan/1/daftar`, `/kegiatan/1/klaim`, `/pendaftaran/1/rtl`, `/sesi/1/tugas`, `/approval/activities`, `/approval/activities/2`, `/super-admin/admins`, `/program`, `/pengumuman`. Axe: **9 halaman** rule `label` (critical) dan **9 halaman** rule `select-name` (critical).
- **Diharapkan**: setiap input/select punya `<label>` atau aria-label bermakna.
- **Acuan**: WCAG 2.1 A/AA 1.3.1, 4.1.2; DESIGN.md (label di atas field).
- **Screenshot**: `docs/ui-review/screens/admin_bgtk/admin-bgtk-activities-create-1280x720.png`, `docs/ui-review/screens/admin_bgtk/admin-bgtk-announcements-1280x720.png`, `docs/ui-review/screens/publik/program-1280x720.png`, `docs/ui-review/screens/pimpinan/tte-antrean-1280x720.png`
- **Saran**: tambahkan `Label`/`aria-label` pada semua field termasuk filter dan checkbox; verifikasi ulang dengan axe.

### DS-07 — Tinggi — Kontras teks di bawah WCAG AA
- **Terukur**: axe (1280): **20 halaman** melanggar `color-contrast`. Pengukuran kontras: **182 elemen** pada 14 pasangan warna gagal (<4,5:1): `#3b6fd4/#ebf0fb` 4,17 (94 elemen), `#15803d/#e3f0e8` 4,26 (badge Valid), `#b45309/#f2e8e1` 4,17 (Diproses), `#e7000b/#fef2f2` 4,36, `#dbeafe/#3b6fd4` 3,9 (teks bantuan beranda), `#3b6fd4/#eef4ff` 4,31, dll. Uji piksel 7 halaman publik (1280) menandai 9 teks: beranda (4,30 / 3,78 / 3,68 / 4,18 / 4,02), `/pengumuman` (3 tanggal 4,46/4,35/4,31), `/login` (label AKSES CEPAT DEMO 4,23). Axe incomplete: 2.861 node (sebagian glass); uji tanpa `backdrop-filter` tidak menambah pelanggaran (0 vs 0 di `/dashboard`).
- **Diharapkan**: teks normal ≥4,5:1; teks besar ≥3:1.
- **Acuan**: WCAG 2.1 AA 1.4.3; palet DESIGN.md.
- **Screenshot**: `docs/ui-review/screens/publik/home-1280x720.png`, `docs/ui-review/screens/publik/pengumuman-1280x720.png`, `docs/ui-review/screens/admin_bgtk/keuangan-1280x720.png`, `docs/ui-review/screens/admin_bgtk/settings-profile-1280x720.png`
- **Saran**: gunakan varian lebih gelap untuk teks atau tint lebih terang untuk badge; perbaiki label demo login & metadata publik.

### DS-08 — Sedang — Lebih dari satu tombol primary per layar
- **Terukur**: **28 role-page** (112 record) dengan >1 tombol primary; `/program` 10, `/pengumuman` 9, `/panitia/kegiatan/1/pendaftar` 4, `/admin-bgtk` & `/keuangan` 2 (`Buat Kegiatan` + `Tinjau kegiatan`).
- **Diharapkan**: satu primary per layar; aksi lain sekunder.
- **Acuan**: DESIGN.md Components "One per screen".
- **Screenshot**: `docs/ui-review/screens/publik/pengumuman-1280x720.png`, `docs/ui-review/screens/publik/program-1280x720.png`, `docs/ui-review/screens/admin_bgtk/admin-bgtk-1280x720.png`
- **Saran**: tetapkan satu CTA utama, ubah sisanya ke secondary/ghost/tautan.

### DS-09 — Tinggi — Tabel tidak menjadi kartu di mobile; overflow kartu/input
- **Terukur**: **9 role-page** menampilkan tabel di 360px: `/tte/antrean` (3 peran, 760px), `/kegiatan/1/kelulusan` (4 peran, 920px), `/kegiatan/3/kelulusan` (1029px), `/super-admin/admins` (448px). Overflow/terpotong pada **22 role-page** (35 record): kartu kelulusan lebih 462px, input+tombol `/fasilitator/sesi/1/materi` melewati kartu (right 448 di viewport 360), `/pimpinan` overflow 47–64px, dll. `/program` pada 768px: horizontal scroll dokumen (docW 895 > clientW 768).
- **Diharapkan**: mobile satu kolom, tabel → kartu, tanpa overflow/horizontal scroll.
- **Acuan**: DESIGN.md Layout (Mobile).
- **Screenshot**: `docs/ui-review/screens/pimpinan/tte-antrean-360x740.png`, `docs/ui-review/screens/panitia_pj/kegiatan-3-kelulusan-360x740.png`, `docs/ui-review/screens/fasilitator/fasilitator-sesi-1-materi-360x740.png`, `docs/ui-review/screens/publik/program-768x1024.png`
- **Saran**: komponen tabel responsif (list/kartu di <sm) untuk antrean TTE, kelulusan, admins; perbaiki lebar input/CTA materi & pimpinan; perbaiki grid `/program` 768.

### DS-10 — Sedang — Warna di luar palet
- **Terukur**: `#2f5fc0` dan `#1e4494` (rail/tombol sidebar/bottom nav; 85 & 43 role-page), `#e8f0fc` (kbd topbar; 80 role-page), `#e7000b`/`#fef2f2`/`#ffe2e2` (peringatan hapus akun `/settings/profile` 4 peran), `#1447e6` (`/panitia/kegiatan/1/penilaian`), `#dbeafe` (teks beranda). Tidak ada ungu (0), tidak ada tema gelap (skema gelap identik, 0 selisih).
- **Diharapkan**: hanya palet DESIGN (primary, chart-active, chart-inactive, background-start/end, text, text-secondary, success, warning, danger + putih/netral).
- **Acuan**: DESIGN.md front matter & "Do not: No new colors".
- **Screenshot**: `docs/ui-review/screens/admin_bgtk/admin-bgtk-1280x720.png`, `docs/ui-review/screens/peserta/settings-profile-1280x720.png`, `docs/ui-review/screens/panitia_pj/panitia-kegiatan-1-penilaian-1280x720.png`
- **Saran**: turunkan warna rail/nav/kbd dari primary palet; ganti warna error ke `#B91C1C`; hapus `#1447e6`/`#dbeafe`.

### DS-11 — Sedang — Token radius, tinggi input, dan permukaan form menyimpang
- **Terukur**: hanya 50 dari 130+ pengukuran input ber-radius 12px; ada 4px, 18px, pill. Tinggi input: 42px (21), 50px (12), 36px (8), 40px (4), 48px (3), 38px (4), 41/30/27/69/74/170px — hanya **22 input 44px**. Kartu glass: 20px (501), 16px (167), 28px (165 wrapper layout), beberapa campuran. **20 role-page** memakai permukaan form putih **60%** padahal DESIGN meminta **92%** untuk form. Semua `.glass-surface` memiliki blur & semi-transparan (0 pelanggaran); tidak ada tabel alpha rendah lain.
- **Diharapkan**: kartu 20px, input 12px & 44px, form/tabel/modal/preview putih 92%.
- **Acuan**: DESIGN.md rounded & Components/Surfaces.
- **Screenshot**: `docs/ui-review/screens/admin_bgtk/admin-bgtk-master-regions-360x740.png`, `docs/ui-review/screens/admin_bgtk/admin-bgtk-activities-create-1280x720.png`, `docs/ui-review/screens/peserta/kegiatan-1-daftar-1280x720.png`
- **Saran**: gunakan komponen Input standar (`h-11 rounded-xl`); ubah permukaan form ke 92%; seragamkan wrapper layout ke radius 20px.

### DS-12 — Sedang — Target sentuh <44px
- **Terukur**: **94 role-page** (viewport 360) memiliki target <44px: tombol ikon `size-10` 40×40 di topbar, avatar 42×42, tombol publik "Masuk"/"Daftar" 36px, "Lihat semua" 40px, input publik 40px.
- **Diharapkan**: semua target sentuh ≥44×44px di mobile.
- **Acuan**: DESIGN.md Layout "touch targets at least 44px".
- **Screenshot**: `docs/ui-review/screens/peserta/dashboard-360x740.png`, `docs/ui-review/screens/publik/home-360x740.png`, `docs/ui-review/screens/publik/pengumuman-360x740.png`
- **Saran**: naikkan tombol ikon/avatar/input menjadi min 44px.

### DS-13 — Sedang — Skip link hilang di halaman publik; urutan heading; label sr-only Inggris
- **Terukur**: 9 halaman publik tanpa skip link: `/`, `/program`, `/program/program-01`, `/pengumuman`, `/pengumuman/pengumuman-01`, `/cek-sertifikat`, `/cek-nuptk-nik`, `/sertifikat/verifikasi/{A1,C3}`. Halaman internal memiliki "Lewati ke konten" `href="#main-content"` (target ada) dan saat difokus tampil fixed 16/16 159×48 outline 2px. Urutan heading tidak urut di `/settings/profile` 4 peran (h1 sr-only "Profile settings").
- **Diharapkan**: semua halaman punya skip link; heading urut; label Indonesia.
- **Acuan**: WCAG 2.1 AA 2.4.1, 1.3.1, 2.4.6.
- **Screenshot**: `docs/ui-review/screens/publik/home-1280x720.png`, `docs/ui-review/screens/admin_bgtk/settings-profile-1280x720.png`
- **Saran**: tambahkan skip link di `PublicLayout`; rapikan heading settings (h1 terlihat di kiri atas).

### DS-14 — Sedang — Enum mentah tampil di antarmuka
- **Terukur**: 8 nilai mentah pada 12 role-page: `pending_approval` (4 halaman), `active_participant` (3), `surat_pemanggilan` (3), `pending_tte` (3), `admin_bgtk` & `plh_pimpinan` (`/admin-bgtk/accounts`), `uang_harian` & `honor_fasilitator` (`/kegiatan/1/keuangan`). PRD mendefinisikan 13 label status.
- **Diharapkan**: label Indonesia + badge pill bertint sesuai DESIGN.
- **Acuan**: PRD label status; DESIGN.md Status badges; Prompt audit.
- **Screenshot**: `docs/ui-review/screens/pimpinan/approval-activities-1280x720.png`, `docs/ui-review/screens/admin_bgtk/admin-bgtk-accounts-1280x720.png`, `docs/ui-review/screens/keuangan/kegiatan-1-keuangan-1280x720.png`, `docs/ui-review/screens/panitia_pj/kegiatan-1-surat-1280x720.png`
- **Saran**: peta label bersama untuk semua enum; jangan render nilai mentah.

### DS-15 — Sedang — Dialog Bantuan: fokus tidak masuk, Esc tidak menutup
- **Terukur**: setelah klik "Bantuan" (DOM click, terhidrasi), `[role=dialog][aria-modal=true]` terbuka tetapi `document.activeElement` bukan elemen di dialog (tetap pemicu/BODY); satu-satunya focusable adalah "Tutup". `keydown` Escape tidak menutup dialog. Tutup via tombol berhasil. Catatan: pengujian Tab/Esc lewat `page.keyboard` tidak menghasilkan event di sesi MCP (0 event) → perlu verifikasi keyboard nyata.
- **Diharapkan**: fokus masuk, terkunci, Esc menutup, fokus kembali ke pemicu.
- **Acuan**: WCAG 2.1 AA 2.1.2, 2.4.3; Prompt audit (keyboard).
- **Screenshot**: `docs/ui-review/screens/peserta/dashboard-1280x720.png`
- **Saran**: gunakan komponen Dialog reka-ui dengan manajemen fokus bawaan dan uji dengan keyboard nyata.

### DS-16 — Sedang — Logout lalu Back menampilkan halaman dari cache
- **Terukur**: login peserta → `/kegiatan-saya` → Keluar (redirect `/`) → `goBack()`: URL kembali `/kegiatan-saya` dengan DOM & judul lengkap; reload langsung ke `/login`. Header respons HTML terautentikasi: `Cache-Control: no-cache, private` (tanpa `no-store`).
- **Diharapkan**: halaman terautentikasi tidak tampil setelah logout.
- **Acuan**: Prompt audit (Back setelah logout).
- **Screenshot**: data event di `docs/ui-review/raw/peserta.json` (tidak ada screenshot khusus).
- **Saran**: `Cache-Control: no-store` untuk respons terautentikasi, `router.replace` saat logout, atau reload pada `pageshow.persisted`.

### DS-17 — Rendah — Topbar selalu "Dashboard"
- **Terukur**: pada `/kegiatan-saya`, `/admin-bgtk`, `/keuangan`, `/fasilitator/sesi`, `/settings/profile`, label topbar di sebelah tombol ciut tertulis "Dashboard". Halaman 403 juga "Dashboard".
- **Diharapkan**: label mengikuti halaman/breadcrumb aktif.
- **Acuan**: DESIGN.md Layout; konsistensi navigasi.
- **Screenshot**: `docs/ui-review/screens/peserta_kosong/kegiatan-saya-1280x720.png`, `docs/ui-review/screens/keuangan/keuangan-1280x720.png`, `docs/ui-review/screens/errors/super-admin-1280x720.png`
- **Saran**: teruskan judul halaman/breadcrumb ke header.

### DS-18 — Rendah — Rail sidebar: wrapper 84 vs rail 72; konflik "No sidebar"
- **Terukur**: tombol ciut mengubah rail 232 → 72 → 232 (diverifikasi via DOM click setelah hidrasi; cookie `sidebar_state` tersimpan). Saat ciut wrapper sidebar 84px sementara rail 72px (selisih 12px). DESIGN.md menulis desktop tanpa sidebar. Warna rail `#1E4494/#2F5FC0` di luar palet.
- **Diharapkan**: selaras dengan acuan atau perbarui DESIGN.md; tanpa celah lebar.
- **Acuan**: DESIGN.md Layout "No sidebar"; catat konflik.
- **Screenshot**: `docs/ui-review/screens/admin_bgtk/admin-bgtk-1440x900.png`, `docs/ui-review/screens/admin_bgtk/admin-bgtk-360x740.png`
- **Saran**: putuskan desain final, perbarui DESIGN.md, perbaiki wrapper 84→72.

### DS-19 — Info — Cakupan: 403 sah; 2 rute uji tidak valid (bukan bug aplikasi)
- **Terukur**: 14 role-page 403 karena pembatasan peran yang sah: `/tte/antrean` & `/kegiatan/1/keuangan` (panitia_*), `/kegiatan/1/surat` (panitia_keuangan), `/pendaftaran/1/hasil-kelulusan` (panitia_pj), `/kegiatan/3/kelulusan`, `/kegiatan/1/surat`, `/kegiatan/1/keuangan` (pimpinan), `/super-admin` (errors). 404 rute uji: `/kegiatan/1/pendaftar` (3 panitia; path benar `/panitia/kegiatan/1/pendaftar`, `pages.mjs` sudah dikoreksi) dan `/panitia/survei/1/hasil` (seed belum punya assessment survei).
- **Diharapkan**: matriks uji memakai path & fixture benar.
- **Acuan**: Prompt audit (halaman × peran berhak).
- **Screenshot**: `docs/ui-review/screens/panitia_anggota/tte-antrean-1280x720.png`, `docs/ui-review/screens/pimpinan/kegiatan-1-surat-1280x720.png`
- **Saran**: jalankan ulang setelah koreksi; tambahkan fixture survei.

### DS-20 — Info — 2FA wajib belum teruji; akun demo lokal
- **Terukur**: `EnsureMandatoryTwoFactor` hanya aktif di production; semua akun demo dengan `two_factor_confirmed_at` punya `two_factor_secret = NULL`, sehingga login tidak pernah memunculkan `TwoFactorChallenge`. Halaman Security menampilkan alur setup 2FA (masih Inggris) yang tidak teruji end-to-end. "Akses Cepat Demo" di `/login` dibatasi `app()->environment('local')`; `POST /demo-login` abort 404 di luar local. `/settings/security` memerlukan konfirmasi kata sandi (berhasil diuji untuk super_admin & peserta).
- **Diharapkan**: alur 2FA/passkey teruji; data demo tidak pernah muncul di produksi.
- **Acuan**: PRD keamanan; Prompt audit (OTP/passphrase tidak tampil).
- **Screenshot**: `docs/ui-review/screens/super_admin/settings-security-1280x720.png`, `docs/ui-review/screens/publik/login-1280x720.png`
- **Saran**: tambahkan test 2FA di lingkungan production-like; pastikan seeder demo tidak berjalan di produksi.

---

## 4. Akar masalah teratas

1. **Controller & otorisasi belum lengkap / fixture belum siap** — panggilan `authorize()` yang tidak ada, relasi `TaskDefinition::submissions()` yang hilang, dan `activityId` null pada sesi menjadi penyebab 7 halaman 500 (DS-01). Ini juga sumber beberapa 403/404 yang perlu dibedakan dari bug.
2. **Penanganan galat terikat pada layout aplikasi** — `Error.vue` tidak didaftarkan sebagai layout mandiri dan exception render tidak membawa shared props, sehingga `NavUser.vue` crash dan halaman 404/419/429/500 kosong (DS-02). 500 di lokal juga membocorkan detail debug.
3. **Konfigurasi navigasi terpisah dari peta rute & DESIGN.md** — `role-menu.ts` dan `utilityMenu` berisi href duplikat (`/panitia` ×4, `/kegiatan-saya` ×2), anchor `#notifikasi` tanpa target, `/help` tanpa route, dan susunan menu internal tidak mengikuti DESIGN.md (DS-04, DS-17, DS-18).
4. **Tidak ada komponen primitif yang dipakai konsisten** — halaman menulis kelas manual (`input.rounded.border.p-2`, `rounded-xl`, `h-10`, `bg-white/60`, warna hex langsung) sehingga radius/tinggi/alpha/warna/primary button/target sentuh menyimpang (DS-06–DS-12). Tabel desktop dipakai ulang di mobile tanpa varian kartu (DS-09).
5. **Lokalisasi belum tuntas** — sisa halaman starter kit (settings, 2FA, passkeys, delete account), label sr-only, `APP_NAME=Laravel`, dan enum mentah dari backend (DS-05, DS-13, DS-14, DS-17).
6. **SSR/hydration belum stabil** — ID reka-ui & ikon lucide dirender berbeda antara server dan klien sehingga semua halaman internal mengeluarkan error hydration (DS-03).

---

## 5. Penilaian visual rubrik 0/1/2

Metode: skor per **halaman × peran × viewport**, diturunkan dari metrik otomatis ditambah pemeriksaan mata pada sampel screenshot (beranda 360/1280, login, program 768, dashboard peserta & peserta kosong, admin BGTK, keuangan, panitia, kegiatan/kelulusan, TTE antrean, settings profile/security, error 403/404/419/429). Semua 435 screenshot dapat dilihat di `docs/ui-review/screens/`; tabel lengkap 106 role-page × 4 viewport + path screenshot ada di [`rubric.md`](./rubric.md).

- **0** = gagal/blank (500, 404 error blank) atau horizontal scroll.
- **1** = tampil namun ada temuan khusus halaman (overflow, tabel bukan kartu di mobile, input tanpa label, axe/kontras non-global, teks Inggris/enum mentah, >1 primary, form 60%, warna luar palet halaman, target sentuh <44px, tanpa skip link, heading, hScroll).
- **2** = tampil dan bebas temuan khusus halaman. Temuan global (rail luar palet, ikon topbar 40px, hydration) dicatat di atas dan tidak menurunkan skor.

Distribusi pada 352 record yang dinilai: **64 skor 2 (18,2%)**, **252 skor 1 (71,6%)**, **36 skor 0 (10,2%)**. 72 record N/A (14 role-page 403 × 4 + 4 role-page 404 rute uji × 4).

| Peran | Skor 0 | Skor 1 | Skor 2 |
|---|---|---|---|
| publik | – | 36 | 8 |
| peserta | 8 | 33 | 15 |
| peserta_kosong | – | 2 | 6 |
| panitia_pj | 20 | 28 | 12 |
| panitia_ketua | – | 10 | 2 |
| panitia_anggota | – | 10 | 2 |
| panitia_keuangan | – | 6 | 2 |
| fasilitator | – | 24 | – |
| admin_bgtk | – | 33 | 7 |
| super_admin | – | 10 | 10 |
| keuangan | – | 12 | – |
| ppk | – | 4 | – |
| ppspm | – | 4 | – |
| bendahara | – | 4 | – |
| pimpinan | – | 16 | – |
| kepala_balai | – | 8 | – |
| plh | – | 12 | – |
| errors | 8 | – | – |

Halaman yang lolos skor 2 di keempat viewport: `/settings/security` (3 peran), `/login`, `/register`.

### Yang sudah baik secara visual
- Palet biru lembut, gradien latar `#EEF4FF → #DCEAFB`, gelombang langit, kartu kaca blur 16px, dan font **Plus Jakarta Sans** termuat di semua halaman 200; `html lang="id"` pada seluruh 361 record halaman 200.
- Tidak ada permintaan HTTP gagal (4xx/5xx) pada halaman berstatus 200; tidak ada gambar rusak/alt kosong; tidak ada NIK/URL sensitif di DOM; input sandi bermode `password` (passphrase/OTP tidak tampil).
- Pesan galat login berbahasa Indonesia ("Email atau kata sandi salah. Jika terlalu banyak percobaan, tunggu sebentar lalu coba lagi."). Submit form kosong memakai validasi native browser (`input:invalid`), belum ada pesan galat per-field kustom yang seragam di semua form.
- Judul halaman di kiri dan tombol aksi utama di kanan terlihat pada sampel screenshot dashboard/kelola (admin, keuangan, panitia) — belum diukur otomatis untuk seluruh halaman.
- Bottom nav maksimal 5 item; rail desktop dapat diciutkan 232↔72 setelah hidrasi; skip link internal berfungsi dan terlihat saat fokus; `prefers-reduced-motion: reduce` menekan durasi transisi ke ~0s; glass tetap terbaca tanpa `backdrop-filter`.
- Empty state peserta kosong (`/dashboard`, `/kegiatan-saya`) jelas: pesan "Belum ada pendaftaran kegiatan", CTA "Lihat Katalog Program", dan kartu angka 0.
- Halaman 403 untuk pengguna login dirender rapi (judul, h1, tombol "Kembali" pill), meski memakai kerangka aplikasi (DS-02).

### Kepatuhan token (terukur)
| Token | Acuan | Aktual |
|---|---|---|
| Kartu | 20px | 20px (501), 16px (167), 28px (165 wrapper) |
| Input | 12px, 44px | 12px (50), 4px (18), 18px (8); tinggi 44px (22), 42px (21), 50px (12), 36px (8), 40px (4), 48px (3), lain-lain |
| Form/tabel/modal | putih 92% | form 60% di 20 role-page; glass surface lain sesuai |
| Tombol primary | 1/layar | >1 di 28 role-page |
| Warna | 10 warna palet | tambah `#2f5fc0`, `#1e4494`, `#e8f0fc`, `#e7000b`, `#fef2f2`, `#ffe2e2`, `#1447e6`, `#dbeafe` |
| Target sentuh | ≥44px | <44px di 94 role-page (360) |
| Menu peserta | 5 item | 8 item (2 aktif ganda) |
| Menu internal | 6 sektor | bervariasi; Notifikasi & Bantuan mati |

---

## 6. Tidak dapat diverifikasi otomatis

- **Keyboard nyata** (Tab/Shift+Tab/Esc/Enter): sesi Playwright MCP tidak menerima event keyboard (0 event pada listener); manajemen fokus hanya bisa dibuktikan sebagian via `document.activeElement`. Perlu uji manual atau runner Playwright penuh.
- **State loading/disabled/progress**: snapshot diambil saat halaman tenang; hanya empty state yang terverifikasi. Perlu interaksi nyata/mock jaringan.
- **F5 saat formulir terisi** (preservasi isian) tidak diuji; F5 setelah logout diverifikasi.
- **Alur 2FA/TOTP/passkey** dan konfirmasi kata sandi end-to-end tidak diuji (secret 2FA kosong; `otplib` tidak diizinkan).
- **Alur destruktif/konfirmasi** (hapus akun, cabut sertifikat, tanda tangan TTE dengan passphrase) tidak dieksekusi; hanya tampilan yang diperiksa.
- **Screen reader nyata, zoom 200%/400%, forced-colors** tidak diuji.
- **Kontras piksel** hanya dilakukan pada 7 halaman publik (1280); temuan kontras internal berasal dari axe/computed-style dan perlu konfirmasi visual satu per satu.
- **503** tidak dapat dipicu tanpa menghentikan layanan; **429** diuji via 33 permintaan verifikasi sertifikat.
- **Posisi judul kiri + tombol utama kanan** belum diukur otomatis untuk seluruh halaman; hanya diverifikasi pada sampel screenshot.
- **Pesan galat per-field & status wajib** hanya diverifikasi pada form login (pesan Indonesia; validasi kosong native browser); form lain tidak disubmit dengan data tidak valid.
- Respons 500 diuji di lokal dengan `APP_DEBUG=true`; perilaku produksi (Error 500 generik) belum teruji.

---

## 7. Baseline & reproduksibilitas

- Baseline visual: `docs/ui-review/baseline/` berisi 44 screenshot kunci (1280×720 & 360×740 untuk halaman utama tiap peran, program, login, verifikasi sertifikat, settings) + `manifest.json` berisi **SHA-256 dan ukuran seluruh 435 screenshot**.
- `npm run test:design` **belum tersedia**: `@playwright/test`, `@axe-core/playwright`, dan `otplib` tidak dipasang sesuai instruksi (*gunakan MCP yang sudah ada*), dan `package.json` tidak diubah. Karena itu **pengulangan 3× oleh runner otomatis belum dijalankan**; yang tersedia adalah harness MCP + data mentah + baseline hash.
- Artefak di `tests/e2e/design/`: `pages.mjs` (rencana halaman × peran; path panitia sudah dikoreksi), `page-audit.js`, `build-runner.mjs`, `rules.ts`, `seed-audit-data.php`, `extract-raw.py`, `analyze.py`, `vendor/axe.min.js`, `.runners/` (kode MCP ter-generate — artefak audit, bukan test mandiri).
- Langkah mengaktifkan runner setelah izin pemasangan: (1) `npm i -D @playwright/test @axe-core/playwright`; (2) tambahkan skrip `test:design` di `package.json`; (3) daftarkan spec yang memakai `pages.mjs` + `page-audit.js` + axe dari `vendor/axe.min.js`; (4) jalankan 3× dan bandingkan screenshot dengan `baseline/` (toleransi piksel), atau bandingkan hash manifest. Detail ada di `tests/e2e/design/README.md`.
- Data mentah: `docs/ui-review/raw/<peran>.json` — 424 record berisi `checks` (layout, style, contrastIssues, a11y, content), `axe`, `dark`, `events` (console/http/pageerror), dan path screenshot.
- Catatan artefak lama: file `before-*`/`after-*` di `docs/ui-review/` berasal dari audit sebelumnya dan tidak dihapus.

---

## 8. Prioritas perbaikan yang disarankan

1. Perbaiki 7 controller/halaman 500 dan handler galat (DS-01, DS-02) — dampak terbesar, termasuk keamanan informasi debug.
2. Jadikan `Error.vue` mandiri untuk semua status dan uji 403/404/419/429/500/503.
3. Rapikan `role-menu.ts` & tautan mati (DS-04), lalu selaraskan menu internal/peserta dengan DESIGN.md.
4. Standarkan komponen Input/Label/Button/Table/Surface dan ganti token warna/radius/alpha yang menyimpang (DS-06–DS-12).
5. Terjemahkan sisa halaman Inggris, enum mentah, `APP_NAME`, topbar (DS-05, DS-14, DS-17).
6. Perbaiki hydration mismatch (DS-03), lalu jalankan ulang axe/audit setelah pemasangan runner diizinkan.
