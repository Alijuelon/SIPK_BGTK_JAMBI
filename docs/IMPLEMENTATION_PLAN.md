# Rencana Implementasi Fase B (Implementation Plan)

Tanggal: 2026-12-22 (diperbarui 2026-12-23)
Acuan: `docs/MOCK_INVENTORY.md`, `docs/GAP_ANALYSIS.md`, `PRD.md`, `docs/AGENT_RULES.md`, `Prompt_Tahap_Lanjutan_SIPK_BGTK.md`, `docs/ROLE_COMPLETION.md`.
Status: **Fase B disetujui (D1–D14). Selesai: B-01…B-08. Fase 0 (akun nyata & seeder) selesai. Fase 1.1 (dokumen rencana) selesai — Fase 1.2 MENUNGGU PERSETUJUAN.** Rincian matriks peran & paket Fase 1.2 ada di `docs/ROLE_COMPLETION.md`; keputusan D22–D36 di `docs/DECISIONS.md`.

> **Catatan 2026-12-23**: daftar B-09…B-18 di dokumen ini adalah rencana Fase B semula. Pelaksanaan dilanjutkan sebagai **paket Fase 1.2 F1-00…F1-06** (per peran, urut Peserta → Panitia/Fasilitator → Admin BGTK → Pimpinan/Plh → Keuangan → Super Admin/lintas peran) sesuai instruksi user; isi paket B yang belum dikerjakan tercakup di paket F1 terkait (lihat `ROLE_COMPLETION.md` §6). Fase 1.2 belum boleh dimulai sebelum user menyetujui paket/blok dan keputusan terkait.

## 0. Prinsip Kerja Fase B

- Setiap paket kecil, dapat diuji, dapat di-commit terpisah (catatan: repo saat ini bukan git repo — lihat keputusan D9). Jangan `migrate:fresh`, jangan hapus data; migration harus aditif/aman untuk data yang ada.
- Data bisnis diambil dari DB melalui **Service/Action**, bukan langsung di controller; dikirim ke Inertia sebagai **Resource/DTO**, dengan eager loading, paginasi/filter/urut di server.
- `Model::preventLazyLoading()` aktif di non-production (dan dilaporkan di production staging) + test regresi N+1.
- Mock bisnis dihapus **setelah** test baru lulus. Adapter eksternal boleh Mock hanya di `local/testing`, dibuktikan dengan test binding environment.
- Factory untuk semua model yang dipakai test; seeder demo hanya `local`, idempoten; seeder produksi hanya data acuan.
- Semua route sensitif wajib Policy/Gate di server; aksi sensitif menulis audit log sebelum–sesudah tanpa data rahasia; berkas privat lewat route ber-Policy yang mencatat unduhan.
- Uang `numeric/decimal`; pembulatan ke rupiah dengan aturan tertulis + test; tanggal UTC, tampil Asia/Jakarta.
- Setiap paket selesai harus: test Pest (sukses, gagal, tepi, akses ditolak per peran), Pint, Larastan, `npm run types:check`, `npm run build`, dan pembaruan `GAP_ANALYSIS.md`.
- Empty/error state untuk DB kosong dan kinerja untuk data besar (≥2.000 peserta, 50 kegiatan) diuji dan waktu muat dilaporkan sebelum/sesudah.

## 1. Urutan Paket & Ketergantungan

| Urutan | Paket | Ukuran | Rilis | Fitur PRD | Prompt | Bergantung pada |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | B-01 Guard adapter, hapus fallback passphrase & placeholder kritis | S | V1.0 | F-01, F-04, F-10 | 8 | — |
| 2 | B-02 Halaman publik dari DB (pengumuman → program → beranda → cek sertifikat) | M | V1.0 | F-02, F-03, F-11 | 6 | B-01 |
| 3 | B-03 OTP nyata, cek GTK (Dapodik adapter), satukan `/cek-nuptk-nik` | L | V1.0 | F-04 | 7 | B-01, D4 |
| 4 | B-04 OCR KTP & unggah KTP terenkripsi | M | V1.0 | F-04 | 7 | B-03, D4 |
| 5 | B-05 Master wilayah/sekolah/profil GTK/template (normalisasi + UI + seeder acuan) | L | V1.0 | F-02 | — | D1, D6 |
| 6 | B-06 Kelengkapan kegiatan: ubah/hapus, sasaran & syarat terstruktur, panitia per posisi, kunci kuota teruji | M | V1.0 | F-03 | — | B-05 |
| 7 | B-07 Siklus peserta: verifikasi per berkas, konfirmasi hadir/mundur, promosi cadangan, riwayat | M | V1.0 | F-06 | — | B-02, B-06 |
| 8 | B-08 Pembelajaran & penilaian: UI bank soal, tugas, survei, antrean nilai, skor saya + test | L | V1.0 | F-07 | — | B-06 |
| 9 | B-09 Presensi QR: Policy/otorisasi route, test rotasi token, koreksi manual, beban presensi | M | V1.0 | F-08 | 8 | — |
| 10 | B-10 Monitoring Admin BGTK & rekap (presensi, kelengkapan, nilai) + ekspor | M | V1.0 | F-03B | 6 | B-07, B-08, B-09 |
| 11 | B-11 Dashboard & laporan Pimpinan (filter wilayah/jenjang/periode, grafik, ekspor) | M | V1.1 | F-13 | 6 | B-10, B-05 |
| 12 | B-12 Integrasi & notifikasi nyata (WA/SMTP adapter, toggle/uji, notification_logs) | L | V1.0 | F-09 | 7 | B-01, D4 |
| 13 | B-13 Klaim transport & data penerima (jendela klaim, multi-rute/bukti, form penerima) | L | V1.2 | F-14, F-15 | 3 | B-05, D5 |
| 14 | B-14 Tarif SBM & pajak satu sumber + admin bertanggal | M | V1.2 | F-14 | 3 | B-05, B-13, D5 |
| 15 | B-15 Nominatif per komponen & alur PPK → PPSPM → Bendahara | L | V1.2 | F-16 | 4 | B-13, B-14, D5, `finance_cases.md` |
| 16 | B-16 SPD, kuitansi, daftar hadir, bundel SPJ, ekspor SAKTI | L | V1.2 | F-17 | 5 | B-15, D5 |
| 17 | B-17 Keamanan, retensi, audit & pemulihan akses Super Admin | M | V1.0/V1.1 | F-01B | 8 | B-01 |
| 18 | B-18 Performa, data besar, kuota/anti-lazy, rilis, sinkronisasi dokumen & mutu (Pint/Larastan) | L | semua | non-fungsional | 8, 9 | semua paket |

Catatan: B-01 dapat segera dikerjakan setelah persetujuan karena murni keamanan & guard. Paket V1.2 (B-13…B-16) diblokir keputusan keuangan (D5).

## 2. Rincian Paket

### B-01 — Guard Adapter, Hapus Fallback Passphrase & Placeholder Kritis (S)

- **Tujuan**: Mock/Fake adapter hanya aktif di local/testing; passphrase tidak punya fallback; placeholder yang menutupi fitur nyata dihapus/diarahkan.
- **Tabel/migration**: tidak ada.
- **Service**: binding `DapodikService`/`OcrService` bersyarat environment di `AppServiceProvider`; adapter production fail-closed/mode manual; verify `TteSigningService` tidak memilih fake di production.
- **Endpoint/halaman**: `Pimpinan/Dashboard.vue`, `AdminBgtk/ActivityApproval.vue`, `AdminBgtk/ActivityReview.vue` (hapus `'123456'`); `Welcome.vue` (form cek sertifikat ke `/cek-sertifikat`); `Finance/Index.vue` (tautkan ke form penerima yang ada / tampilkan state jujur).
- **Policy**: pastikan aksi approval/TTE tetap diotorisasi server & passphrase kosong ditolak validasi.
- **Test**: test container binding (`APP_ENV=production` → bukan Mock); test passphrase kosong ditolak; update test UI terkait bila ada.
- **Seeder**: tidak ada.
- **Ukuran**: S.
- **Risiko**: production gagal jika adapter asli belum siap → sediakan mode manual eksplisit + pesan jelas; jangan sampai Mock terpakai diam-diam.
- **Ketergantungan**: keputusan D4 (ketersediaan Dapodik/OCR/BSrE).

### B-02 — Halaman Publik dari DB (M)

- **Tujuan**: mengganti `ProgramsMock`, `AnnouncementsMock`, `PublicHomeMock` dengan data DB dan menghapus ketiga kelas Mock.
- **Tabel/migration**: tidak wajib (indeks tambahan `activities(approval_status, status)` dan `announcements(status, published_at)` bila perlu); pastikan kolom publikasi pengumuman lengkap.
- **Service**: `PublicProgramService`, `PublicAnnouncementService`, `PublicHomeService` (agregat statistik) + Resource/DTO (`ProgramResource`, `AnnouncementResource`).
- **Endpoint/halaman**: `ProgramsController` (filter/paginasi/urut server, `show` route model binding/ID valid, status tayang dari `approval_status=approved` + `status` open/ongoing/completed + tanggal), `AnnouncementsController` (published, pinned, kategori, cari, paginasi), `PublicHomeController` (program dibuka, statistik nyata: jumlah kegiatan/GTK/kab-kota/kelulusan, pengumuman terbaru), halaman `Welcome`, `Programs/Index|Show`, `Announcements/Index|Show`; `Welcome` form sertifikat & tautan `/program` nyata.
- **Policy**: tidak ada (publik); batasi field sensitif di Resource.
- **Test**: `PublicPagesTest` & `AnnouncementsTest` diubah memakai factory; test filter/paginasi/empty state; test 404 slug/id; test nol referensi Mock (grep di CI/test).
- **Seeder**: data acuan pengumuman? tidak; lokal: perluas seeder demo kegiatan/pengumuman agar halaman publik berisi saat local.
- **Ukuran**: M.
- **Risiko**: data `activities` existing berstatus `draft/pending_approval` → pastikan tidak tampil; DB kosong → empty state; kompatibilitas field `content/summary/attachments` di Vue.
- **Ketergantungan**: B-01; tidak butuh ubah skema besar.

### B-03 — OTP Nyata, Cek GTK & Unifikasi `/cek-nuptk-nik` (L)

- **Tujuan**: OTP benar-benar tersimpan/terverifikasi (hash, expiry, attempts, channel), cek GTK memakai adapter Dapodik + rate limit nyata, route legacy mock dihapus/diarahkan.
- **Tabel/migration**: manfaatkan `otp_verifications` (tambah kolom bila perlu: `channel`, `target`, `consumed_at`, `ip_address`); `gtk_checks` (simpan hash/encrypted + `result_payload`, `status`, `checked_at`, `manual_review_status`); tambah `audit_logs` event bila perlu; indeks `otp_verifications(user_id, expires_at)`.
- **Service**: `OtpService` (generate/hash/verify/resend, rate limit per akun+IP), `OtpChannel` interface + adapter WA/SMTP (local/testing: log/mail), `GtkCheckService` (panggil `DapodikService`, simpan `gtk_checks`, rate limit, audit, output Resource tanpa NIK utuh).
- **Endpoint/halaman**: `/verifikasi-otp` (GET/POST/kirim-ulang) dengan destination dari profil user; middleware `verified.otp` untuk route peserta; `/cek-gtk` membaca/menulis DB dan sesi/OTP; `/cek-nuptk-nik` redirect/410 ke `/cek-gtk` (atau hapus sesuai keputusan D7); `auth/Otp.vue`, `CekGtk.vue`, hapus `Eligibility/Index.vue` test chips.
- **Policy**: cek GTK hanya untuk user terautentikasi & OTP terverifikasi; rate limiter per akun+IP; data hasil hanya milik user (plus panitia berwenang dengan audit).
- **Test**: OTP salah/kedaluwarsa/attempt habis/resend throttle; verifikasi sukses → akses `/cek-gtk`; Dapodik eligible/ineligible/outage/not_found; rate limit 5/jam; `/cek-nuptk-nik` tidak lagi memakai kode statis; akses ditolak tanpa OTP/role.
- **Seeder**: tidak ada data acuan; lokal: kode OTP tercetak di log mail/array (test).
- **Ukuran**: L.
- **Risiko**: perubahan alur registrasi → arahkan Fortify register ke `/verifikasi-otp`; pastikan user local/demo tidak terkunci (OTP verifikasi sudah `otp_verified_at`); pengiriman nyata butuh kredensial (D4).
- **Ketergantungan**: B-01, D4 (provider WA/SMTP).

### B-04 — OCR KTP & Unggah KTP Terenkripsi (M)

- **Tujuan**: alur unggah/pindai KTP → ekstraksi nama/NIK → prefill biodata → simpan terenkripsi.
- **Tabel/migration**: `applications` (kolom `ktp_image_path_encrypted`, `ocr_raw_data json`, `dapodik_snapshot json` bila mengikuti PRD) atau tabel terpisah; `application_profiles` sudut terenkripsi sudah ada (pastikan cast encrypted); storage disk privat.
- **Service**: `KtpOcrService` (bungkus `OcrService`, validasi MIME/ukuran, log tanpa data rahasia), `ApplicationProfileService` (enkripsi NIK/rekening/NPWP, hash NIK pencarian).
- **Endpoint/halaman**: endpoint unggah KTP pada `ApplicationController` (wizard `Applications/Wizard.vue`), tampilkan hasil OCR untuk konfirmasi, simpan; unduhan KTP lewat route ber-Policy + audit (bila perlu pratinjau).
- **Policy**: `ApplicationPolicy` (hanya pemilik & panitia berwenang), berkas privat.
- **Test**: upload valid/invalid (MIME dipalsukan, ukuran), OCR success/kosong, data terenkripsi di DB (tidak plaintext), akses ditolak user lain, audit unduhan.
- **Seeder**: lokal: sampel KTP palsu di storage test.
- **Ukuran**: M.
- **Risiko**: kualitas OCR; jangan simpan data mentah sensitif di log; ukuran file & storage privat.
- **Ketergantungan**: B-03, D4.

### B-05 — Master Wilayah, Sekolah, Profil GTK & Template Dokumen (L)

- **Tujuan**: menyelaraskan master dengan PRD (atau keputusan D1/D6) + UI CRUD lengkap + seeder acuan produksi terpisah dari demo.
- **Tabel/migration**: tambah `regencies` (atau lengkapi `regions` dengan kolom/relasi), `schools` (`npsn` unik, `regency_id`, `education_level_id`, `is_active`), `gtk_profiles` (`user_id` unik, `nik_encrypted`, `nuptk` indeks, `nip`, `employment_status`, `rank_grade`, `school_id`), `document_templates` (`type`, `name`, `file_path`/`html_body`, `is_active`, versi); migration aditif + pemetaan data lama (tanpa menghapus kolom generik sampai aman).
- **Service**: `MasterDataService` CRUD tervalidasi + audit; `DocumentTemplateService` (pilih template aktif per jenis, versi, validasi tipe `surat_pemanggilan|surat_tugas|sertifikat|spd|kuitansi|daftar_hadir`).
- **Endpoint/halaman**: `/admin-bgtk/master/{table}` dengan resource per entitas (bukan satu form generik); halaman `AdminBgtk/Master.vue` atau halaman khusus per master; validasi NPSN unik, relasi wilayah/jenjang, NIP/NUPTK, unggah template HTML/berkas; pengguna internal/admin tidak bisa mengedit data sensitif sembarangan.
- **Policy**: khusus `admin_bgtk` (middleware route + Policy/Gate), audit setiap perubahan.
- **Test**: CRUD sukses/gagal unik, validasi, otorisasi per peran, audit sebelum–sesudah; test relasi sekolah→wilayah/jenjang; test template aktif per jenis.
- **Seeder**: `ReferenceDataSeeder` (produksi, idempoten: wilayah, jenjang, template resmi bila sudah ditetapkan); data demo tetap di `DatabaseSeeder` lokal (kota contoh tidak masuk produksi).
- **Ukuran**: L.
- **Risiko**: data lama di tabel generik; jangan timestamp bentrok dengan `valid_from/valid_until`; jangan hapus data tanpa izin; template resmi belum tersedia (D5).
- **Ketergantungan**: D1, D6, D5 (template resmi).

### B-06 — Kelengkapan Manajemen Kegiatan & Kunci Kuota (M)

- **Tujuan**: kegiatan lengkap (buat/ubah/ajukan/approve), sasaran & syarat sesuai PRD (atau keputusan), panitia per posisi, kunci kuota teruji.
- **Tabel/migration**: `activities` (tambah `code` unik bila disepakati; `approved_by/at`, `return_reason` sudah ada); opsional `program_targets`, `program_requirements` (normalisasi) atau pertahankan kolom/JSON (keputusan D1); `activity_committees` (constraint posisi valid: `pj/ketua/anggota/keuangan`).
- **Service**: `ActivityService` (validasi jadwal, kuota, sasaran, syarat, panitia, transaksi), `ActivityApprovalService` (approve/return + riwayat + audit), `QuotaService`/`SelectionService` (kunci baris `activities`/`selection_proposals` saat penetapan).
- **Endpoint/halaman**: tambah route `update`/`destroy` (perlu izin user) atau sejajarkan `ActivityController`; form `AdminBgtk/ActivityForm.vue` lengkap (sasaran, syarat, panitia per posisi, jadwal, kuota); `ActivityApproval`, `AdminBgtk/ActivityReview`; pastikan halaman approval pimpinan memakai data nyata tanpa catatan statis.
- **Policy**: `ActivityPolicy` (update hanya draft milik pembuat; approve oleh Kasubbag/Plh aktif), penugasan panitia hanya user ber-role `panitia`; audit.
- **Test**: buat/ubah/ajukan/approve/return; tolak approve oleh non-kasubbag/Plh nonaktif; kuota penuh → cadangan; transaksi tidak melebihi kuota; audit.
- **Seeder**: lokal: kegiatan demo sudah ada; tambah data panitia multi-posisi untuk local.
- **Ukuran**: M.
- **Risiko**: perubahan status publikasi memengaruhi halaman publik (B-02); route update belum ada → tambah route tanpa konflik.
- **Ketergantungan**: B-05 (bila master sekolah/wilayah dipakai di form), B-02.

### B-07 — Siklus Status Peserta & Verifikasi Per Berkas (M)

- **Tujuan**: verifikasi berkas per dokumen, konfirmasi hadir/mundur, promosi cadangan, riwayat status lengkap, notifikasi in-app.
- **Tabel/migration**: `applications` (pastikan status yang dipakai konsisten dengan enum/daftar PRD; tambah `registration_code` unik bila perlu, `status_notes`), `application_documents` (tambah `verified_by`, `retention_until` bila mengikuti PRD), `attendance_confirmations` sudah ada; `participant_status_histories` sudah ada.
- **Service**: `ApplicationReviewService` (validasi per berkas, catatan, revisi), `AttendanceConfirmationService` (confirm/withdraw → promosi cadangan → status `replaced`), `ParticipantStatusService` (transisi tervalidasi + riwayat + audit).
- **Endpoint/halaman**: `ParticipantController` (review/select/withdraw/confirm), `Applications/Wizard.vue` & `Applications/Mine.vue`, halaman panitia `Participants/Index.vue` lengkap (aksi per berkas, catatan, penetapan, cadangan, pengganti), halaman konfirmasi peserta.
- **Policy**: `ApplicationPolicy` + `CommitteeAccess` (posisi panitia), peserta hanya miliknya; transaksi kunci kuota.
- **Test**: review valid/revisi/tolak; penerimaan ulang setelah revisi; withdraw → cadangan naik `replaced`; akses ditolak panitia kegiatan lain & peserta lain; audit.
- **Seeder**: lokal: contoh pendaftaran berbagai status.
- **Ukuran**: M.
- **Risiko**: status string tidak di-enum-kan → buat konstanta/daftar status bersama; jangan merusak data lama.
- **Ketergantungan**: B-02, B-06.

### B-08 — Pembelajaran, Bank Soal, Tugas & Survei (L)

- **Tujuan**: melengkapi UI & test fitur F-07 yang backend-nya sudah ada.
- **Tabel/migration**: `assessment_questions` (pertimbangkan kolom format/tipe sesuai PRD atau dokumentasikan perbedaan), `question_options` sudah ada; `task_definitions` sudah ada; `class_tasks` lama (perlu keputusan arsip).
- **Service**: `AssessmentService` (CRUD assessment/soal/opsi/bobot/duplikat/preview, kunci setelah dipakai), `AssessmentGradingService`, `TaskService`, `SurveyService`.
- **Endpoint/halaman**: `Panitia/BankSoal.vue` (form assessment, soal, opsi, bobot, duplikat, preview), `Panitia/Tasks.vue`, `Panitia/SurveyResults.vue`, `Panitia/Learning.vue`, `Facilitator/GradingQueue.vue`, `Facilitator/Summary.vue`, `Applications/MyScores.vue`, `Assessments/Instructions|Take|Preview|Survey.vue`.
- **Policy**: `AssessmentPolicy`, `AssessmentQuestionPolicy`, `TaskDefinitionPolicy`, `EvaluationTaskPolicy`, `LearningMaterialPolicy`, `ClassSessionPolicy`; peserta hanya attempt miliknya; fasilitator hanya sesi/kelas yang diampu.
- **Test**: buat soal pilihan/uraian/skala, kunci setelah dipakai, penilaian esai, batas attempt & waktu, submit tugas, survei hanya sekali, akses ditolak per peran.
- **Seeder**: lokal: bank soal contoh + tugas + survei.
- **Ukuran**: L.
- **Risiko**: perubahan skema soal berdampak ke data yang ada & hasil penilaian; jaga kompatibilitas.
- **Ketergantungan**: B-06, B-07.

### B-09 — Presensi QR & Koreksi Manual (M)

- **Tujuan**: menguji & mengamankan presensi QR dinamis, koreksi manual berjejak audit, dan kesiapan beban.
- **Tabel/migration**: `attendance_records` (pastikan unique + index; tambah kolom yang kurang bila perlu), `attendance_audits`; tidak perlu perubahan besar.
- **Service**: `QrTokenService` (pastikan expiry/rotasi), `AttendanceService` (scan, validasi status jadi `active_participant`, validasi fasilitator/panitia), `AttendanceAuditService`.
- **Endpoint/halaman**: `AttendanceController`, `AttendanceReviewController`; perketat route review/recap dengan `role:panitia,fasilitator` + Policy/`CommitteeAccess`; `Attendance/Screen.vue`, `Scan.vue`, `Review.vue`, `Recap.vue`, `History.vue`, `Summary.vue`.
- **Policy**: policy/Gate per sesi & kepanitiaan; peserta hanya scan dirinya; koreksi manual hanya panitia/fasilitator berwenang + alasan wajib.
- **Test**: token kedaluwarsa/di luar jendela, scan ganda (unique), validasi/bulk validate, koreksi manual dengan audit before–after, akses ditolak role lain.
- **Seeder**: lokal: sesi aktif + peserta untuk uji scan.
- **Ukuran**: M.
- **Risiko**: route selama ini di grup `auth` — perubahan role bisa memengaruhi akses yang ada; uji regresi.
- **Ketergantungan**: tidak ada (bisa paralel); sebaiknya setelah B-01.

### B-10 — Monitoring Admin BGTK & Rekap (M)

- **Tujuan**: memenuhi F-03B dan persiapan Prompt 6: monitoring presensi/kelengkapan/rekap nilai lintas kegiatan dengan filter & ekspor.
- **Tabel/migration**: indeks pendukung (`applications(activity_id,status)`, `attendance_records(class_session_id,validation_status)` sudah ada; tambah `attendance_records(user_id)` bila perlu).
- **Service**: `AdminMonitoringService` (query teragregasi, filter wilayah/jenjang/kegiatan, paginasi server), `ReportExportService` (Excel/PDF via Maatwebsite/DomPDF).
- **Endpoint/halaman**: route baru `/admin-bgtk/monitoring/*` (presensi, kelengkapan, nilai) + halaman Vue baru; tautan dari `AdminBgtk/Dashboard.vue`; pakai `DataTable`/paginasi server; empty state.
- **Policy**: hanya `admin_bgtk` (route middleware + Gate); data lintas wilayah khusus peran berhak.
- **Test**: angka rekap benar dari seeder/factory, filter, paginasi, ekspor, otorisasi ditolak role lain.
- **Seeder**: lokal: data multi-kegiatan multi-kelas untuk verifikasi rekap.
- **Ukuran**: M.
- **Risiko**: query berat → agregasi & indeks; jangan memakai lazy loading.
- **Ketergantungan**: B-07, B-08, B-09.

### B-11 — Dashboard & Laporan Pimpinan (M)

- **Tujuan**: melengkapi F-13: statistik nyata, filter wilayah/jenjang/periode, grafik, ekspor Excel/PDF, hapus catatan/aksi statis.
- **Tabel/migration**: indeks agregat (`applications(activity_id,status)`, `financial_claims(activity_id,status)`, `budget_lines(activity_id)`); cache ringkasan bila perlu.
- **Service**: `PimpinanReportService`/`DashboardMetricsService` (query agregat, filter, ekspor), cache berumur pendek; lazy ECharts.
- **Endpoint/halaman**: `RoleDashboardController::pimpinan` dipecah ke Service; `Pimpinan/Dashboard.vue` (grafik ECharts lazy, filter, ekspor, aksi passphrase tanpa fallback); route laporan `/pimpinan/laporan` + ekspor.
- **Policy**: `hasActiveLeadershipAuthority` (Kasubbag/Kepala Balai/Plh aktif); filter data sesuai kewenangan.
- **Test**: angka dashboard sesuai data, filter, akses ditolak Plh nonaktif, ekspor.
- **Seeder**: lokal: data besar untuk uji tampilan (lihat B-18).
- **Ukuran**: M.
- **Risiko**: performa query lintas tabel; pastikan angka konsisten setelah B-10/B-15.
- **Ketergantungan**: B-10, B-05; B-15 bila serapan anggaran memakai nominatif.

### B-12 — Integrasi & Notifikasi Nyata (L)

- **Tujuan**: memenuhi F-09 & Prompt 7: halaman integrasi fungsional, adapter WA/email, log notifikasi, pengiriman OTP/notifikasi lewat antrean.
- **Tabel/migration**: `integration_settings` (sudah ada; tambah kolom non-rahasia bila perlu seperti `last_error`, `mode`), `notification_logs` (tambah `target`, `message_summary`, `sent_at` sesuai PRD atau dokumentasikan perbedaan), `notifications` in-app (sudah ada).
- **Service**: `NotificationChannel` interface + adapter `WhatsAppAdapter`, `MailAdapter` (local/testing: log/array/mail; production: kredensial dari `integration_settings` terenkripsi), `NotificationDispatchService` menulis `notification_logs` + `notifications` + queue; `IntegrationService` (mode manual, uji koneksi, rotasi kredensial).
- **Endpoint/halaman**: `/super-admin/integrations` (tampilkan data nyata, toggle `manual_mode`, tombol uji koneksi, form kredensial terenkripsi tanpa menampilkan rahasia); `SuperAdmin/Integrations.vue`.
- **Policy**: hanya `super_admin` (middleware + Gate); audit perubahan integrasi tanpa kredensial.
- **Test**: uji koneksi sukses/gagal, mode manual menahan pengiriman, notifikasi tercatat di `notification_logs`, kredensial tidak bocor di respons/audit/log, otorisasi ditolak role lain.
- **Seeder**: produksi: tidak ada kredensial (diisi Super Admin); lokal: adapter log/fake.
- **Ukuran**: L.
- **Risiko**: jangan pernah log/queue payload berisi rahasia; kegagalan provider harus tercatat & tidak menggagalkan transaksi utama (queue).
- **Ketergantungan**: B-01, D4 (kredensial WA/SMTP resmi).

### B-13 — Klaim Transport & Data Penerima (L)

- **Tujuan**: memenuhi F-15 & Prompt 3: klaim multi-rute/multi-bukti, jendela klaim, verifikasi berjenjang, data penerima terenkripsi.
- **Tabel/migration**: PRD `travel_claims` + `travel_claim_receipts` **atau** perluas `financial_claims` (keputusan D1): tambah `claim_opens_at`/`claim_closes_at` pada kegiatan, tabel `financial_claim_receipts` (claim_id, route/type, path, amount, mime, size, sha256), pertahankan JSON untuk kompatibilitas; `financial_profiles` sudah lengkap.
- **Service**: `TravelClaimService` (validasi nominal ≤ bukti & batas SBM wilayah, jendela klaim, multi-rute, revisi, kunci klaim valid), `FinancialProfileService` (enkripsi/masking, verifikasi, reveal ber-audit), `BudgetCommitmentService` (komitmen saat penetapan).
- **Endpoint/halaman**: `FinanceController` dipecah ke Service + route penerima/klaim; form penerima di `Finance/Index.vue` (ganti placeholder), pratinjau bukti, status per rute, total ringkas; halaman peserta `Applications/Claims.vue` lengkap; `Keuangan/Dashboard.vue` antrean per peran.
- **Policy**: peserta hanya klaimnya (dan hanya peserta aktif dengan presensi tervalidasi untuk luring/hybrid), panitia keuangan kegiatan, staf keuangan/PPK/PPSPM/Bendahara sesuai tahap; unduhan bukti di disk privat + audit; perubahan status audit.
- **Test**: multi-rute/bukti, nominal melebihi bukti/batas SBM ditolak, jendela ditutup, revisi & ajukan ulang, klaim valid terkunci, akses ditolak, audit unduhan & transisi.
- **Seeder**: lokal: klaim demo (sudah ada), jenis tarif lokal.
- **Ukuran**: L.
- **Risiko**: perubahan skema `financial_claims` harus menjaga data lama; file privat; keputusan aturan nominal/fasilitator/panitia belum ada (D5).
- **Ketergantungan**: B-05, D5, B-14 (tarif) — dapat dikerjakan paralel setelah keputusan D5.

### B-14 — Tarif SBM & Pajak Satu Sumber (M)

- **Tujuan**: menyatukan `sbm_rates` generik vs `tariff_rates` dan `tax_rules`; UI tarif/pajak bertanggal; validasi masa berlaku tanpa tumpang tindih.
- **Tabel/migration**: konsolidasi `sbm_rates` → `tariff_rates` (atau sebaliknya) dengan migrasi data aman; `tax_rules` normalisasi kolom (`recipient_status`, `tax_type`, `rate_pct`, `effective_from/to`, `is_active`); indeks lookup.
- **Service**: `TariffService` (tarif berlaku pada tanggal kegiatan, deteksi ganda), `TaxRuleService` (pajak per status penerima/komponen, tarif 0 bila tidak kena).
- **Endpoint/halaman**: `/admin-bgtk/master/tariff_rates` dan `tax_rules` (form khusus, bukan generik), halaman `AdminBgtk/Master.vue` atau terpisah; tampilkan rentang berlaku.
- **Policy**: `admin_bgtk` yang mengelola; keuangan dapat melihat; audit.
- **Test**: tarif berlaku pada tanggal (efektif/berakhir), tumpang tindih ditolak, pajak per status, data lama tetap terbaca, basis perhitungan memakai `numeric`.
- **Seeder**: `ReferenceTariffSeeder` produksi (data resmi dari Keuangan) dipisah dari `FinanceFoundationSeeder` lokal.
- **Ukuran**: M.
- **Risiko**: migrasi data historis; data resmi belum tersedia (D5).
- **Ketergantungan**: B-05, B-13, D5.

### B-15 — Nominatif Per Komponen & Alur PPK → PPSPM → Bendahara (L)

- **Tujuan**: memenuhi F-16 & Prompt 4.
- **Tabel/migration**: baru `nominative_lists`, `nominative_items`, `nominative_item_components` (sesuai PRD, uuid atau bigint konsisten dengan keputusan D1) dengan indeks & constraint status/lock; kolom pendukung bila perlu pada `budget_lines`.
- **Service**: `NominativeCalculator` (ambil presensi tervalidasi, sesi/JP fasilitator, klaim valid, tarif & pajak bertanggal, status penerima; hasil per komponen jumlah × tarif, subtotal, pajak, neto; aturan pembulatan tertulis ke rupiah; peringatan tarif hilang/ganda/anggaran kurang; total = jumlah item), `NominativeWorkflowService` (state `calculated → verified → ppk_approved → ppspm_tested → paid`, `returned` dengan catatan; `is_locked` setelah `ppk_approved`; pemisahan tugas di server; pembayaran per item menambah realisasi & mengonversi komitmen dalam transaksi + lock).
- **Endpoint/halaman**: route `/kegiatan/{activity}/nominatif` (buat/hitung/tampil/transisi/return/bayar), halaman daftar nominatif, rincian komponen per penerima, linimasa, total bruto/pajak/neto vs sisa anggaran, rekening/NPWP tersamar; `Keuangan/Dashboard.vue` antrean per peran.
- **Policy**: `NominativePolicy` per tahap & peran (staf_keuangan/keuangan, PPK, PPSPM, Bendahara; panitia keuangan menyiapkan draf), tolak satu orang melakukan dua tahap berurutan walau multi-peran; audit setiap transisi.
- **Test**: memakai `docs/finance_cases.md` (hasil sama sampai rupiah terakhir — **dokumen ini belum ada, harus dari Keuangan**), sisi tarif/pajak, pemisahan tugas, penguncian, pengembalian, pembayaran ganda serentak, realisasi melebihi pagu ditolak, akses ditolak.
- **Seeder**: lokal: kasus uji mini; produksi: tidak ada.
- **Ukuran**: L.
- **Risiko**: salah perhitungan & konkurensi pembayaran → transaksi + lock + test kasus resmi; jangan mengarang angka.
- **Ketergantungan**: B-13, B-14, D5 (`finance_cases.md`, aturan pembulatan, kewenangan).

### B-16 — SPD, Kuitansi, Daftar Hadir, Bundel SPJ & Ekspor SAKTI (L)

- **Tujuan**: memenuhi F-17 & Prompt 5.
- **Tabel/migration**: lengkapi `document_templates` untuk `spd/kuitansi/daftar_hadir`; pakai kolom PRD `nominative_lists.spj_bundle_path`, `sakti_export_path` (atau kolom setara pada skema hasil B-15); tabel/format pemetaan ekspor SAKTI yang dapat dikonfigurasi.
- **Service**: `SpjDocumentService` (render Blade/DomPDF dari template aktif + penomoran & verification_code lewat `DocumentNumberService`/`TteSigningService`/`ManualSigner`), `SpjBundleService` (ZIP nominatif+SPD+kuitansi+daftar hadir+bukti klaim untuk daftar `paid`, pemeriksaan kelengkapan, antrean + progres), `SaktiExportService` (pemetaan kolom konfigurasi, ekspor Excel/CSV).
- **Endpoint/halaman**: route generate/pratinjau/unduh dokumen per penerima, bundel SPJ, ekspor SAKTI; halaman `Finance/Index.vue` atau halaman baru `Keuangan/Nominatif|Spj.vue`; peserta hanya kuitansi miliknya.
- **Policy**: peran keuangan sesuai tahap; panitia keuangan hanya melihat status; peserta hanya kuitansi sendiri; unduhan dicatat audit; disk privat.
- **Test**: render template (nomor/QR/verifikasi), ZIP lengkap vs tidak lengkap, pemeriksaan kelengkapan, ekspor dengan pemetaan kolom, akses ditolak, audit unduhan.
- **Seeder**: lokal: template SPD/kuitansi/daftar hadir contoh; produksi: template resmi dari instansi (D5).
- **Ukuran**: L.
- **Risiko**: format resmi & SAKTI belum ditetapkan; memory/job ZIP; jangan mengarang jalur tanda tangan baru.
- **Ketergantungan**: B-15, D5.

### B-17 — Keamanan, Retensi, Audit & Pemulihan Akses Super Admin (M)

- **Tujuan**: memenuhi F-01B & Prompt 8.
- **Tabel/migration**: `system_settings` (konfigurasi keamanan/retensi), tambah `retention_until` pada dokumen identitas/arsip (mengikuti PRD) atau tabel kebijakan; perluas `audit_logs` (`action`, `entity_type`, `entity_id`, `notes`, `actor_id` atau mapping kompatibel) bila keputusan D1 mengizinkan; job/command purge arsip kedaluwarsa.
- **Service**: `SecuritySettingsService`, `RetentionService` (jadwalkan penghapusan/arsip sesuai kebijakan, laporan), `AuditTrailService` (helper standar audit), `AccessRecoveryService` (reset kredensial/aktivasi ulang akun internal oleh Super Admin dengan audit).
- **Endpoint/halaman**: halaman `/super-admin/security` (2FA, retensi, pemulihan akses), perluas `/super-admin/audit` (filter event/aktor/tanggal, metadata sebelum–sesudah tanpa rahasia); `SuperAdmin/Audit.vue`.
- **Policy**: khusus `super_admin` (route middleware + Gate), 2FA wajib; akses pemulihan tercatat audit; tidak bisa mengubah nilai akademik/keuangan.
- **Test**: akses ditolak role lain, perubahan kebijakan retensi & simulasi purge, pemulihan akses tercatat audit, filter audit, tidak ada data rahasia di audit.
- **Seeder**: produksi: nilai default `system_settings` (bila disepakati).
- **Ukuran**: M.
- **Risiko**: perubahan skema audit berdampak ke 16 file pemakai; lakukan backward-compatible; purge harus hati-hati (soft/arsip, bukan hapus sembarangan).
- **Ketergantungan**: B-01, D5/D8.

### B-18 — Performa, Data Besar, Mutu Rilis & Sinkronisasi Dokumen (L)

- **Tujuan**: memenuhi Prompt 8–9 dan Definisi Selesai AGENT_RULES.
- **Tabel/migration**: indeks tambahan hasil profiling; kolom/opsi cache; tidak ada perubahan destruktif.
- **Service**: optimasi query teragregasi, eager loading, cache ringkasan ber-TTL, deferred props, lazy ECharts; `Model::preventLazyLoading` non-production; reporter waktu muat.
- **Endpoint/halaman**: seluruh halaman daftar/dashboard yang teridentifikasi N+1 (dashboard keuangan/panitia/admin/pimpinan, daftar peserta, keuangan); pastikan paginasi server, filter, urut; empty state.
- **Policy**: tidak ada perubahan aturan baru; audit regresi kepatuhan Policy.
- **Test**: test besar (2.000 peserta, 50 kegiatan, seeder lokal) waktu muat sebelum/sesudah dilaporkan; test N+1 (`preventLazyLoading`), paginasi/filter/urut, empty DB; load test k6 presensi 1.000 peserta/10 menit; seluruh test Pest; **Pint, Larastan, `npm run types:check`, `npm run build` lolos**; grep nol mock bisnis; pembaruan `GAP_ANALYSIS.md`; sinkronisasi `PRD.md`/`docs` (Prompt 9).
- **Seeder**: `LargeDemoSeeder` (local saja, idempoten) untuk 2.000 peserta/50 kegiatan; seeder acuan produksi terverifikasi.
- **Ukuran**: L.
- **Risiko**: jangan mengunci kualitas pada baseline error; pembersihan 397 error Larastan dan format Pint butuh keputusan cakupan (D13).
- **Ketergantungan**: semua paket.

## 3. Strategi Penggantian Data Tiruan & Urutan Halaman

1. **Kunci dulu guard & keamanan** (B-01): binding Mock hanya local/testing; hapus fallback passphrase; placeholder diarahkan.
2. **Pengumuman publik** (`AnnouncementsController` → `announcements`): tabel & CRUD admin sudah ada, risiko paling rendah; hapus `AnnouncementsMock`; perbarui `AnnouncementsTest` memakai factory.
3. **Program publik** (`ProgramsController` → `activities`): perbaiki filter status, route model binding/ID, Resource + filter/paginasi server; hapus `ProgramsMock`; perbarui `Programs/Index|Show`.
4. **Beranda** (`PublicHomeController`): agregat statistik nyata + pengumuman + program; hapus `PublicHomeMock`; perbaiki form cek sertifikat & tautan.
5. **Cek GTK & OTP** (`/cek-gtk`, `/verifikasi-otp`, hapus `/cek-nuptk-nik` mock beserta `Eligibility/Index.vue`).
6. **Integrasi Super Admin** (`SuperAdmin/Integrations.vue` dari data nyata + toggle/uji; adapter nyata).
7. **Placeholder fitur nyata**: form penerima keuangan (`Finance/Index.vue`), form cek sertifikat, data catatan/passphrase statis.
8. Setelah setiap langkah: test baru lulus → hapus kode mock → `grep` nol temuan → update `GAP_ANALYSIS.md`. Jangan hapus kelas Mock sebelum halaman pengganti teruji.

## 4. Pemetaan ke Rilis PRD & Prompt Tahap Lanjutan

| Tahap PRD | Paket | Prompt terkait |
| --- | --- | --- |
| V1.0 | B-01, B-02, B-03, B-04, B-05, B-06, B-07, B-08, B-09, B-10, B-12, B-17 | Prompt 7 (integrasi/notifikasi), Prompt 8 (keamanan), Prompt 6 (monitoring admin) |
| V1.1 | B-11, B-17 (+ bukti B-01/B-09) | Prompt 6 (dashboard pimpinan), Prompt 8 |
| V1.2 | B-13, B-14, B-15, B-16 | Prompt 3 (klaim), Prompt 4 (nominatif), Prompt 5 (SPD/SPJ/SAKTI) |
| Lintas tahap | B-18 | Prompt 8 (performa/rilis), Prompt 9 (sinkronisasi dokumen/PRD) |

## 5. Daftar Keputusan yang Diperlukan Sebelum Fase B

| Kode | Keputusan | Rekomendasi |
| --- | --- | --- |
| D1 | Skema & penamaan: pertahankan `activities/applications/...` dengan bigint atau migrasi ke nama PRD (`programs/registrations/...`) & UUID | Pertahankan nama implementasi untuk tabel lama, dokumentasikan deviasi di PRD; pakai nama PRD untuk tabel baru (`nominative_*`, `travel_claim_receipts`); **jangan** rename besar tanpa rencana migrasi data |
| D2 | Database: tetap MySQL atau pindah PostgreSQL (PRD/AGENT_RULES) | Tetap MySQL untuk sekarang (data ada), atau setujui migrasi terpisah dengan rencana; perbarui dokumen stack |
| D3 | Arsitektur: tetap Inertia monolith (sesi web) atau bangun REST API + Sanctum sesuai PRD | Tetap Inertia monolith (jauh lebih dekat ke kode yang ada); perbarui PRD |
| D4 | Kredensial & mekanisme resmi: Dapodik, OCR KTP, BSrE (massal), WhatsApp Business, SMTP | Tetapkan penyedia & kredensial; sampai tersedia, production memakai mode manual/fail-closed; Mock tetap local/testing |
| D5 | Aturan keuangan: `docs/finance_cases.md`, tarif SBM & pajak resmi, `sbm_rates` vs `tariff_rates`, aturan pembulatan, jendela klaim, penerima non-peserta, template SPD/kuitansi/daftar hadir, format ekspor SAKTI, kewenangan persetujuan pagu | Wajib diberikan Keuangan sebelum B-13…B-16; jangan mengarang angka |
| D6 | Master generik vs terstruktur: normalisasi `schools`/`gtk_profiles`/`regions`/`document_templates` sesuai PRD? | Setujui normalisasi aditif dengan migrasi data; atau pertahankan generik + dokumentasikan |
| D7 | Route `/cek-nuptk-nik` legacy: hapus, redirect ke `/cek-gtk`, atau 410? | Redirect ke `/cek-gtk` + wajib OTP; hapus kode uji & `Eligibility/Index.vue` |
| D8 | Data acuan produksi vs demo: daftar master yang boleh di-seed ke produksi (wilayah, jenjang, template) dan template resmi | Setujui daftar & sumber data resmi; seeder demo tetap local |
| D9 | Strategi commit: repo bukan git; inisialisasi git atau commit per paket tidak dilakukan? | Inisialisasi repo/izin commit agar tiap paket dapat di-commit & rollback |
| D10 | Cakupan mutu: apakah perbaikan 397 error Larastan & format Pint masuk Fase B (B-18) atau tugas terpisah? | Masuk B-18 sebagai paket terakhir; jangan campur dengan perubahan fungsi |
| D11 | Apakah `admin_bgtk` boleh mengakses halaman keuangan, dan tambah role `staf_keuangan`? | Pisahkan: tambah `staf_keuangan`; batasi `admin_bgtk` ke baca/monitor (tanpa persetujuan/pencairan) |
| D12 | Konfirmasi urutan & ruang lingkup Fase B (B-01…B-18) dan paket mana yang dikerjakan lebih dulu | Setujui B-01…B-02 dulu (keamanan + mock publik), lalu B-03…B-12; V1.2 setelah D5 |
| D13 | Data lama: tabel `certificates`, `rtl_reports`, `class_tasks`, `sbm_rates` dan kolom generik — diarsipkan/dihapus setelah migrasi? | Jangan hapus tanpa persetujuan terpisah; arsipkan & dokumentasikan |
| D14 | Format nomor sertifikat/surat (dari sistem persuratan instansi?), jawaban survei wajib kelulusan? | Tetapkan bersama template resmi (D5/D8) |

## 6. Definisi Selesai Fase B (Checklist Verifikasi)

- [x] B-01 & B-02: guard adapter/passphrase selesai; halaman publik (beranda, program, pengumuman) membaca DB via Service/Resource.
- [ ] Semua halaman membaca DB melalui Service/Action + Resource/DTO; tidak ada data bisnis tiruan.
- [ ] `grep -rlnE "ProgramsMock|AnnouncementsMock|PublicHomeMock" app resources/js routes` kosong.
- [ ] `grep -rnE "SASARAN123|TIDAK123|BLOKIR123|'123456'|Kode tiruan|segera|tahap berikutnya" app resources/js` kosong untuk fitur nyata.
- [ ] Mock/Fake adapter terbukti hanya `local/testing` (test container binding untuk `production`).
- [ ] Semua model punya factory; test memakai factory; seeder demo hanya `local`, idempoten; seeder produksi hanya data acuan.
- [ ] Filter/cari/urut/paginasi di server; eager loading; `preventLazyLoading` aktif non-production; empty/error state untuk DB kosong.
- [ ] Uji data besar (2.000 peserta/50 kegiatan) + laporan waktu muat sebelum/sesudah.
- [ ] Seluruh Policy/audit log/filter wilayah berfungsi; akses ditolak per peran teruji.
- [ ] `php artisan test`, `./vendor/bin/pint --test`, `./vendor/bin/phpstan analyse --memory-limit=1G`, `npm run types:check`, `npm run build` lolos.
- [ ] `docs/GAP_ANALYSIS.md` diperbarui dengan status terbaru dan bukti test.

## 7. Catatan Blocker Saat Ini

- Repo bukan git (D9) → commit per paket tertunda.
- `docs/PRD.md`/`docs/DESIGN.md`/`docs/SCREENS.md` tidak ada di folder `docs/`; PRD di root dan stack-nya berbeda dari lingkungan aktual (D2/D3).
- Keputusan desain DS-01…DS-20 (`docs/ui-review/FIX_PLAN.md`) masih menunggu jawaban D1–D7 terdahulu; tidak menghalangi B-01/B-02 tetapi perlu diselesaikan sebelum pekerjaan UI besar.
| B-07 Siklus peserta: verifikasi per berkas, konfirmasi hadir/mundur, promosi cadangan, riwayat | **SELESAI** | Migration aditif `applications.registration_code/status_notes` + `application_documents.verified_by/verified_at/retention_until`; `ParticipantStatus` + `ParticipantStatusService` (transisi tervalidasi, riwayat, audit, notifikasi, label `replaced` turunan); `ApplicationReviewService` (unggah/ganti/hapus berkas, review per berkas, catatan wajib, retensi 2 tahun); `AttendanceConfirmationService` (konfirmasi hadir, mundur, promosi cadangan tertua); `QuotaService` (validasi transisi + kunci kuota); `ParticipantController` ditulis ulang (paginasi/filter/cari server, confirm/withdraw/managerWithdraw, replaceParticipant); `ApplicationController` (dokumen peserta, `registration_code`, `mine` lengkap); `ApplicationPolicy` (`confirm`/`withdraw`/`review`); halaman `Participants/Index.vue`, `Applications/Wizard.vue`, `Applications/Mine.vue`; `ParticipantLifecycleDemoSeeder` (local) | `ParticipantLifecycleTest` (5) + seluruh 109 test lulus; PHPStan file B-07 0 error; `types:check` & `build` lulus; grep mock = 0 |Catatan deviasi: `needs_revision` tetap nama kanonik (PRD `revision`); `replaced` ("Diganti") hanya status tampilan untuk `withdrawn` yang punya histori pengganti |
| B-08 Pembelajaran, bank soal, tugas & survei | **SELESAI** | `AssessmentService` (bank soal/opsi/bobot/duplikat/preview, kunci setelah dijawab, attempt + jendela + batas percobaan + auto-submit, audit), `AssessmentGradingService` (antrean non-RTL, nilai esai + amendemen beralasan, audit, notifikasi), `TaskService` (CRUD tugas, unggah aman MIME/ukuran, ganti berkas, tugas sesi lama), `SurveyService` (survei anonim sekali + 409 + rekap agregat); Policy assessment/tugas memakai `isActiveParticipant`; recap menerima fasilitator aktivitas; controller via service + toast; route fasilitator penilaian/rekap; unduh tugas ber-Policy di `/tugas/{task}/unduh/{evaluation?}`; halaman `Panitia/BankSoal|Tasks|SurveyResults|Learning|ScoreRecap`, `Facilitator/GradingQueue|Materials`, `Applications/MyScores|TaskDetail`, `Assessments/Instructions|Take|Preview|Survey`; link dashboard panitia/fasilitator; factory `AssessmentFactory`, `AssessmentQuestionFactory`, `TaskDefinitionFactory`; `LearningDemoSeeder` (local) | `LearningAssessmentTest` (8 test, 291 assertion) + seluruh 117 test lulus (1.925 assertion); PHPStan file B-08 0 error; `types:check` & `build` lulus; grep mock bisnis = 0; Playwright 360/768/1280 px tanpa overflow/error; waktu muat lokal Bank Soal 745–840 ms, Rekap Nilai 764–862 ms, Tugas 664–740 ms, Hasil Survei 672–756 ms (dev server + Vite) |

## 8. Fase 0 & Fase 1 — Penyelesaian Peran (2026-12-23)

### 8.1 Fase 0 — Akun Nyata & Seeder (SELESAI)

- Login/akun demo statis dihapus; akun berasal dari seeder: `RoleSeeder`, `SystemAccountSeeder`, `DevDataSeeder`, `DatabaseSeeder`; konfigurasi di `config/sipk.php`; dokumentasi `docs/SEEDING.md`.
- 2FA wajib default (`ENFORCE_2FA=true`) dan production selalu; ganti sandi wajib login pertama; pengalih peran `POST /pilih-peran`; redirect per peran via `RoleHome`.
- Bukti: `SeederTest` + `RoleAccessTest` (27 test), total **141 test / 6.476 assertion lolos**; Playwright login 22 akun `@sipk.test` (form + TOTP) lolos; `types:check` + `build` lolos; Pint/Larastan file Fase 0 0 error.

### 8.2 Fase 1.1 — Matriks & Rencana (SELESAI, dokumen)

- `docs/ROLE_COMPLETION.md`: matriks peran × fitur PRD, bukti route/halaman/controller, temuan K-01…K-17, rencana paket F1-00…F1-06, definisi selesai tiap blok.
- `docs/DECISIONS.md`: D1–D14, D15–D21 (Fase 0), D22–D36 usulan Fase 1 + asumsi terbuka.
- `docs/SCREENS.md`: inventaris seluruh halaman Vue ↔ route ↔ akses ↔ status, plus matriks route sensitif belum ber-middleware peran.
- `docs/PRD.md` & `docs/DESIGN.md`: salinan dari root (acuan `AGENT_RULES.md`).

### 8.3 Fase 1.2 — Paket per Peran (MENUNGGU PERSETUJUAN)

Urutan dan isi rinci ada di `docs/ROLE_COMPLETION.md` §6. Ringkas:

| Paket | Peran | Fokus utama | Ukuran | Syarat |
| --- | --- | --- | --- | --- |
| F1-00 | Lintas | Keamanan prasyarat: K-01 (`admin_bgtk` read-only `/keuangan`, transisi hanya peran tahap), K-04 (middleware role + Policy route sensitif, cek pendaftaran klaim), K-11 (appearance/`RequirePassword`), menu `soon` yang sudah ada, halaman notifikasi dasar | S/M | Disetujui (tanpa skema) |
| F1-01 | Peserta | Kegiatan Saya lengkap, statistik dashboard dari `tte_documents` (K-10), daftar sertifikat peserta, QR render + scan kamera, klaim UI, "perlu tindakan saya", notifikasi | L | F1-00; D24 untuk klaim penuh |
| F1-02 | Panitia & Fasilitator | Menu aktif, presensi QR/review/koreksi/rekap + test, UI pembelajaran/kelas/surat, validasi presensi fasilitator, gradien akses posisi | L | F1-00; F1-01 (QR) |
| F1-03 | Admin BGTK | Akun operasional validasi peran + audit, delegasi Plh fungsional, monitoring lintas kegiatan (F-03B) + ekspor, pengumuman via Service, dashboard tindakan | M/L | F1-00; D22 (tarif/pajak) |
| F1-04 | Pimpinan/Plh | Panel sertifikat `tte_documents` + alasan/catatan input (K-02), reissue UI, dashboard teragregasi + filter/grafik/ekspor, indikator Plh | M | F1-03; D27 |
| F1-05 | Keuangan | K-03 `revealProfile`, klaim multi-rute + jendela (D24/D32), pagu/komitmen/penerima UI lengkap, tarif satu sumber (D22), antrean per peran; nominatif + SPD/kuitansi/daftar hadir/SPJ/SAKTI **setelah `docs/finance_cases.md` & template/format resmi** (D5/D23/D33) | L | F1-01; D22–D25, D32–D33 |
| F1-06 | Super Admin & lintas | Admin undangan/reset + audit (K-05), keamanan/retensi/recovery (D28), audit server-side filter/ekspor (K-14), integrasi fungsional (D29), notifikasi + `notification_logs` (D30), performa (K-16, `preventLazyLoading`), Pint/Larastan global, Playwright semua peran | M/L | semua blok; D28–D30 |

Setiap blok berhenti setelah laporan + pembaruan `ROLE_COMPLETION.md`, `GAP_ANALYSIS.md`, `BACKEND_TODO.md`, lalu menunggu persetujuan blok berikutnya.

**Blocker yang diketahui**: `docs/finance_cases.md` belum ada (nominatif), format/template resmi SPD/SPJ/SAKTI belum ada, repo bukan git (tidak ada commit per paket), baseline Pint/Larastan global belum bersih.
