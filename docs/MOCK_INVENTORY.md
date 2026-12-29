# Inventaris Data Tiruan (Mock Inventory)

Tanggal audit: 2026-12-22
Lingkup: `app/`, `database/`, `resources/js/` (kecuali `resources/js/actions` & `resources/js/routes` hasil generate Wayfinder), `routes/`, `tests/`.
Mode: Fase A — hanya baca, tidak ada perubahan kode.

## Klasifikasi

| Kode | Arti | Kebijakan |
| --- | --- | --- |
| **A** | Data bisnis tiruan / placeholder yang menutupi data asli | **Wajib diganti** ke DB via Service/Action + Resource/DTO; mock dihapus setelah test terbukti |
| **B** | Adapter layanan eksternal (Dapodik, OCR, BSrE/TTE, WhatsApp, email) | Boleh Mock/Fake **hanya** di local/testing; wajib guard environment + test bukti tidak aktif di production |
| **C** | Seeder/factory/demo lokal dan alat bantu lokal | Boleh, hanya local/testing; seeder produksi hanya data acuan |
| **UI** | Copy/label/navigasi/komponen contoh (bukan data bisnis) | Boleh dipertahankan; dicatat agar tidak salah dianggap mock bisnis |

## Ringkasan Jumlah Temuan

| Kategori | Jumlah | Keterangan |
| --- | --- | --- |
| A — data bisnis tiruan | 15 lokasi | 3 kelas Mock, 4 controller publik, 2 controller OTP/GTK, 5 halaman Vue, 1 halaman integrasi |
| B — adapter eksternal | 6 | `MockDapodikService`, `MockOcrService`, `FakeSigner`, `BsreSigner` (stub), `TteSigningService`, `AppServiceProvider` (binding) |
| C — seeder/factory/demo | 7 | `DatabaseSeeder`, `GraduationDemoSeeder`, `FinanceFoundationSeeder`, `DemoAccountDirectory`, `UserFactory`, demo login, fixture e2e |
| UI — copy/statis non-bisnis | 5 | `Styleguide.vue`, `Dashboard.vue` (shortcut), label status, FAQ/kontak beranda, komponen UI |
| Test tooling | 2 | `tests/e2e/design/audit-fixtures.json`, `tests/e2e/design/seed-audit-data.php` |

Total file cocok pola mock/demo: **17 file**.
- `app/` 14 file
- `tests/` 3 file

## Perintah Grep dan Hasil

```bash
# 1) Kelas mock / fake / direktori akun demo
grep -rlnE "ProgramsMock|AnnouncementsMock|PublicHomeMock|MockDapodikService|MockOcrService|FakeSigner|DemoAccountDirectory" app routes tests resources/js
# Hasil: 17 file (14 app + 3 tests)

# 2) Kode uji / passphrase hardcoded
grep -rlnE "SASARAN123|TIDAK123|BLOKIR123|123456" app resources/js tests
# Hasil: 9 file (EligibilityController, OtpVerificationController, Eligibility/Index.vue,
#         AdminBgtk/ActivityApproval.vue, AdminBgtk/ActivityReview.vue, Pimpinan/Dashboard.vue,
#         auth/Register.vue [contoh format HP], tests/Feature/Auth/RegistrationTest.php,
#         tests/e2e/design/seed-audit-data.php)

# 3) Teks placeholder di halaman
grep -rnE "segera|akan tersedia|belum tersedia|tahap berikutnya|Uji koneksi tiruan|Kode tiruan" resources/js app
# Hasil: Welcome.vue, Finance/Index.vue, SuperAdmin/Integrations.vue, OtpVerificationController.php

# 4) Binding Mock di provider
grep -rn "Mock" app/Providers
# Hasil: AppServiceProvider.php baris 36-37 — bind DapodikService & OcrService TANPA guard environment

# 5) Seeder & factory
ls database/seeders database/factories
# Hasil: 3 seeder (DatabaseSeeder, GraduationDemoSeeder, FinanceFoundationSeeder), 1 factory (UserFactory)
```

## A. Data Bisnis Tiruan (Wajib Diganti)

| # | Lokasi | Halaman / Fitur | Sumber tiruan | Tabel padanan | Tindakan |
| --- | --- | --- | --- | --- | --- |
| A1 | `app/Support/Mock/ProgramsMock.php` | `/program`, `/program/{id}` | 8 program statis (judul, jenis, mode, jenjang, wilayah, status `dibuka/penuh/ditutup/belum dibuka`, kuota, jadwal, syarat) | `activities` (+ `activity_committees`, `activity_classes`, `class_sessions`) | Hapus setelah `ProgramsController` membaca `activities` berstatus tayang; filter/paginasi server; status publik dipetakan dari `status`/`approval_status` + tanggal pendaftaran |
| A2 | `app/Support/Mock/AnnouncementsMock.php` | `/pengumuman`, `/pengumuman/{id}` | 8 pengumuman statis + lampiran contoh `Panduan Pendaftaran.pdf` | `announcements` (sudah ada, admin CRUD sudah berjalan) | Ganti `AnnouncementsController` ke `announcements` berstatus published, urut `published_at`/`pinned`; hapus mock & lampiran palsu |
| A3 | `app/Support/Mock/PublicHomeMock.php` | `/` (Welcome) | 3 program, 4 statistik (`48`, `3.240`, `12`, `94%`), 3 pengumuman, langkah, 3 FAQ | `activities`, `applications`, `certificates`, `announcements`; steps/FAQ = konten statis | Statistik & program/pengumuman dari DB (agregat); langkah & FAQ boleh tetap statis sebagai copy; hapus mock |
| A4 | `app/Http/Controllers/ProgramsController.php` | `/program`, `/program/{id}` | Query `where('status','approved')` tidak cocok dengan nilai status nyata (`draft/pending_approval/open/ongoing/completed`), sehingga **selalu fallback ke ProgramsMock**; `show()` selalu mock | `activities` (visibilitas publik: `approval_status=approved` dan `status` open/ongoing/completed) | Perbaiki query, route model binding/ID nyata, Resource/DTO, filter & paginasi server; hapus fallback |
| A5 | `app/Http/Controllers/AnnouncementsController.php` | `/pengumuman`, `/pengumuman/{id}` | Selalu `AnnouncementsMock` | `announcements` | Pakai Eloquent/Query builder published + paginasi; hapus mock |
| A6 | `app/Http/Controllers/PublicHomeController.php` | `/` | Selalu `PublicHomeMock::data()` | agregat tabel nyata | Ganti dengan Service/Action agregat; Resource/DTO |
| A7 | `app/Http/Controllers/EligibilityController.php` | `/cek-nuptk-nik` (GET/POST, publik) | Kode statis `SASARAN123`, `TIDAK123`, `BLOKIR123`; `remainingAttempts` statis (3/2/0) | `gtk_checks`, `otp_verifications`, `DapodikService` + RateLimiter | Gabungkan/unifikasi ke alur `/cek-gtk` ber-OTP; kode statis dihapus; rate limit nyata per akun+IP; simpan hasil ke `gtk_checks` terenkripsi & audit |
| A8 | `resources/js/pages/Eligibility/Index.vue` | `/cek-nuptk-nik` | Chip kode uji `['SASARAN123','TIDAK123','TIDAKADA123','BLOKIR123']` | — | Hapus bersama A7 (redirect/410 atau arahkan ke `/cek-gtk`) |
| A9 | `app/Http/Controllers/OtpVerificationController.php` | `/otp`, `/verifikasi-otp` | Kode OTP `123456` (local/testing), `destination` hardcoded `08••••••1234`, pesan `Kode tiruan siap dikirim...`; tabel `otp_verifications` belum dipakai | `otp_verifications`, adapter WA/email | Service OTP nyata: hash kode, expiry, attempt counter, channel, resend; adapter WA/SMTP hanya local/testing; hapus kode statis; destination dari profil user |
| A10 | `resources/js/pages/Welcome.vue` | `/` | Form cek sertifikat hanya placeholder `"Fitur verifikasi akan tersedia pada tahap berikutnya"`; tautan "Lihat semua" `#program`; kartu program mengarah ke register | route `/cek-sertifikat` & `/program` sudah ada | Arahkan form ke `/cek-sertifikat`, tautan ke `/program`, tombol daftar ke detail program; hapus teks placeholder |
| A11 | `resources/js/pages/Pimpinan/Dashboard.vue` | `/pimpinan` | Fallback passphrase `'123456'` pada approve kegiatan/seleksi & TTE sertifikat; catatan return & alasan cabut statis | endpoint approval/TTE existing | Hapus fallback passphrase; wajib isi manual (tanpa simpan); jadikan form catatan/alasan nyata |
| A12 | `resources/js/pages/AdminBgtk/ActivityApproval.vue`, `ActivityReview.vue` | `/approval/activities*` | Fallback passphrase `'123456'` | endpoint approval existing | Hapus fallback; validasi passphrase wajib di server |
| A13 | `resources/js/pages/Finance/Index.vue` | `/kegiatan/{activity}/keuangan` | Teks `"Form input penerima keuangan segera."` | `financial_profiles` (tabel + endpoint `profile`, `verifyProfile`, `revealProfile` sudah ada) | Bangun form penerima (rekening/NPWP tersamar), verifikasi & reveal ber-Policy/audit; hapus teks placeholder |
| A14 | `resources/js/pages/SuperAdmin/Integrations.vue` | `/super-admin/integrations` | Teks statis `"Dapodik · OCR · BSrE · WhatsApp · Email / Mode manual aktif · Uji koneksi tiruan"`; props `integrations` diabaikan | `integration_settings` | Tampilkan status integrasi nyata; tambah endpoint ubah mode manual & uji koneksi; hubungkan adapter (B3) |
| A15 | `resources/js/pages/Styleguide.vue` | `/styleguide` | `12`, `1.248`, `94%`, `Data contoh`, tabel contoh | — | Bukan data bisnis; pertahankan sebagai halaman contoh komponen (beri label "contoh") |

Catatan turunan: `Programs/Index.vue`, `Programs/Show.vue`, `Announcements/Index.vue`, `Announcements/Show.vue` masih mengandalkan field mock (`content`, `summary`, `attachments`, label status mock); ikut diperbarui saat A1/A2 diganti.

## B. Adapter Eksternal (Boleh Mock/Fake di local/testing)

| # | Lokasi | Fungsi | Kondisi sekarang | Tindakan |
| --- | --- | --- | --- | --- |
| B1 | `app/Services/MockDapodikService.php` | Cek NUPTK/NIK ke Dapodik | Return statis: `1111…` eligible (Siti Aminah), `2222…` ineligible, `3333…` outage | Pertahankan sebagai adapter local/testing; ikat hanya di local/testing; production pakai adapter resmi atau mode manual/tolak dengan jelas + test bukti binding |
| B2 | `app/Services/MockOcrService.php` | Ekstraksi KTP | Return `['name'=>'','nik'=>'']`; **tidak dipakai controller mana pun** (OCR belum terhubung) | Pertahankan sebagai adapter local/testing; lengkapi alur unggah KTP + adapter OCR nyata; guard environment |
| B3 | `app/Services/FakeSigner.php` | TTE palsu | `abort_unless(local/testing)`; watermark `CONTOH - TIDAK SAH` | Sudah ada guard; tambah test bukti nonaktif di production |
| B4 | `app/Services/BsreSigner.php` | TTE BSrE resmi | Stub: selalu gagal `Adapter BSrE belum dihubungkan` | Implementasi adapter resmi atau mode manual; jangan pernah pakai fake di production |
| B5 | `app/Services/TteSigningService.php` | Pemilih signer | `defaultMode()`: `fake` di local/testing, `bsre` di production | Pertahankan; tambah test mode production tidak jatuh ke fake |
| B6 | `app/Providers/AppServiceProvider.php` | Binding container | **Melanggar aturan**: `bind(DapodikService→MockDapodik)`, `bind(OcrService→MockOcr)` tanpa cek environment | Pindahkan binding ke kondisi `local/testing`; production pakai adapter resmi/manual; tambah test regresi |

Catatan: `NotificationDispatchService` hanya menulis notifikasi dalam aplikasi; belum ada adapter WhatsApp/email nyata dan tabel `notification_logs` belum ditulis. `IntegrationSetting` (kredensial encrypted) sudah ada tetapi belum ada service/toggle/uji koneksi. `BsreSigner`/`OcrService` belum terhubung ke alur.

## C. Seeder, Factory & Demo Lokal

| # | Lokasi | Isi | Guard | Tindakan |
| --- | --- | --- | --- | --- |
| C1 | `database/seeders/DatabaseSeeder.php` | 12 akun demo (`DemoAccountDirectory`), password `DEMO_PASSWORD` default `password`, 2 kegiatan, sesi, pendaftaran, presensi, tugas, pagu, klaim, master contoh (Kota Bandung, SD, SBM, pajak), `integration_settings`, template surat/sertifikat | `local/testing` | Pisahkan seeder produksi (data acuan: wilayah, jenjang, template resmi, tarif/pajak resmi) dari seeder demo; idempoten; hapus data master demo dari produksi |
| C2 | `database/seeders/GraduationDemoSeeder.php` | Kegiatan demo kelulusan + peserta/nilai | `local` | Pertahankan; idempoten; jangan pernah dipanggil di production |
| C3 | `database/seeders/FinanceFoundationSeeder.php` | Tarif SBM & aturan pajak demo | `local` | Pertahankan untuk local; data resmi harus diisi Keuangan (keputusan user) |
| C4 | `app/Support/DemoAccountDirectory.php` | Daftar 12 akun demo + mapping dashboard | Dipakai `DatabaseSeeder`, `DemoLoginController` (`abort_unless local`), `FortifyServiceProvider` (hanya local) | Pertahankan hanya untuk local; sudah guard; pastikan test non-local (sudah ada di `DemoRoleAccessTest`) |
| C5 | `database/factories/UserFactory.php` | Hanya factory `User` | — | Tambah factory untuk model lain agar test tidak bergantung data manual/mock |
| C6 | `resources/js/pages/auth/Login.vue` + `FortifyServiceProvider` | Dropdown akun demo | Hanya `local` | Pertahankan; test sudah membuktikan non-local tidak tampil/404 |
| C7 | `tests/e2e/design/audit-fixtures.json`, `tests/e2e/design/seed-audit-data.php` | Fixture alat audit desain | Tooling test | Bukan data aplikasi; boleh dipertahankan di folder test |

## UI Statis Non-Bisnis (Boleh Dipertahankan)

| Lokasi | Isi | Klasifikasi |
| --- | --- | --- |
| `resources/js/pages/Dashboard.vue` | `roleShortcuts` (daftar tautan per peran) + default statistik 0 | Navigasi/empty default |
| `resources/js/pages/Styleguide.vue` | Contoh kartu, badge, tabel | Halaman contoh komponen |
| `resources/js/pages/Welcome.vue` | Langkah pendaftaran, FAQ, kontak `info@bgtk...`, `(061) 123-4567` | Copy; kontak sebaiknya dari konfigurasi |
| `resources/js/components/*` | `StatusBadge`, `EmptyState`, dll. | Komponen UI |
| `resources/js/pages/Programs/*`, `Announcements/*` | Label pemetaan status | Ikut disesuaikan saat data DB |

## Temuan Risiko Terkait Mock

1. **Pelanggaran aturan AGENT_RULES**: `MockDapodikService` & `MockOcrService` terikat di semua environment (`AppServiceProvider`).
2. **Passphrase fallback `'123456'`** di 3 halaman (Pimpinan, ActivityApproval, ActivityReview) melemahkan kontrol TTE; wajib dihapus.
3. **Halaman publik 100% mock**: beranda, daftar program, detail program, pengumuman, dan `/cek-nuptk-nik` — tidak membaca DB sama sekali (kecuali fallback program).
4. **Dua alur cek GTK**: `/cek-gtk` (DapodikService + rate limiter + OTP gate) vs `/cek-nuptk-nik` (kode statis, tanpa OTP). Perlu konsolidasi.
5. **OTP belum nyata**: kode `123456` local/testing, tabel `otp_verifications` tidak terpakai, destination statis.
6. **Integrasi Super Admin tiruan**: halaman hanya teks; tidak ada toggle/manual mode/uji koneksi, padahal tabel & model ada.
7. **Placeholder fitur**: form cek sertifikat beranda, form penerima keuangan; fitur sebenarnya sudah tersedia via route.
8. **Tidak ada factory selain User** → test baru akan cenderung menulis data manual atau bergantung seeder.

## Kriteria Selesai Fase B (untuk verifikasi nol temuan)

- `grep -rlnE "ProgramsMock|AnnouncementsMock|PublicHomeMock" app resources/js routes` → kosong.
- `grep -rnE "SASARAN123|TIDAK123|BLOKIR123|'123456'|123456" app resources/js` → kosong (kecuali fixture test lokal).
- `grep -rnE "segera|tahap berikutnya|tiruan" resources/js/pages` → kosong untuk fitur yang sudah tersedia.
- Test Pest baru membuktikan binding Mock hanya local/testing dan route publik membaca DB.
