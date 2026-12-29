# Backend TODO

- Tambahkan kolom `phone` pada data user.
- Tambahkan kolom `privacy_accepted_at` untuk menyimpan bukti persetujuan kebijakan privasi.
- Setelah registrasi Fortify berhasil, arahkan ke alur OTP `/verifikasi-otp` setelah backend OTP tersedia.
- Ganti OTP tiruan dengan provider OTP nyata melalui WhatsApp/email; simpan hash kode, expiry, channel, attempt counter, dan audit.
- Tambahkan middleware `verified.otp` untuk mencegah akses halaman peserta sebelum verifikasi OTP selesai.
- Tentukan integrasi OTP dengan verifikasi email Fortify; saat ini keduanya terpisah dan tidak saling menggantikan.
- Integrasikan `DapodikService` dengan API Dapodik resmi; ganti `MockDapodikService` di local/testing.
- Enkripsi NIK/NUPTK saat penyimpanan; jangan log atau expose nilai utuh.
- Simpan hasil cek GTK, sumber, waktu, status, dan audit trail dengan kebijakan retensi.
- Validasi data manual dan simpan status `menunggu verifikasi panitia`.
- Validasi server-side `phone`: format nomor HP Indonesia, panjang 8–15 digit, normalisasi format.
- Simpan persetujuan privasi (`privacy_accepted_at`) beserta waktu persetujuan.
- Validasi server-side persetujuan privasi wajib bernilai benar saat registrasi.
- Tambahkan aturan password confirmation tetap di backend.
- Jangan mempercayai validasi frontend sebagai kontrol keamanan.
- Wajibkan 2FA untuk role `Super Admin`, `Admin BGTK`, `Keuangan`, dan `Pimpinan/Plh` pada middleware/server.
- Tolak akses role wajib-2FA sebelum konfigurasi dan verifikasi 2FA selesai.
- Simpan audit aktivasi, konfirmasi, recovery-code regeneration, dan percobaan challenge.
- Buat tabel `announcements`: judul, slug/id, kategori, ringkasan, isi, tanggal publikasi, status, pinned, lampiran, author, timestamps.
- Buat modul kelola pengumuman untuk Admin BGTK: CRUD, publikasi, pin/unpin, kategori, dan lampiran.

## Prompt 1 — E-Sertifikat, Verifikasi Publik, Pencabutan
- Sertifikat kini memakai `tte_documents` (`doc_type=sertifikat`) dengan `render_status` (`queued|rendered|failed`), `rendered_at`, `render_error`, dan `reissue_of_id`.
- Render PDF berjalan lewat job `RenderDocumentPdf` (DomPDF + QR `bacon/bacon-qr-code`); pastikan worker antrean (`php artisan queue:work`) berjalan di produksi.
- Template sertifikat default dibuat otomatis bila belum ada; seeder template lokal ada di `DatabaseSeeder`.
- Nomor sertifikat memakai sequence atomik `document_number_sequences` per kegiatan; format tetap dapat diubah lewat `system_settings.certificate_number_format`.
- Verifikasi publik hanya membaca `tte_documents` berstatus `signed|revoked` dan memakai throttle 30/menit; data lama di tabel `certificates` tidak lagi ditampilkan di verifikasi publik (perlu migrasi data bila masih dipakai).
- Pencabutan wajib alasan dan hanya oleh Pimpinan/Plh aktif; penerbitan ulang membuat nomor + kode verifikasi baru dan mengisi `reissue_of_id`.
- Integrasi BSrE asli masih stub; mode `fake` hanya tersedia di local/testing. Passphrase tidak disimpan di DB/audit.
- Belum ada UI khusus untuk mengubah template sertifikat dan pengaturan format nomor.

## Prompt 2 — RTL (Rencana Tindak Lanjut)
- Skema RTL memakai `evaluations_and_tasks` (`task_type='rtl'`) + `activities.rtl_due_date` (opsional; kosong = RTL tidak aktif). Tabel lama `rtl_reports` tidak dipakai lagi dan sengaja belum dihapus.
- Asumsi yang dipakai (sudah dikonfirmasi di rencana): RTL tidak memengaruhi kelulusan/sertifikat; skor 0–100 tanpa ambang lulus; revisi satu putaran; peserta terlambat tetap boleh mengirim/mengubah selama belum dinilai; fasilitator boleh mengubah nilai setelah final (masuk audit `rtl.grade_changed`).
- Laporan dimaterialisasi otomatis saat sertifikat `signed` (`TteSigningService`), saat tenggat diatur/dibuka monitoring, dan saat peserta membuka halaman RTL. Data lama dapat di-backfill via `app(RtlService::class)->backfillAll()`.
- Pengingat dalam aplikasi (H-7, H-1, terlambat) dikirim command `rtl:send-reminders` yang dijadwalkan 07:00 Asia/Jakarta; pastikan cron `schedule:run` berjalan. Integrasi WA/email menyusul di Prompt 7.
- Bukti RTL disimpan di disk `private` (`storage/app/private`), divalidasi ekstensi + MIME asli + ukuran (maks 10 MB, 5 berkas). Pastikan konfigurasi storage/backup produksi mencakup disk privat.
- Ekspor Excel monitoring RTL membutuhkan ekstensi PHP zip; di lingkungan dengan `memory_limit` rendah gunakan `--memory-limit` memadai.
- Belum ada antrean/penugasan penilai khusus; fallback penilai memakai fasilitator kegiatan bila peserta tidak punya kelas.

## Temuan dari audit redesign UI (Tahap 4)
- `/sesi/{session}/presensi/review` dan `/sesi/{session}/presensi/rekap` menghasilkan 500 (`TypeError: CommitteeAccess::isCommitteeMember(): Argument #2 ($activityId) must be of type int, null given`) untuk sesi yang `activity_id`/relasinya kosong (mis. data demo sesi 1 yang hanya punya `activity_class_id`). Perlu resolusi activity dari `activity_class` atau guard null di controller.
- Route `/settings/appearance` belum terdaftar (halaman `resources/js/pages/settings/Appearance.vue` ada tetapi tak dapat diakses). Tambahkan route atau hapus halaman tersebut.
- Model `ClassSession`/`ActivityClass`/`AttendanceRecord` belum mendefinisikan relasi yang dipakai controller (`activity`, `activityClass`, `participants`, `materials`, `pendingEvals`, `members`, `sessions`, `user`) sehingga kurang akurat di PHPStan/Larastan.
- Baseline statis: `./vendor/bin/pint --test` dan PHPStan (179 error) gagal pada file PHP Fase B; perlu diputuskan apakah akan diformat/diperbaiki terpisah.
- Tabel lebar pada UI saat ini memakai `overflow-x-auto` dalam Card; belum ada komponen DataTable bersama (bukan kebutuhan backend, catatan untuk sinkronisasi UI berikutnya).

## Fase 0 — Akun Nyata & Seeder
- Akun/login demo statis dihapus; semua akun berasal dari seeder. Lihat `docs/SEEDING.md`.
- `SystemAccountSeeder` production mewajibkan `SEED_SUPERADMIN_EMAIL`/`SEED_SUPERADMIN_PASSWORD`; Super Admin pertama wajib ganti kata sandi dan 2FA.
- `DevDataSeeder` (local/testing saja) membuat akun `@sipk.test` dan data bertingkat; 2FA dev diturunkan per akun dari `SEED_2FA_SECRET`.
- Akun `@demo.local` lama di DB pengembangan dinonaktifkan, belum dihapus; perlu keputusan migrasi pembersihan data bila diinginkan.
- `tests/e2e/design/` (harness audit UI historis) masih menyimpan referensi akun demo lama dan tidak dipakai test aplikasi.
- Perluas cakupan Larastan/Pint pada file Fase 0 dan lanjutkan perbaikan temuan backend lama (`/settings/appearance` 404, `/sesi/{id}/presensi/review|rekap` 500, RequirePassword `/settings/security`).

## Desain, Navigasi & Login (2026-12-23)
- Tampilan mengikuti `docs/DESIGN.md`: token warna/tipografi/jarak di `resources/css/tokens.css` & `app.css`, judul top bar dari registry `resources/js/lib/pageTitle.ts`, header halaman sejajar kartu putih, dan jarak konten 20px dari bingkai sidebar (terbuka maupun menciut).
- Notifikasi hanya di lonceng top bar + halaman biasa `/notifikasi`; menu peran diperbarui, utility `Keamanan Akun`, item Super Admin `Keamanan` aktif di `/super-admin/security`.
- Login selalu ke dashboard peran aktif; kolom `users.last_active_role` menyimpan peran terakhir (fallback prioritas `RoleHome`), URL `intended` diabaikan. Gerbang 2FA, ganti sandi wajib, dan akun nonaktif tetap berlaku.
- Onboarding peserta (OTP & cek NUPTK/NIK) dibatasi lewat middleware `otp.verified`/`gtk.checked` pada route pendaftaran; banner "Perlu tindakan saya" tampil di dashboard bila belum selesai.
- Bukti Playwright 14 peran × 4 viewport ada di `docs/ui-review/DESIGN_PROOF.md`; screenshot sebelum/sesudah di `docs/ui-review/before|after/`.
- Sisa data: 26 akun `@demo.local` nonaktif masih ada di DB pengembangan (tidak dihapus karena aturan larangan menghapus data); keputusan pembersihan data menunggu persetujuan terpisah.
- Baseline Larastan global masih 177 error lama (file Fase B); file PHP yang diubah pada tugas desain ini sudah 0 error.
- Lingkungan lokal menjalankan `ENFORCE_2FA=false` sementara untuk pengujian UI; production tetap memaksa 2FA.

## Alert Aksi (2026-12-23)
- Alert aksi dipicu middleware global `RecordActionAlert` + peta route di `app/Support/AlertRegistry.php`; penerima = pengguna terdampak, role terkait, dan pelaku. Kanal hanya in-app (`notifications`) + toast Inertia.
- Aksi mutasi baru yang belum dipetakan memakai fallback `alert.action_performed` hanya ke pelaku; daftarkan aturannya di `AlertRegistry` agar role terkait/pengguna terdampak ikut menerima.
- Aksi auth/OTP/verifikasi, `cek-sertifikat`, `notifikasi/*`, `storage/*`, `user/*`, dan hapus akun profil dikecualikan dari alert.
- Pengiriman alert ke kanal lain (email/WhatsApp) belum tersedia; perlu integrasi tambahan di `AlertService`.

## Penutupan Celah Alur 8 Tahap (2026-12-23)
- **Tahap 1** — `activities.fiscal_year`, `mak_code`, `sinde_reference`, `registration_mode` (default `public`). `submit` mewajibkan `fiscal_year` & `mak_code`. Persetujuan Pimpinan (`ActivityApprovalService::approve`) mensyaratkan `budget_validated_at`; validasi pagu dilakukan Keuangan/PPK via `POST /kegiatan/{activity}/validasi-anggaran` (total pagu `budget_lines.ceiling` harus ≥ estimasi `FinanceFoundationService::estimate`; selisih → 422).
- **Tahap 2** — `activity_invitations` (personal by-name + baris kuota Dinas `identifier=KUOTA-DINAS` dengan `quota`/`used_count`; total undangan ≤ kuota kegiatan). Mode `invitation` memblokir pendaftaran tanpa undangan (403). Surat resmi menyimpan `tte_documents.sinde_number` (fallback ke `activities.sinde_reference`). Format baku PDF `GET /kegiatan/{activity}/format/{biodata_peserta|rubrik_penilaian}`.
  - *Asumsi*: format rubrik mengikuti bobot `activity_score_settings` + ambang kegiatan; predikat A/B/C/D adalah contoh baku lokal, wajib disesuaikan dengan pedoman resmi BGTK.
- **Tahap 3** — Kunci daftar peserta (`participants_locked_at/by`) hanya PJ/Ketua; syarat: tidak ada usulan seleksi pending, tidak ada pendaftaran belum direview, minimal 1 peserta final. Selama terkunci: review/select/managerWithdraw/proposeSelection/replaceParticipant/withdraw peserta → 422. Buka kunci wajib alasan + audit.
- **Tahap 4** — `class_sessions.meeting_url` (validasi `url`, maks 500) tersimpan via jadwal sesi, tampil di halaman pembelajaran panitia dan `Kegiatan Saya` peserta.
- **Tahap 6** — Unduh sertifikat pemilik mensyaratkan seluruh survei final (`assessments.type=survey`, non-draft) selesai; `can_download` di `Kegiatan Saya` mencerminkan syarat yang sama. Berita acara kelulusan PDF: `GET /kegiatan/{activity}/kelulusan/berita-acara`.
- **Tahap 7** — Daftar nominatif (`nominative_lists`, `nominative_items`): generate dari peserta final + honor fasilitator berbasis `tariff_rates` aktif (unit OH/OK/Malam/JP; kegiatan daring melewatkan komponen perjalanan) dan `tax_rules.rate_pct` aktif (fallback 2%). Alur status linear `draft → verified → ppk_approved → ppspm_approved → paid` (+ `returned`), pemisahan peran server (keuangan/PPK/PPSPM/Bendahara), item terkunci saat `paid`. Dokumen contoh PDF SPD/kuitansi/daftar hadir, ekspor CSV SAKTI, dan bundel SPJ ZIP (manifest, nominatif, klaim, README) tersedia.
  - *Asumsi*: `docs/finance_cases.md` (D23) belum tersedia; perhitungan memakai tarif/pajak aktif apa adanya. Jumlah hari = selisih hari + 1; transport & akomodasi 1 unit per peserta. Template SPD/kuitansi/daftar hadir dan kolom SAKTI adalah format contoh yang wajib disesuaikan sebelum pengesahan.
- **Tahap 8** — Status `archived` dari `completed` (PJ/Ketua): membuat laporan akhir PDF (`archives/{id}/laporan-akhir-{id}.pdf`), bundel arsip ZIP berisi laporan + manifest + CSV nominatif/klaim/surat/jadwal + README, checksum SHA-256, nomor `ARSIP/{kode}/{tahun}`, dan menautkan referensi SINDE. Laporan akhir dapat diunduh panitia via `GET /kegiatan/{activity}/laporan-akhir`.
- Catatan: menu `Nominatif` diaktifkan (`/nominatif`) dan label status `archived`/`invited`/`used` ditambahkan di `lib/status.ts`.

## Fase 1.2 — Sisa Pekerjaan Setelah Eksekusi F1-00…F1-06 (2026-12-23)
- **Nominatif/SPJ resmi**: `docs/finance_cases.md` (D23) dan template resmi SPD/kuitansi/daftar hadir + format SAKTI (D5) belum ada; perhitungan saat ini memakai tarif/pajak aktif + asumsi D42 (cap klaim dari `tariff_rates`: uang_harian/transport/akomodasi pada `region_scope` kegiatan atau `Nasional`, dikali jumlah rute).
- **Retensi resmi**: nilai masa retensi berkas identitas dan arsip SPJ menunggu keputusan; `audit:purge` hanya manual (`--force`), tidak ada purge otomatis.
- **Kredensial resmi**: Dapodik, OCR, BSrE, WhatsApp, SMTP tetap Mock di local/testing dan fail-closed/mode manual di production (D4/D29).
- **Kanal notifikasi**: email/WhatsApp tercatat `manual_mode`/`queued` di `notification_logs` sampai penyedia resmi tersedia; belum ada retry worker khusus.
- **E2E Playwright per blok**: alur kunci F1-00…F1-06 (peserta klaim/QR, panitia presensi, admin monitoring/delegasi, pimpinan dashboard/ekspor, keuangan klaim/SoD, superadmin keamanan/integrasi) belum ditambahkan ke `tests/e2e/roles/`; login 22 akun sudah ada.
- **Baseline mutu global**: Pint/PHPStan file Fase B lama masih gagal (tidak disentuh Fase 1.2); file yang diubah Fase 1.2 lolos Pint dan 0 error PHPStan.
- **Performa**: `preventLazyLoading` aktif di non-production; pengukuran muat data 2.000 peserta/50 kegiatan dan uji beban presensi (`tests/load-attendance.js`) belum dijalankan; cache ringkasan TTL belum diterapkan.
- **Dokumen**: `PRD_v0.4`, `PRD_CHANGELOG`, `SCREENS`, `ARCHITECTURE`, `RUNBOOK`, `UAT` belum disusun (Prompt 9).
- **Repo bukan git** (D9): tidak ada commit/diff resmi; bukti perubahan melalui laporan dan dokumen.

## Perbaikan Temuan UAT Playwright (2026-12-24)
- **Finance/Index**: `FinanceController@index` kini mengirim prop `budget` sehingga panel "Ringkasan akun" dan tombol "Kunci pagu" tampil.
- **Wizard pendaftaran**: `ApplicationController@create` membuat `Application` dengan atribut `status=draft` + `refresh()`; `Wizard.vue` memakai fallback `draft` bila status kosong.
- **Surat resmi**: `OfficialDocumentController::committee()` mengizinkan `admin_bgtk` sesuai middleware route `role:panitia,admin_bgtk`.
- **Komitmen seleksi**: `FinanceController@checkCommitment` memakai `User::whereHas('roles', ...)` (sebelumnya `DB::table('users')->whereHas` → 500 kolom `has`).
- **Alokasi pagu**: `FinanceFoundationService::commit()` menganggap baris `component_type` `null` **atau** `umum` sebagai akun fallback, menghitung ketersediaan per baris secara berjalan, dan mengakumulasi `budget_lines.committed` per baris (tidak lagi menimpa nilai dengan snapshot lama).
- **Validasi jadwal sesi/kelas**: `Panitia/Learning.vue` menampilkan `InputError` dari `onError` untuk form kelas dan sesi.
- **Nominatif cair**: transisi `paid` pada `transitionNominative()` menambah `budget_lines.realized` sebesar `total_net` daftar nominatif.
- **Seeder**: `panitia.keuangan@sipk.test` kini memiliki peran `panitia` + `keuangan` agar penugasan komite posisi `keuangan` dapat menjalankan tahap verifikasi keuangan.
- Bukti: `tests/Feature/UatRegressionTest.php` (6 tes), `SeederTest` diperbarui.

## Penutupan Celah UAT Lanjutan (2026-12-24)
- **Badge status nominatif/klaim** per tahap (`Terverifikasi`, `Disetujui PPK`, `Disetujui PPSPM`, `Cair`) melalui `resources/js/lib/status.ts` dan `StatusPill.vue` (D51).
- **Jenis surat resmi baru**: `surat_undangan` dan `sk_panitia` pada `OfficialDocumentController` (validasi, antrean TTE), `OfficialDocumentService` (template contoh), `RoleSeeder`, serta UI `OfficialDocuments/Index.vue` & `Signer.vue` (D52).
- **Dokumen & Operasional Kegiatan**: tabel `activity_documents` (`kak`, `tor`, `rab`, `dokumentasi`) dan `activity_logistics` (`ruangan`, `konsumsi`), controller `ActivitySupportController`, halaman `Panitia/Operations.vue` di `/kegiatan/{activity}/operasional`, tautan dari dashboard panitia & halaman surat resmi, aturan alert & label audit, berkas privat maks 10 MB dengan SHA-256 (D53).
- **Integrasi SINDE & SRIKANDI**: provider didaftarkan di `/super-admin/integrations` dan seeder dengan default mode manual; belum ada panggilan API nyata (D4/D54).
- **Dokumen keuangan**: `docs/finance_cases.md` disusun sebagai draf asumsi (D5/D23) berisi sumber angka, kasus estimasi/komitmen/klaim/nominatif, format contoh SPD/kuitansi/daftar hadir/SAKTI, dan daftar pertanyaan untuk Keuangan; tetap berstatus menunggu pengesahan.
- **Template resmi SPJ (D55, 2026-12-24)**: `FinanceDocumentService` merender SPD + Lembar II Visum, Kuitansi + Rincian Biaya + Perhitungan SPD Rampung, Daftar Hadir per hari, dan Daftar Nominatif Penerimaan sesuai template Keuangan; endpoint menambah format `nominatif` dan tombol UI `SPD & Lembar II`, `Kuitansi & Rincian`, `Daftar Hadir`, `Daftar Nominatif`. Kop/pejabat dapat dikonfigurasi via `system_settings` (`bgtk_province`, `bgtk_address`, `bgtk_city`, `bgtk_unit_code`); nomor SPD/bukti masih lokal sampai integrasi SINDE; data master kosong ditampilkan `-`.
- Bukti: `tests/Feature/FinanceDocumentTest.php`, `EightStageWorkflowTest` (format `spd`, `kuitansi`, `daftar_hadir`, `nominatif`).
- **Seeder & dokumentasi**: `RoleSeeder` menambah template `surat_undangan`/`sk_panitia` dan provider integrasi baru; `README_OFFICIAL_DOCUMENTS.md` diperbarui.
- Bukti: `tests/Feature/ActivitySupportTest.php`, `tests/Feature/UatRegressionTest.php`, `SeederTest`, `RoleCompletionTest`.

## Audit Kesesuaian PRD (2026-12-25)
Laporan lengkap: `docs/PRD_AUDIT.md`. Perbaikan yang sudah dikerjakan (D56/D57):
- SoD transisi nominatif; pelepasan komitmen saat nominatif `paid`; honor fasilitator per orang (bukan per staf keuangan); pajak klaim dari `tax_rules` sesuai status penerima; `select`/`proposeSelection` hanya PJ/Ketua; cakupan `/nominatif` per penugasan; bundel SPJ ZIP memuat 4 PDF resmi; seeder komitmen konsisten.
- Celah tersisa yang masih terbuka: login username (baru email), persetujuan pagu oleh Pimpinan (asumsi D), tarif/pajak & format SAKTI resmi (D5/D23), kredensial integrasi (D4), E2E Playwright per blok peran (K-17), performa/uji beban, dokumen PRD_v0.4/RUNBOOK/UAT (Prompt 9).
