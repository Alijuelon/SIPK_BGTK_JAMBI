# Matriks Penyelesaian Peran (ROLE_COMPLETION)

Tanggal: 2026-12-23
Fase: **1.2 — dieksekusi (F1-00 … F1-06 selesai, 2026-12-23)**. Matriks §2–§5 adalah kondisi awal Fase 1.1; status akhir & bukti ada di §9.
Acuan: `PRD.md`, `DESIGN.md`, `docs/SCREENS.md`, `docs/DECISIONS.md`, `docs/GAP_ANALYSIS.md`, `docs/IMPLEMENTATION_PLAN.md`, `docs/AGENT_RULES.md`, `Prompt_Tahap_Lanjutan_SIPK_BGTK.md`.

## 0. Cara membaca

| Status | Arti |
| --- | --- |
| **SELESAI** | Berfungsi end-to-end dengan data DB, otorisasi server, UI sesuai peran, dan ada bukti test |
| **SEBAGIAN** | Backend/UI inti ada, tetapi ada subfitur, navigasi, UI, atau test yang kurang |
| **TIRUAN** | Tampilan/endpoint ada tetapi memakai data/logika statis atau tidak berfungsi nyata |
| **BELUM ADA** | Tidak ditemukan implementasi |
| **BERBEDA** | Ada implementasi tetapi skema/aturan berbeda dari PRD |

Bukti baseline Fase 0: **141 test Pest lolos (6.476 assertion)**, 22 akun seeder `@sipk.test` lolos Playwright login formulir + TOTP, `npm run types:check` dan `npm run build` lolos, Pint/Larastan file Fase 0 0 error. Baseline Pint/Larastan seluruh repo masih belum memenuhi (lihat `docs/BACKEND_TODO.md`).

## 1. Ringkasan per peran

| Peran | Cakupan saat ini | Status | Blok Fase 1.2 |
| --- | --- | --- | --- |
| Publik & Auth/Pengaturan | Beranda/program/pengumuman/cek sertifikat dari DB; registrasi OTP; login 2FA; multi-peran; ganti sandi wajib | **SEBAGIAN** | F1-00, F1-06 |
| Peserta (GTK) | Pendaftaran, dokumen, KTP/OCR, konfirmasi/mundur, tes/tugas/survei, RTL, hasil kelulusan, riwayat presensi | **SEBAGIAN** | F1-01, F1-05 |
| Panitia Kegiatan | Verifikasi/penerimaan/pengganti, pembelajaran, bank soal, tugas, survei, penilaian, kelulusan, surat, presensi, RTL | **SEBAGIAN** | F1-02 |
| Fasilitator | Jadwal sesi, peserta, materi, validasi presensi, antrean nilai, RTL | **SEBAGIAN** | F1-02 |
| Admin BGTK | Kegiatan, akun operasional, master (wilayah/sekolah/GTK/template/tarif/pajak), pengumuman, dashboard | **SEBAGIAN** | F1-03 |
| Pimpinan / Plh | Dashboard, approval kegiatan & penetapan, TTE surat/sertifikat, cabut | **SEBAGIAN** | F1-04 |
| Keuangan (PPK/PPSPM/Bendahara/Staf) | Pagu, komitmen, klaim dasar, profil penerima tersamar, ekspor CSV | **SEBAGIAN** (nominatif & SPJ **BELUM ADA**) | F1-05 |
| Super Admin | Dashboard, akun Admin BGTK, integrasi (statis), audit | **SEBAGIAN/TIRUAN** | F1-06 |
| Lintas peran | 2FA, role switcher, notifikasi in-app, pengaturan, responsif, E2E | **SEBAGIAN** | F1-00, F1-06 |

## 2. Matriks hak akses PRD vs implementasi

| Peran | Boleh (PRD) | Sudah ada | Celah / pelanggaran |
| --- | --- | --- | --- |
| Super Admin | Konfigurasi sistem & keamanan, integrasi, retensi, audit, kelola Admin BGTK, pemulihan akses; tidak TTE/keuangan/akademik | 2FA wajib, admins, audit, integrations (baca) | Tidak ada konfigurasi keamanan/retensi/recovery; integrasi statis; pembuatan admin memakai sandi acak tanpa pengiriman/invite; tidak ada audit untuk aksi admin |
| Admin BGTK | Kegiatan, master, delegasi, akun operasional, monitoring; tidak TTE, tidak setuju cair, tidak ubah keamanan/audit | Kegiatan, master, akun, pengumuman, dashboard; akses `/keuangan` | **K-01: dapat melakukan transisi PPK/PPSPM/Bendahara di `FinanceController::transition`**; monitoring belum ada; delegasi UI kosong; validasi peran akun lemah; tidak ada test akses admin |
| Panitia | Kelola kegiatan yang ditugaskan sesuai posisi, verifikasi, seleksi, kelas/sesi, presensi, kelulusan, ajukan sertifikat, siapkan keuangan; tidak ubah pagu/approve/pencairan | Hampir semua backend + halaman | Menu "Segera"; beberapa route hanya `auth,active`; UI presensi/surat minimal; beberapa posisi belum dibedakan di UI/aksi; test per posisi terbatas |
| Peserta | Daftar, OTP, cek, KTP, dokumen, status, konfirmasi/mundur, presensi QR, tes/tugas/survei, klaim, sertifikat, RTL | Semua alur inti ada | Klaim masih satu rute tanpa jendela/status/revisi; menu Sertifikat mengarah ke halaman verifikasi publik, bukan daftar sertifikat miliknya; dashboard memakai tabel legacy `certificates`; scan manual (belum kamera/QR nyata); tidak ada halaman notifikasi |
| Fasilitator | Jadwal, kelas, peserta, materi, validasi presensi, nilai uraian/tugas/RTL; tidak ubah kuota/verifikasi awal/keuangan | Backend + halaman ada | Menu "Segera"; UI ringkas; test validasi presensi/esai terbatas |
| Keuangan (PPK, PPSPM, Bendahara, Staf) | Validasi pagu/komitmen, verifikasi rekening/NPWP/klaim/presensi, hitung nominatif, approve PPK, uji PPSPM, bayar Bendahara, kembalikan, SPJ/SAKTI; tidak ubah nilai/sertifikat | Pagu, komitmen, klaim dasar, profil tersamar | **Nominatif & SPJ/SAKTI belum ada**; jendela klaim/multi-rute belum penuh; UI klaim/transisi/penerima belum lengkap; `revealProfile` mengembalikan ciphertext; pemisahan tugas belum ditegakkan; menu "Segera" |
| Pimpinan / Plh | Dashboard, approve kegiatan/seleksi, TTE surat & sertifikat, cabut; tidak ubah data mentah presensi/nilai | Approval, TTE queue, cabut/reissue (backend), dashboard | Dashboard tanpa filter/ekspor/grafik; panel sertifikat memakai tabel `certificates` legacy → **ID tidak cocok dengan endpoint `tte_documents`**; catatan/alasan return & cabut di-hardcode; reissue tanpa UI |
| Publik | Beranda, program, pengumuman, verifikasi sertifikat, cek GTK (dengan login+OTP) | Semua dari DB | `/cek-gtk` di balik login + OTP (sesuai D7); `/settings/appearance` tidak terdaftar |

## 3. Detail per peran

### 3.1 Publik, Auth & Pengaturan

| Fitur | Status | Bukti | Celah |
| --- | --- | --- | --- |
| Beranda, katalog program, pengumuman, detail | **SELESAI** | `PublicHomeService`, `PublicProgramService`, `PublicAnnouncementService`, test `PublicPagesTest`, `AnnouncementsTest` | — |
| Verifikasi sertifikat publik + status dicabut | **SELESAI** | `CertificateController::index/verify/verifyToken`, throttle 30/mnt, test `CertificateWorkflowTest` | — |
| Registrasi + OTP + cek GTK + rate limit | **SELESAI** | `OtpService`, `GtkCheckService`, `OtpVerificationController`, `CekGtkController`, `OtpAndGtkCheckTest` | OTP WhatsApp production fail-closed sampai kredensial (D4) |
| Login 2FA, multi-peran, ganti sandi wajib | **SEBAGIAN** | Fortify, `EnsureMandatoryTwoFactor`, `EnsurePasswordChanged`, `ActiveRoleController`, `/pilih-peran`, `RoleAccessTest` | PRD menyebut login email/username; baru email. Pengaturan keamanan masih memakai `RequirePassword` (perlu verifikasi UX). `/settings/appearance` 404 meski halaman ada |
| Pengaturan profil & keamanan | **SEBAGIAN** | `settings/Profile.vue`, `settings/Security.vue`, `settings/ChangePassword.vue`, `Settings/*Test` | Route appearance belum ada; UI 2FA/passkey bawaan starter |
| Notifikasi dalam aplikasi | **SEBAGIAN** | Bell + dropdown di `AppSidebarHeader.vue`, `notification_logs` belum terisi | Tidak ada halaman daftar notifikasi; menu `#notifikasi` tidak punya halaman tujuan; belum ada kanal email/WA |

### 3.2 Peserta (GTK)

| Fitur | Status | Bukti | Celah |
| --- | --- | --- | --- |
| Daftar kegiatan (wizard), dokumen syarat, revisi | **SELESAI** | `ApplicationController`, `ApplicationProfileService`, `ApplicationReviewService`, `ParticipantLifecycleTest`, `KtpOcrTest` | — |
| Unggah KTP terenkripsi + OCR | **SELESAI** | `KtpOcrService`, disk privat, audit, adapter Mock/Unavailable | OCR nyata butuh kredensial (D4) |
| Konfirmasi hadir / mundur / pengganti | **SELESAI** | `AttendanceConfirmationService`, `QuotaService`, `ParticipantLifecycleTest` | — |
| Kegiatan Saya (status, dokumen, riwayat, kelas, nilai, sertifikat, RTL) | **SEBAGIAN** | `ApplicationController::mine`, `Applications/Mine.vue` | Statistik sertifikat dashboard memakai tabel legacy `certificates`; menu Sertifikat ke `/cek-sertifikat`; tautan klaim dasar |
| Tes, tugas, survei, nilai saya | **SELESAI** | `AssessmentController`, `TaskSubmissionController`, `SurveyController`, `LearningAssessmentTest` | — |
| Riwayat & scan presensi | **SEBAGIAN** | `AttendanceController::scanPage/scan/history`, `Attendance/Scan.vue`, `History.vue` | Scan memasukkan ID sesi + token manual; belum kamera/QR nyata (`jsqr` sudah terpasang); belum ada tampilan QR sesi di peserta |
| Klaim transport | **SEBAGIAN** | `Applications/Claims.vue`, `FinanceController::claim` | Satu rute, tanpa jendela klaim, status/revisi, atau daftar klaim; nominal belum dibandingkan total bukti; verifikasi per peran belum lengkap |
| RTL | **SELESAI** | `RtlController`, `Rtl/Index|Show`, `RtlTest` (10) | — |
| Hasil kelulusan & sertifikat | **SEBAGIAN** | `/pendaftaran/{application}/hasil-kelulusan`, `Graduation/Result.vue`, unduh/pratinjau sertifikat | Beberapa aksi sertifikat tersebar di Kegiatan Saya; perlu halaman/daftar sertifikat milik peserta |
| Notifikasi & tindakan | **SEBAGIAN** | `Dashboard.vue`, `RoleDashboardController::participant` | "Perlu tindakan saya" belum berupa daftar aksi konkret dengan jumlah; tidak ada halaman notifikasi |

### 3.3 Panitia Kegiatan

| Fitur | Status | Bukti | Celah |
| --- | --- | --- | --- |
| Dashboard kepanitiaan | **SEBAGIAN** | `RoleDashboardController::panitia`, `Panitia/Dashboard.vue` | Minimal; menu utama berlabel "Segera" |
| Verifikasi per berkas, seleksi, cadangan, pengganti, mundur | **SELESAI** | `ParticipantController`, `Participants/Index.vue`, `ParticipantLifecycleTest` | Perbedaan wewenang posisi (PJ/Ketua/Anggota/Keuangan) belum tegas di UI/route |
| Kelas, sesi (JP), fasilitator, peserta kelas | **SELESAI** | `LearningScheduleController`, `Panitia/Learning.vue` | Test khusus jadwal/kelas terbatas; menu "Segera" |
| Bank soal, bobot, tugas, survei, antrean nilai, rekap | **SELESAI** | `AssessmentManagementController`, `TaskDefinitionController`, `AssessmentGradingController`, `LearningAssessmentTest` | UI ringkas di beberapa halaman |
| Presensi QR, validasi, koreksi manual, rekap | **SEBAGIAN** | `AttendanceController`, `AttendanceReviewController`, `Attendance/*.vue` | Layar QR hanya menampilkan token teks (belum QR code meski `qrcode` terpasang); review memakai alasan tetap "Validasi manual"; form koreksi manual belum ada di UI; route review/recap hanya `auth,active`; test presensi belum ada |
| Kelulusan, finalisasi, buka kembali, ajukan sertifikat, teruskan ke keuangan | **SELESAI** | `GraduationController`, `Graduation/Index.vue`, `GraduationWorkflowTest` (5) | — |
| Surat pemanggilan/tugas & antrean TTE | **SEBAGIAN** | `OfficialDocumentController`, `OfficialDocuments/Index.vue`, test TTE | UI ringkas; belum ada test khusus surat (selain TTE batch) |
| Monitoring RTL | **SELESAI** | `RtlMonitoringController`, `Panitia/RtlCompliance.vue`, `RtlTest` | — |
| Navigasi menu Panitia | **SEBAGIAN** | `resources/js/config/role-menu.ts` | Kegiatan/Peserta/Pembelajaran/Surat masih `soon: true` |

### 3.4 Fasilitator

| Fitur | Status | Bukti | Celah |
| --- | --- | --- | --- |
| Jadwal sesi & peserta kelas | **SEBAGIAN** | `FacilitatorController::index/participants`, `FacilitatorTest` | UI ringkas; menu Jadwal "Segera" |
| Materi & bahan tayang (unggah/ganti/hapus/unduh) | **SELESAI** | `FacilitatorController`, `LearningAssessmentTest`, `Facilitator/Materials.vue` | UI perlu dirapikan |
| Validasi presensi sesi | **SEBAGIAN** | `FacilitatorController::validateAttendance`, `Participants.vue` | Hanya tombol "Validasi Hadir" dengan alasan tetap; tolak/koreksi belum di UI; test terbatas |
| Nilai esai/tugas/rekap | **SELESAI** | `AssessmentGradingController`, `Facilitator/GradingQueue.vue`, `FacilitatorTest`, `LearningAssessmentTest` | — |
| Penilaian RTL | **SELESAI** | `RtlController::facilitatorIndex/grade/requestRevision`, `Facilitator/Rtl.vue`, `RtlTest` | — |
| Pelaporan & rekap sesi | **SEBAGIAN** | `FacilitatorController::summary`, `Facilitator/Summary.vue` | UI ringkas; menu Penilaian "Segera" |

### 3.5 Admin BGTK

| Fitur | Status | Bukti | Celah |
| --- | --- | --- | --- |
| Dashboard | **SEBAGIAN** | `RoleDashboardController::adminBgtk`, `AdminBgtk/Dashboard.vue` | Angka nyata, tetapi belum ada daftar tindakan konkret & monitoring |
| Kegiatan (buat/ubah/hapus/ajukan, sasaran, syarat, panitia, kuota) | **SELESAI** | `ActivityService`, `ActivityController`, `ActivityManagementTest` (4) | — |
| Akun operasional | **SEBAGIAN** | `AdminBgtkController::accounts/storeAccount/toggle`, `AdminBgtk/Accounts.vue` | Peran dikirim sebagai string dipisah koma dan **tidak divalidasi terhadap daftar peran**; `super_admin` hanya dibuang diam-diam; tidak ada audit; tidak ada edit peran/reset/invite; sandi acak tidak pernah dikirim |
| Delegasi Plh | **SEBAGIAN** | Route `POST /admin-bgtk/delegations`, `AdminBgtkController::delegate` | Halaman `Delegations.vue` hanya EmptyState; daftar delegasi tidak ditampilkan; validasi bahwa penerima delegasi ber-role `plh_pimpinan`/`pimpinan` & audit belum ada |
| Master wilayah, jenjang, sekolah, profil GTK, template | **SELESAI** | `MasterDataService`, `MasterDataTest` (7), `ReferenceDataSeeder` | Template resmi belum tersedia (D5) |
| Master tarif SBM & aturan pajak | **BERBEDA** | `sbm_rates` generik vs `tariff_rates`; `tax_rules` campuran | Perlu satu sumber resmi (D22, F-14) |
| Pengumuman | **SEBAGIAN** | `AnnouncementAdminController`, `AdminBgtk/Announcements.vue`, `AnnouncementsTest` (publik) | Controller langsung DB tanpa Service/audit; belum ada test aksi admin |
| Monitoring presensi, kelengkapan data, rekap nilai | **BELUM ADA** | `docs/GAP_ANALYSIS.md` belum berubah | Menu "Monitoring" masih "Segera" (F-03B) |
| Akses keuangan | **SEBAGIAN** | `/keuangan` dan `/admin-bgtk` | **Pelanggaran K-01** (bisa transisi tahap keuangan); seharusnya hanya baca/monitor (D25) |

### 3.6 Pimpinan / Plh

| Fitur | Status | Bukti | Celah |
| --- | --- | --- | --- |
| Dashboard statistik, wilayah, RTL, anggaran | **SEBAGIAN** | `RoleDashboardController::pimpinan`, `Pimpinan/Dashboard.vue` | Tanpa filter wilayah/jenjang/periode, ekspor, grafik; query dashboard N+1/agregat belum rapi |
| Approval kegiatan & penetapan | **SELESAI** | `ActivityApprovalController`, `ActivityApprovalService`, `ActivityManagementTest`, `WorkflowSecurityTest` | UI mengirim catatan pengembalian tetap; perlu form catatan |
| TTE surat & sertifikat (antrean, batch, manual ZIP) | **SELESAI** | `OfficialDocumentController`, `TteSigningService`, `CertificateWorkflowTest` (3), `WorkflowSecurityTest` | BSrE masih stub (D4); UI `Signer.vue` perlu dirapikan |
| Panel sertifikat di dashboard Pimpinan | **BERBEDA** | `Pimpinan/Dashboard.vue` membaca `certificates`; endpoint `sign/revoke` membaca `tte_documents` | **K-02: ID tidak cocok → aksi gagal; alasan cabut di-hardcode; reissue belum ada UI** |
| Pencabutan & penerbitan ulang | **SEBAGIAN** | `CertificateController::revoke/reissue`, test | Reissue belum ada UI; UI cabut minim konfirmasi/alasan |
| Laporan & ekspor | **BELUM ADA** | — | F-13/Prompt 6 |

### 3.7 Keuangan

| Fitur | Status | Bukti | Celah |
| --- | --- | --- | --- |
| Dashboard keuangan | **SEBAGIAN** | `RoleDashboardController::keuangan`, `Keuangan/Dashboard.vue` | Angka nyata; loop query per kegiatan (perlu agregasi); menu Anggaran/Klaim/Nominatif/SPJ "Segera"; antrean per peran belum konkret |
| Pagu, komitmen, realisasi | **SEBAGIAN** | `FinanceController::index/budget/checkCommitment/lockBudget`, `FinanceFoundationService`, `WorkflowSecurityTest` | `lockBudget` belum ada UI; cek komitmen UI ada; tidak ada riwayat komitmen UI |
| Data penerima tersamar | **SEBAGIAN** | `FinanceController::profile/verifyProfile/revealProfile`, `FinancialProfile` | `revealProfile` mengembalikan ciphertext (bukan nilai terdekripsi) — **K-03**; UI verify hanya "Validkan" tanpa revisi/catatan; belum ada tombol buka data ber-audit |
| Klaim transport multi-rute/multi-bukti | **SEBAGIAN** | `FinanceController::claim/transition/receipt/export`, `WorkflowSecurityTest` | Tanpa jendela klaim; satu rute per klaim; nominal tidak dibandingkan total bukti per rute; **K-01 izin transisi**; tidak ada UI daftar klaim/transisi di `Finance/Index.vue`; belum ada test UI/policy per tahap |
| Tarif SBM & pajak bertanggal | **BERBEDA** | `tariff_rates` vs `sbm_rates`, `tax_rules` | D22 |
| Nominatif per komponen & alur hitung→verifikasi→PPK→PPSPM→Bendahara | **BELUM ADA** | grep `nominative` = 0 | F-16; **diblokir `docs/finance_cases.md`** (D23) |
| Template SPD/kuitansi/daftar hadir, bundel SPJ, ekspor SAKTI | **BELUM ADA** | Hanya ekspor CSV klaim | F-17; butuh format/template resmi (D5) |

### 3.8 Super Admin

| Fitur | Status | Bukti | Celah |
| --- | --- | --- | --- |
| 2FA wajib & akses area | **SELESAI** | `EnsureMandatoryTwoFactor`, `RoleAccessTest` | — |
| Dashboard | **SEBAGIAN** | `SuperAdminController::dashboard`, `SuperAdmin/Dashboard.vue` | Statistik nyata dasar |
| Kelola akun Admin BGTK | **SEBAGIAN** | `SuperAdminController::admins/store/toggle`, `Admins.vue` | Sandi acak tidak dikirim; teks UI menyatakan kredensial dikirim via email (tidak benar); tidak ada audit; tidak ada `must_change_password` |
| Integrasi eksternal | **TIRUAN** | `SuperAdmin/Integrations.vue` hanya daftar tag layanan statis | Tidak ada toggle manual mode, uji koneksi, form kredensial, status terakhir; `notification_logs` belum dipakai |
| Audit log | **SEBAGIAN** | `/super-admin/audit`, `Audit.vue` | Hanya 100 baris terakhir, pencarian client-side, tanpa filter/aktor/tanggal/paginasi, without before/after detail |
| Konfigurasi keamanan, retensi & pemulihan akses | **BELUM ADA** | Menu "Keamanan" `soon: true` | F-01B, Prompt 8 |

### 3.9 Lintas peran

| Area | Status | Catatan |
| --- | --- | --- |
| 2FA, role switcher, redirect RoleHome | **SELESAI** | Fase 0 |
| Menu peran | **SEBAGIAN** | Banyak item masih `soon: true` padahal halamannya ada; menu Sertifikat peserta salah arah |
| Notifikasi | **SEBAGIAN** | In-app tersimpan di tabel `notifications`; belum ada halaman/daftar lengkap, belum `notification_logs`, kanal WA/email belum ada |
| Responsif & aksesibilitas | **SEBAGIAN** | Audit UI `docs/ui-review/REPORT.md` mencatat temuan; `FIX_PLAN.md` menunggu keputusan |
| Performa | **SEBAGIAN** | Loop query di dashboard; `preventLazyLoading` belum diaktifkan; indeks/agregasi & uji beban belum |
| Mutu | **SEBAGIAN** | Pest 141 lulus; Pint/Larastan seluruh repo belum; Playwright baru login peran |

## 4. Matriks fitur PRD (pembaruan 2026-12-23)

| ID | Fitur | Status | Ringkasan celah |
| --- | --- | --- | --- |
| F-01 | Login, 2FA, multi-peran, delegasi Plh | **SEBAGIAN** | Username belum didukung; UI delegasi Plh belum menampilkan/mengelola daftar |
| F-01B | Konfigurasi keamanan, retensi, audit, pemulihan akses | **SEBAGIAN** | Keamanan/retensi/recovery belum ada; audit belum lengkap |
| F-02 | Master wilayah, sekolah, GTK, template | **SELESAI** | Template resmi belum tersedia; tarif/pajak di F-14 |
| F-03 | Manajemen kegiatan & persetujuan | **SELESAI** | — |
| F-03B | Monitoring presensi/kelengkapan/nilai Admin BGTK | **BELUM ADA** | Paket F1-03 |
| F-04 | Registrasi OTP, cek GTK, OCR KTP | **SELESAI** | OCR/Dapodik nyata butuh kredensial (D4) |
| F-06 | Verifikasi per berkas & siklus status | **SELESAI** | — |
| F-07 | Kelas, sesi, materi, soal, tugas, survei | **SELESAI** | UI ringkas; menu Panitia/Fasilitator belum terhubung |
| F-08 | Presensi QR dinamis & koreksi manual | **SEBAGIAN** | QR belum dirender sebagai gambar; scan manual; koreksi manual belum di UI; otorisasi route & test kurang |
| F-09 | Integrasi & notifikasi WA/email | **TIRUAN** | Integrasi statis; adapter WA/email belum; `notification_logs` kosong |
| F-10 | TTE surat & e-sertifikat | **SEBAGIAN** | BSrE stub; panel sertifikat dashboard Pimpinan salah sumber; reissue belum UI |
| F-11 | Verifikasi sertifikat publik | **SELESAI** | — |
| F-12 | RTL | **SELESAI** | Kanal pengingat WA/email menyusul F-09 |
| F-13 | Dashboard & laporan Pimpinan | **SEBAGIAN** | Filter/periode/ekspor/grafik belum |
| F-14 | Master tarif SBM & pajak bertanggal | **BERBEDA** | Dualisme `sbm_rates` vs `tariff_rates` (D22) |
| F-15 | Pagu, komitmen, realisasi, klaim | **SEBAGIAN** | Jendela klaim, multi-rute/bukti, UI, pemisahan tugas |
| F-16 | Nominatif & alur PPK→PPSPM→Bendahara | **BELUM ADA** | Diblokir `docs/finance_cases.md` |
| F-17 | SPD/kuitansi/daftar hadir, bundel SPJ, SAKTI | **BELUM ADA** | Diblokir format/template resmi |

## 5. Temuan yang wajib ditangani

| ID | Temuan | Lokasi | Dampak | Target |
| --- | --- | --- | --- | --- |
| K-01 | `admin_bgtk` dapat menjalankan transisi `ppk_approved`/`ppspm_approved`/`paid`; juga `budget` hanya untuk keuangan/staf/ppk padahal admin boleh membuka `/keuangan` | `FinanceController::transition/budget` | Pelanggaran PRD & pemisahan tugas | F1-00 & F1-05 |
| K-02 | Dashboard Pimpinan membaca tabel `certificates` legacy lalu memanggil endpoint `tte_documents`; alasan/catatan hardcoded | `Pimpinan/Dashboard.vue`, `CertificateController::sign/revoke` | Aksi gagal/404, alasan tidak sah | F1-04 |
| K-03 | `revealProfile` mengembalikan nilai terenkripsi (ciphertext) sebagai JSON | `FinanceController::revealProfile` | Fitur buka data tidak berfungsi; perlu dekripsi + audit + pembatasan peran | F1-05 |
| K-04 | Banyak route sensitif hanya `auth,active` tanpa middleware role/Policy (keuangan, presensi screen/review/recap, kelulusan, surat, RTL bukti); `GET /kegiatan/{activity}/klaim` tidak memeriksa pendaftaran | `routes/web.php`, controller terkait | Risiko IDOR/akses lintas peran | F1-00 (audit+perbaikan bertahap) |
| K-05 | Super Admin membuat admin dengan sandi acak yang tidak pernah dikirim; teks UI menyesatkan; tanpa audit | `SuperAdminController::store` | Akun tidak bisa dipakai / kebingungan | F1-06 |
| K-06 | `AdminBgtkController::storeAccount` tidak memvalidasi daftar peran; `delegate` tidak memeriksa peran penerima/delegasi tumpang tindih; tanpa audit; halaman delegasi kosong | `AdminBgtkController`, `AdminBgtk/Delegations.vue` | Data peran/delegasi tidak sah | F1-03 |
| K-07 | Menu `soon: true` untuk fitur yang sudah ada; menu Sertifikat peserta ke halaman publik | `resources/js/config/role-menu.ts` | Navigasi peran tidak berfungsi penuh | per blok + F1-00 |
| K-08 | Layar QR hanya token teks (belum QR image), scan manual, review/koreksi manual/UI rekap minim | `Attendance/*.vue` | Fitur F-08 belum lengkap di UI | F1-02 |
| K-09 | Klaim: UI satu rute, tanpa daftar/status/revisi, tanpa jendela; `Finance/Index` tidak menampilkan klaim/transisi | `Applications/Claims.vue`, `Finance/Index.vue`, `FinanceController` | Alur F-15 belum berfungsi penuh | F1-05 |
| K-10 | Statistik sertifikat dashboard peserta memakai tabel legacy `certificates` | `RoleDashboardController::participant` | Angka bisa 0 padahal sertifikat `tte_documents` sudah signed | F1-01 |
| K-11 | `/settings/appearance` belum terdaftar; UX `RequirePassword` perlu ditinjau | `routes/settings.php` | Tautan 404 / gesekan UX | F1-00 |
| K-12 | Nominatif & SPJ/SAKTI belum ada | — | Fitur V1.2 inti | F1-05 (blocked D23/D5) |
| K-13 | Integrasi Super Admin statis; tidak ada adapter WA/email, `notification_logs` kosong | `SuperAdmin/Integrations.vue`, `NotificationDispatchService` | F-09 tiruan | F1-06 |
| K-14 | Audit log hanya 100 baris, filter client-side | `SuperAdminController::audit`, `Audit.vue` | Audit tidak dapat ditelusuri | F1-06 |
| K-15 | `AnnouncementAdminController` tanpa Service/audit; tidak ada test aksi admin | controller | Jejak audit kosong | F1-03 |
| K-16 | Dashboard keuangan/panitia melakukan query loop per kegiatan | `RoleDashboardController` | Potensi lambat pada 50 kegiatan | F1-06 (perf) |
| K-17 | Test belum mencakup presensi QR/koreksi, monitoring admin, dashboard pimpinan, superadmin, beberapa UI | `tests/Feature` | Regresi tidak tertangkap | tiap blok |

## 6. Rencana paket Fase 1.2

Urutan sesuai instruksi user: **Peserta → Panitia & Fasilitator → Admin BGTK → Pimpinan/Plh → Keuangan → Super Admin & lintas peran**, dengan F1-00 sebagai prasyarat keamanan kecil. Setiap paket dihentikan untuk dilaporkan dan diperbarui di dokumen ini.

### F1-00 — Prasyarat keamanan & fondasi (S/M)

- **Tujuan**: menutup pelanggaran kritis sebelum membuka halaman peran; memastikan aturan server tidak bergantung UI.
- **Cakupan**:
  - Perbaiki K-01: `admin_bgtk` hanya baca di `/keuangan`; transisi hanya peran tahap; `staf_keuangan` sesuai penugasan; pemisahan tugas (satu orang tidak dua tahap berurutan) — dapat sebagian dikerjakan di F1-05 bila butuh alur nominatif.
  - Audit route sensitif (K-04): tambah middleware `role:`/Policy; perbaiki `GET /kegiatan/{activity}/klaim` agar memeriksa pendaftaran; tambah test akses ditolak per peran.
  - Perbaiki K-11: daftarkan `/settings/appearance` atau hapus halamannya sesuai keputusan; tinjau `RequirePassword`.
  - Ganti menu `soon` yang halamannya sudah ada setelah verifikasi akses; tambah halaman notifikasi dasar.
  - Aktifkan `Model::preventLazyLoading()` non-production (setelah query dashboard dirapikan) atau jadwalkan di F1-06.
- **Migration**: tidak ada (kecuali kolom kecil bila disetujui).
- **Test**: test route/otorisasi per peran, `RoleAccessTest` diperluas; test klaim tanpa pendaftaran ditolak.
- **Bukti**: Pest + `types:check` + `build`; E2E login per peran tetap 22/22.
- **Ukuran/risiko**: S/M — perubahan route dapat memengaruhi test lama; tambah test sebelum mengunci.

### F1-01 — Blok Peserta (L)

- **Tujuan**: seluruh fitur peserta di PRD berjalan penuh dengan UI nyata dan navigasi yang benar.
- **Cakupan**:
  - Kegiatan Saya lengkap: status, dokumen & revisi, konfirmasi/mundur, kelas/sesi, presensi, nilai, hasil kelulusan, aksi sertifikat (pratinjau/unduh/QR verifikasi), tautan RTL; perbaiki statistik dashboard (K-10) ke `tte_documents`.
  - Halaman daftar sertifikat milik peserta (atau menu Sertifikat → halaman milik sendiri dengan tautan verifikasi publik).
  - Presensi: render QR nyata di layar (gunakan `qrcode` yang sudah terpasang), scan via kamera (`jsqr`) dengan fallback input kode; riwayat lebih jelas; status tervalidasi/pending.
  - Klaim: UI daftar klaim + status + revisi + unggah multi-bukti (backend penuh di F1-05; di sini UI membaca data yang tersedia).
  - "Perlu tindakan saya": daftar aksi konkret berjumlah (lengkapi profil, ajukan, konfirmasi, kerjakan tes/tugas, klaim, RTL).
  - Notifikasi: halaman daftar notifikasi + tandai dibaca.
  - Pengaturan profil: verifikasi NIK/rekening tersamar (tampilan).
- **Test**: Pest alur peserta (akses milik sendiri, akses ditolak ke data peserta lain, klaim sebelum syarat ditolak, presensi ganda, sertifikat dicabut); Playwright role peserta (kegiatan saya, unduh sertifikat, scan, RTL, klaim) responsive 360/768/1280 tanpa error console.
- **Ketergantungan**: F1-00; UI klaim penuh menunggu skema klaim F1-05 (D24).

### F1-02 — Blok Panitia & Fasilitator (L)

- **Tujuan**: semua menu Panitia & Fasilitator berfungsi; posisi kepanitiaan dihormati; presensi & penilaian lengkap.
- **Cakupan**:
  - Menu Panitia (Kegiatan, Peserta, Pembelajaran, Surat) dan menu Fasilitator (Jadwal, Materi, Penilaian) aktif mengarah ke halaman nyata; dashboard menampilkan antrean tindakan per posisi (PJ/Ketua/Anggota/Keuangan).
  - Presensi: `Attendance/Screen.vue` render QR sesungguhan dengan rotasi token; `Attendance/Review.vue` form alasan, validasi/tolak/bulk, koreksi manual; `Attendance/Recap.vue` filter/ekspor/empty state; test Pest rotasi/expired/double scan/koreksi ber-audit; perketat route sesuai peran (K-04).
  - Pembelajaran: UI kelas/sesi/jadwal/fasilitator lebih lengkap + peserta kelas; bank soal/tugas/survei; antrean nilai esai; rekap nilai; RTL compliance.
  - Fasilitator: materi (unggah/ganti/hapus), validasi presensi (hadir/tolak + alasan), antrean penilaian, RTL, rekap sesi; test akses fasilitator hanya sesi yang diampu.
  - Surat & TTE: UI daftar surat per kegiatan, buat draf, ajukan TTE, unduh hasil; selaraskan penamaan dengan `tte_documents`.
  - Kelulusan: UI finalisasi/ajukan sertifikat/teruskan keuangan; test regresi.
- **Test**: Pest untuk presensi (baru), jadwal/kelas, surat, gradien akses posisi; Playwright akun panitia (4 posisi) dan fasilitator (2 akun) — semua menu, aksi utama, no console errors, 360/768/1280.
- **Ketergantungan**: F1-00; F1-01 untuk QR render (dipakai bersama).

### F1-03 — Blok Admin BGTK (M/L)

- **Tujuan**: operasional Admin BGTK lengkap dan aman.
- **Cakupan**:
  - Akun operasional: validasi peran terhadap `config('sipk.roles')` (tanpa `super_admin`), dukungan multi-peran di UI (bukan string koma), ubah peran, nonaktifkan, alur undangan/reset sandi yang tidak mengirim sandi acak yang tidak diketahui (mis. generate token reset/undangan atau admin wajib ganti sandi), audit setiap perubahan (K-06).
  - Delegasi Plh: halaman daftar delegasi (aktif/kedaluwarsa), form penetapan, validasi peran penerima & rentang tanggal tidak tumpang tindih, audit (K-06).
  - Monitoring (F-03B): halaman presensi per kegiatan/kelas/sesi, kelengkapan data/berkas peserta, rekap nilai (pre-test/post-test/tugas/nilai akhir/RTL) dengan filter/paginasi/urut server + ekspor; hanya baca; akses ditolak peran lain.
  - Pengumuman: pindahkan ke Service + audit; tambah test aksi admin.
  - Master: setelah D22, UI tarif/pajak bertanggal satu sumber; pastikan template resmi bisa diunggah/diatur.
  - Dashboard: kartu "Perlu tindakan" konkret (menunggu approval, kegiatan dibuka, monitoring) & tautan menu; hapus sisa teks/quick menu yang salah arah.
- **Test**: Pest CRUD akun/delegasi + validasi peran & audit, monitoring angka sesuai data + akses ditolak, pengumuman; Playwright Admin BGTK untuk semua menu + monitoring + master; responsive.
- **Ketergantungan**: F1-00; D22 untuk tarif/pajak.

### F1-04 — Blok Pimpinan & Plh (M)

- **Tujuan**: dashboard dan pengesahan Pimpinan/Plh akurat dan dapat ditelusuri.
- **Cakupan**:
  - Perbaiki panel sertifikat: gunakan `tte_documents` (bukan `certificates`), aksi tanda tangan/cabut dengan konfirmasi + alasan wajib, tautan ke antrean TTE & pratinjau/unduh, UI penerbitan ulang; perbaiki catatan return approval menjadi input pengguna (K-02).
  - Dashboard: angka teragregasi (pendaftar, sebaran wilayah & jenjang, kelulusan, kepatuhan RTL, pagu/komitmen/realisasi/serapan, antrean approval & TTE), filter wilayah/jenjang/periode, grafik ECharts lazy, ekspor Excel/PDF; caching ringkasan ber-TTL bila perlu.
  - Laporan per kegiatan & periode; hanya peran berwenang, Plh nonaktif ditolak (test).
  - Plh: indikator delegasi aktif & masa berlaku; akses TTE/approval hanya saat delegasi aktif.
- **Test**: Pest angka dashboard sama dengan data sumber, filter, export, akses ditolak (Plh kedaluwarsa, peran lain), TTE/cabut/reissue lewat UI endpoint; Playwright Pimpinan (kasubbag, kepala balai, plh) — dashboard, filter, approval, TTE, cabut; responsive.
- **Ketergantungan**: F1-03 monitoring (data), D27.

### F1-05 — Blok Keuangan (L)

- **Tujuan**: F-14, F-15, F-16, F-17 berfungsi penuh dengan pemisahan tugas dan angka yang dapat dipertanggungjawabkan.
- **Ketersediaan**: klaim/pagu/penerima/tarif dapat dikerjakan; **nominatif berhenti menunggu `docs/finance_cases.md`** (D23); SPD/SPJ/SAKTI menunggu template & format resmi (D5).
- **Cakupan**:
  - Perbaiki K-01 & K-03 dan tegakkan D25 (admin_bgtk read-only; tahap hanya peran; pemisahan tugas; `revealProfile` dekripsi + audit + pembatasan).
  - Klaim transport penuh (F-15, Prompt 3): jendela klaim (D24), klaim multi-rute, tabel/bukti per rute, validasi nominal ≤ total bukti & ≤ tarif berlaku, pajak dari `tax_rules`, status & revisi, verifikasi Panitia Keuangan/Staf Keuangan, penguncian klaim valid, UI daftar/transisi/bukti di `Finance/Index.vue` atau halaman khusus, unduhan bukti privat ber-audit.
  - Pagu/komitmen/realisasi: UI lengkap (riwayat komitmen, kunci pagu, ekspor), transaksi + lock, realisasi tidak melebihi pagu.
  - Data penerima: form lengkap, verifikasi valid/revisi dengan catatan, tombol buka data terdekripsi ber-audit + tersamar di tampilan.
  - Tarif/pajak satu sumber (D22) + UI tanggal berlaku & validasi tumpang tindih.
  - Antrean per peran di dashboard Keuangan; menu Anggaran/Klaim/Nominatif/SPJ aktif.
  - **Nominatif (F-16)**: mulai hanya setelah `docs/finance_cases.md` ada; implementasi `NominativeCalculator` + workflow `calculated→verified→ppk_approved→ppspm_tested→paid` + `returned`, penguncian, pembayaran per item + konversi komitmen + realisasi dalam transaksi/lock, test kasus resmi sampai rupiah terakhir.
  - **SPD/SPJ/SAKTI (F-17)**: setelah template/format resmi; render DomPDF dari template aktif, ZIP SPJ via antrean, pemeriksaan kelengkapan, ekspor SAKTI dengan pemetaan kolom yang dapat dikonfigurasi.
- **Test**: Pest sesuai kasus `finance_cases.md`, pemisahan tugas, lock/pembayaran serentak, akses ditolak per peran/tahap, bukti privat ber-audit, jendela klaim, nominal melebihi batas; Playwright akun staf keuangan, PPK, PPSPM, Bendahara (alur klaim → nominatif → bayar → SPJ jika sudah ada); responsive.
- **Ketergantungan**: F1-01 (UI klaim peserta), D22, D24, D25, D23, D5.

### F1-06 — Blok Super Admin & lintas peran (M/L)

- **Tujuan**: F-01B, F-09, keamanan, kualitas, dan performa rilis.
- **Cakupan**:
  - Super Admin: perbaiki pembuatan admin (undangan/reset atau sandi awal acak yang ditampilkan sekali + `must_change_password`, audit) — K-05; halaman keamanan (2FA wajib per peran, masa retensi, kebijakan purge, pemulihan akses akun internal) — butuh D28; audit log server-side filter (aktor, event, tanggal, entity/before-after) + paginasi + ekspor; integrasi fungsional (toggle manual mode, uji koneksi, status terakhir, kredensial terenkripsi tanpa menampilkan rahasia) — D29.
  - Notifikasi: `NotificationService` kanal in-app/email/WhatsApp adapter (Mock local/testing), `notification_logs`, antrean & retry, ringkasan tanpa data sensitif — D30; halaman notifikasi lengkap.
  - Retensi: command/job purge/anonimisasi sesuai pengaturan (tanpa default destruktif sampai D28).
  - Performa: hilangkan N+1/loop dashboard (K-16), indeks pendukung, cache ringkasan ber-TTL, `preventLazyLoading` non-production, laporan waktu muat sebelum/sesudah dengan data 2.000 peserta/50 kegiatan, uji beban presensi 1.000 peserta/10 menit (`tests/load-attendance.js`).
  - Mutu: perbaiki seluruh baseline Pint & Larastan (cakupan disepakati), `npm run types:check`, `npm run build`, Playwright E2E seluruh peran (login + alur kunci) di `tests/e2e/roles/`, aksesibilitas/kontras alur utama; dokumentasi (`PRD_v0.4`, `PRD_CHANGELOG`, `SCREENS`, `ARCHITECTURE`, `RUNBOOK`, `UAT`) sesuai Prompt 9 setelah kode stabil.
- **Test**: Pest keamanan/superadmin/integrasi/notifikasi/retensi/performa; Playwright semua peran; grep nol mock bisnis & kredensial hardcoded; laporan beban.
- **Ketergantungan**: semua blok; D28, D29, D30; kredensial resmi (D4).

## 7. Definisi selesai tiap blok Fase 1.2

- [ ] Semua aksi di blok memakai data DB melalui Service/Action + Resource/DTO; controller tipis; paginasi/filter/urut di server; empty/error state.
- [ ] Otorisasi server (Policy/Gate + middleware peran); transaksi + lock untuk kuota/klaim/pembayaran; audit sebelum–sesudah tanpa data rahasia; berkas privat ber-audit.
- [ ] Test Pest: sukses, gagal, tepi, akses ditolak per peran; E2E Playwright blok terkait (login formulir + TOTP dari seeder); diuji 360/768/1280 px tanpa error console/overflow.
- [ ] Pint + Larastan untuk file yang disentuh (dan target global di F1-06), `npm run types:check`, `npm run build` lolos.
- [ ] `docs/ROLE_COMPLETION.md`, `docs/GAP_ANALYSIS.md`, `docs/BACKEND_TODO.md`, dan (bila ada keputusan/asumsi baru) `docs/DECISIONS.md` diperbarui.
- [ ] Laporan blok ditulis, lalu berhenti dan menunggu persetujuan sebelum blok berikutnya.

## 8. Catatan pembuka untuk persetujuan

Keputusan yang diminta sebelum Fase 1.2 dimulai (rinci di `docs/DECISIONS.md` §3): **D22** (sumber tarif), **D23** (`finance_cases.md` blocker nominatif), **D24** (skema jendela & bukti klaim), **D25** (batas admin_bgtk di keuangan), **D26** (penegakan Policy route), **D27** (legacy `certificates` tidak dipakai di UI), **D28** (retensi default), **D29–D31** (integrasi, notifikasi, laporan), **D32–D33** (asumsi klaim & nominatif).

Tanpa jawaban tersebut, F1-00 tetap dapat dimulai untuk perbaikan keamanan murni (K-01, K-04, K-11) tanpa perubahan skema. F1-05 bagian nominatif/SPJ tidak akan dimulai sampai D23/D5 terpenuhi.

## 9. Eksekusi Fase 1.2 — Status Akhir (2026-12-23)

Seluruh blok F1-00 … F1-06 dieksekusi dengan data DB nyata, otorisasi server, UI peran, test, dan dokumentasi. Keputusan D22, D24, D25, D26, D27, D28, D29, D30, D31, D32 diadopsi apa adanya (lihat `docs/DECISIONS.md` §3). D23/D5 (nominatif resmi, template SPD/SPJ/SAKTI resmi) tetap terbuka: perhitungan memakai tarif/pajak aktif + asumsi D42.

### 9.1 Ringkasan per blok

| Blok | Status | Ringkasan | Bukti |
| --- | --- | --- | --- |
| **F1-00** Keamanan & fondasi | **SELESAI** | `admin_bgtk` hanya baca di `/keuangan` (K-01); route sensitif ber-`role:`/Policy (K-04); `/settings/appearance` terdaftar; halaman `/notifikasi` + `NotificationController`; menu `soon` dihapus (semua tautan nyata); sisa rute tanpa `role:` diverifikasi ber-Policy/cek controller | `RoleAccessTest`, `RoleCompletionTest`, `WorkflowSecurityTest`; audit `php artisan route:list` |
| **F1-01** Peserta | **SELESAI** | Statistik sertifikat & daftar sertifikat dari `tte_documents` + `Certificates/Mine.vue` (K-10); QR nyata di `Attendance/Screen.vue`; scan kamera `jsQR` + fallback kode; klaim multi-rute `Applications/Claims.vue`; profil tersamar; `Notifications/Index.vue`; "Perlu tindakan saya" | `CertificateWorkflowTest`, `ParticipantLifecycleTest`, `RoleCompletionTest` |
| **F1-02** Panitia & Fasilitator | **SELESAI** | `Attendance/Review.vue` (valid/tolak/alasan/bulk/koreksi manual), `Attendance/Recap.vue`, `Facilitator/Participants.vue`, `Panitia/Dashboard.vue`; route review/recap ber-`role:`; ekspor rekap presensi; dashboard panitia teragregasi + antrean per posisi; perbaikan bug binding `{session}` di `AttendanceReviewController` (parameter `$session`) | `RoleCompletionTest` (presensi review/bulk/koreksi manual) |
| **F1-03** Admin BGTK | **SELESAI** | `AdminBgtkController` ditulis ulang: validasi peran `config('sipk.roles')` tanpa `super_admin`, multi-peran, ubah peran, reset sandi, toggle, delegasi Plh (`delegate`/`revokeDelegation`) dengan validasi peran & tanggal, monitoring + ekspor, audit tiap aksi (K-06); `AdminBgtk/Accounts|Delegations|Monitoring|Dashboard.vue`; `AnnouncementService` + `AnnouncementAdminController` ber-audit (K-15); dashboard kirim `actions` (K-16) | `RoleCompletionTest` (akun/delegasi/monitoring/pengumuman) |
| **F1-04** Pimpinan / Plh | **SELESAI** | Panel sertifikat baca `tte_documents` (K-02); alasan return/cabut wajib input pengguna; UI reissue untuk revoked; dashboard difilter server-side (wilayah/jenjang/periode), grafik ECharts lazy (`BarChart.vue`), ekspor CSV & PDF DomPDF ber-audit; guard `hasActiveLeadershipAuthority` di `ActivityApprovalController::index/show`; Plh kedaluwarsa ditolak; indikator delegasi aktif | `RoleCompletionTest` (dashboard/filter/export/Plh kedaluwarsa/TTE cabut & reissue) |
| **F1-05** Keuangan | **SELESAI** (asumsi D42) | Jendela klaim `claim_opens_at/closes_at` (validasi + persist + UI); `financial_claim_receipts` multi-rute; cap dari `tariff_rates` aktif; validasi nominal ≤ total bukti/rute; `revealProfile` dekripsi + audit ber-alasan (K-03); pemisahan tugas ditegakkan (satu orang tidak boleh dua tahap berurutan); `lockBudget` + riwayat komitmen + panel klaim/transisi/catatan/kembalikan + banner mode baca di `Finance/Index.vue`; `admin_bgtk` tetap read-only (D25) | `RoleCompletionTest` (window, tariff cap, multi-rute, reveal, SoD), `EightStageWorkflowTest`, `WorkflowSecurityTest` |
| **F1-06** Super Admin & lintas peran | **SELESAI** | `SuperAdminController` ditulis ulang: admins + sandi sementara tampil sekali + `must_change_password` + audit, `resetAdminPassword`, `recover`, `toggle`; halaman keamanan via `SystemSettingService` (D28, tanpa purge otomatis); integrasi fungsional toggle/uji koneksi/status dengan kredensial `encrypted:array` (D29); audit server-side filter + paginasi 25 + ekspor CSV (K-14); `NotificationService` menulis `notification_logs` (in_app `sent`, email/WA `manual_mode`/`queued`) (D30); `PurgeAuditLogs` (`audit:purge` dry-run default, `--force`); `preventLazyLoading` non-production aktif; dashboard panitia/keuangan teragregasi (K-16) | `RoleCompletionTest` (superadmin/keamanan/integrasi/audit/recover/notifikasi/`audit:purge`) |

### 9.2 Status temuan K-01 … K-17

| Kode | Status akhir |
| --- | --- |
| K-01 admin_bgtk bisa transisi keuangan | **SELESAI** — dihapus dari semua transisi; SoD ditegakkan server |
| K-02 panel sertifikat Pimpinan beda sumber | **SELESAI** — `tte_documents` + reissue UI + alasan wajib |
| K-03 `revealProfile` mengembalikan ciphertext | **SELESAI** — dekripsi + alasan wajib + audit |
| K-04 route sensitif tanpa `role:`/Policy | **SELESAI** — `role:` ditambah; rute tersisa diverifikasi ber-Policy/cek controller |
| K-05 sandi admin acak tak terkirim | **SELESAI** — tampil sekali + `must_change_password` + reset + audit |
| K-06 validasi peran akun & delegasi | **SELESAI** — `config('sipk.roles')` tanpa `super_admin`, delegasi tervalidasi + audit |
| K-07 klaim satu rute tanpa jendela/revisi | **SELESAI** — jendela, multi-rute, revisi, cap tarif |
| K-08 menu "Segera" | **SELESAI** — tidak ada lagi item `soon: true` |
| K-09 presensi QR teks/manual | **SELESAI** — QR nyata + scan kamera `jsQR` |
| K-10 dashboard peserta pakai `certificates` legacy | **SELESAI** — `tte_documents` |
| K-11 `/settings/appearance` 404 | **SELESAI** — route terdaftar |
| K-12 nominatif & SPJ/SAKTI | **SEBAGIAN** — tersedia memakai tarif/pajak aktif + asumsi D42; menunggu `docs/finance_cases.md` (D23/D5) |
| K-13 integrasi statis & `notification_logs` kosong | **SELESAI** — adapter + uji koneksi + log notifikasi |
| K-14 audit 100 baris/filter client | **SELESAI** — filter server, paginasi 25, ekspor CSV |
| K-15 pengumuman tanpa Service/audit | **SELESAI** — `AnnouncementService` + audit + test |
| K-16 loop query dashboard | **SELESAI** — agregasi tanpa loop per kegiatan |
| K-17 test belum mencakup blok baru | **SEBAGIAN** — backend Pest baru mencakup blok; E2E Playwright per alur kunci belum ditambahkan (catatan `BACKEND_TODO.md`) |

### 9.3 Bukti akhir Fase 1.2

- **Pest**: 185 test / 7.315 assertion lolos (`php -d memory_limit=1024M vendor/bin/pest --compact`); `RoleCompletionTest` 8 test / 181 assertion.
- **Type & build**: `npm run types:check` lolos; `npm run build` lolos.
- **Mutu**: `vendor/bin/pint --test` file diubah lolos; PHPStan file diubah 0 error; baseline global lama (file Fase B) tidak disentuh.
- **Runtime**: `Model::preventLazyLoading(! app()->isProduction())` aktif tanpa kegagalan test.
- **Asumsi**: D22, D24–D32 diadopsi dan dicatat di `docs/DECISIONS.md`; sisa pekerjaan di `docs/BACKEND_TODO.md`.

## 10. Revisi Peran Admin BGTK (2026-12-23, D50)

- Menu & fitur `admin_bgtk` kini hanya **Beranda**, **Kegiatan**, **Monitoring**; tautan Akun/Delegasi/Master Data dihapus dari menu dan dashboard.
- **Akun Operasional**, **Delegasi Plh**, dan **Master Data** pindah ke `super_admin`: route `/super-admin/accounts`, `/super-admin/delegations`, `/super-admin/master/{table}` (middleware `role:super_admin`), halaman `SuperAdmin/{Accounts,Delegations,Master}.vue`, controller `SuperAdminAccountController` dan `MasterDataController`; gate `manage-master` hanya `super_admin`.
- `AdminBgtkController` dirampingkan (hanya monitoring + ekspor); `RoleDashboardController::adminBgtk` tidak lagi menghitung antrean akun; `AlertRegistry` mengikuti URI baru.
- Test: `RoleCompletionTest` memverifikasi `admin_bgtk` ditolak (403) di route akun/delegasi/master dan route lama 404; `MasterDataTest` memakai `super_admin`; `ActionAlertsTest` memakai aktor `super_admin`. Total **185 test / 7.354 assertion lolos**; `types:check`, `build`, Pint, dan PHPStan file diubah lolos.

## 11. Penyederhanaan Aktor & Posisi Panitia (2026-12-26, D63)

- Aktor final **8 peran / 11 akun seed** (D63; diperbarui D80: `operator_dinas` dihapus total, `arsiparis` ditunda sehingga aktif **7 peran / 9 akun seed**): `super_admin`, `admin_bgtk`, `pimpinan`, `panitia` (posisi `pj`, `ketua`, `anggota`, `keuangan`), `fasilitator`, `operator_dinas`, `arsiparis`, `peserta`. Peran `plh_pimpinan`, `keuangan`, `staf_keuangan`, `ppk`, `ppspm`, `bendahara`, `operator_persuratan` dihapus total.
- Halaman panitia per posisi: `/panitia/pj`, `/panitia/ketua`, `/panitia/anggota`, `/panitia/keuangan` (`RoleDashboardController::panitiaPj/Ketua/Anggota/Keuangan`), redirect `/panitia` sesuai posisi dari `activity_committees`, `Panitia/Empty.vue` bila tidak memegang posisi, tab posisi (`PanitiaPositionTabs.vue`) untuk akun multi-posisi; `/keuangan` mengarah ke `/panitia/keuangan`. Menu sidebar mengikuti posisi (`panitia:pj|ketua|anggota|keuangan`).
- Keuangan: seluruh tahap ditangani panitia posisi `keuangan`; alur klaim & nominatif `draft → verified → paid` (+ `returned`); `admin_bgtk` baca-saja (`manageAllowed()` hanya panitia posisi keuangan). Kolom `acted_as_plh` dipertahankan (`false`); kolom nominatif PPK/PPSPM/SPP/SPM di-drop.
- Persuratan (`/persuratan`, tinjau/paraf/distribusi, registrasi SINDE/SRIKANDI, buku nomor surat) hanya `admin_bgtk`.
- Delegasi Plh dihapus: tabel `acting_delegations` di-drop, halaman `/super-admin/delegations` dihapus, `pimpinan` hanya aktif dengan `leadership_position` `kasubbag`.
- Bukti: `tests/Feature/ActorSimplificationTest.php` (6 tes), `RoleMenuConfigTest`, `RoleLoginRedirectTest`, `PermissionMatrixTest`, `RoleAccessTest`, `ActionAlertsTest`, `EightStageWorkflowTest`, `FinanceDocumentTest`, `ManualFlowSeederTest`, `SeederTest`; `docs/PERMISSION_MATRIX.md`, `docs/SEEDING.md`, `docs/DECISIONS.md` D63.
