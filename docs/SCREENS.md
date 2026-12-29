# Daftar Layar (SCREENS)

Tanggal: 2026-12-23
Fase: 1.1 — inventarisasi layar aktual. Tidak ada perubahan pada daftar ini selain penambahan setelah blok Fase 1.2 selesai.
Acuan: `docs/PRD.md`, `docs/DESIGN.md`, `routes/web.php`, `routes/settings.php`, `resources/js/pages/**`, `docs/DECISIONS.md`, `docs/ROLE_COMPLETION.md`.

## 0. Cara membaca

- **Route** ditulis tanpa domain; prefix middleware global `web`.
- **Akses** = middleware/gate aktual saat ini, bukan yang seharusnya (celah dicatat di `docs/ROLE_COMPLETION.md` §5).
- **Status**: `OK` = halaman fungsional dengan data DB; `RINGKAS` = berfungsi tetapi UI/aksi belum lengkap; `KERANGKA` = tampilan kosong/placeholder; `TIRUAN` = data statis; `BELUM ADA` = layar belum dibuat.
- Semua halaman dirender Inertia (`resources/js/app.ts`), layout default `AppLayout` + `useRoleNav`/`role-menu.ts`, tema terang/gelap mengikuti `DESIGN.md`.
- Halaman galat: `resources/js/pages/Error.vue` (dipakai `resources/js/app.ts` untuk 403/404/500/503).

## 1. Publik & Autentikasi

| Layar (file) | Route | Akses | Controller / sumber | Status |
| --- | --- | --- | --- | --- |
| `Welcome.vue` | `GET /` | Publik | `PublicHomeController` → `PublicHomeService` (DB) | OK |
| `Programs/Index.vue` | `GET /program` | Publik | `ProgramsController` → `PublicProgramService` | OK |
| `Programs/Show.vue` | `GET /program/{program}` | Publik | `ProgramsController` → `PublicProgramService` | OK |
| `Announcements/Index.vue`, `Show.vue` | `GET /pengumuman`, `/pengumuman/{announcement}` | Publik | `AnnouncementsController` → `PublicAnnouncementService` | OK |
| `Certificates/Index.vue` | `GET|POST /cek-sertifikat`, `GET /sertifikat/verifikasi/{token}` | Publik + throttle 30/menit | `CertificateController` (`tte_documents`) | OK |
| `auth/Register.vue` | `GET/POST /register` | Publik | Fortify `CreateNewUser` → redirect `/verifikasi-otp` | OK |
| `auth/Otp.vue` | `GET/POST /verifikasi-otp`, `POST /verifikasi-otp/kirim-ulang` | `auth` | `OtpVerificationController` → `OtpService` | OK |
| `auth/Login.vue` | `GET/POST /login` | Publik | Fortify, redirect `RoleHome` | OK (email saja; username belum) |
| `auth/TwoFactorChallenge.vue` | `/two-factor-challenge` | Publik (sesi password) | Fortify | OK |
| `auth/ForgotPassword.vue`, `ResetPassword.vue` | `/forgot-password`, `/reset-password/{token}` | Publik | Fortify | OK |
| `auth/VerifyEmail.vue`, `ConfirmPassword.vue` | bawaan Fortify | `auth` | Fortify | OK |
| `CekGtk.vue` | `GET/POST /cek-gtk` | `auth, otp.verified` | `CekGtkController` → `GtkCheckService` (rate limit 5/jam) | OK |
| `settings/ChangePassword.vue` | `GET /ganti-kata-sandi`, `PUT /ganti-kata-sandi` | `auth` | `PasswordChangeController` | OK |
| `settings/Profile.vue` | `GET/PATCH /settings/profile`, `DELETE /settings/profile` | `auth` (+`verified` untuk hapus) | `Settings/ProfileController` | OK |
| `settings/Security.vue` | `GET /settings/security`, `PUT /settings/password` | `auth, verified` (+`RequirePassword` untuk GET) | `Settings/SecurityController`, Fortify 2FA/passkey | RINGKAS (tinjau UX `RequirePassword`) |
| `settings/Appearance.vue` | **tidak ada route** | — | — | BELUM ADA (route `/settings/appearance` 404, K-11) |
| `Styleguide.vue` | `GET /styleguide` | Publik | `Route::inertia` | OK (dev) |
| `Error.vue` | — | — | `app.ts` | OK |

## 2. Peserta (GTK)

Middleware grup: `auth, active, role:peserta`. Dashboard: `auth, verified` → `RoleDashboardController::participant`.

| Layar (file) | Route | Akses | Controller / sumber | Status |
| --- | --- | --- | --- | --- |
| `Dashboard.vue` | `GET /dashboard` | `auth, verified` | `RoleDashboardController::participant` | RINGKAS (statistik sertifikat masih tabel legacy `certificates`, K-10; "perlu tindakan" belum konkret) |
| `Applications/Mine.vue` | `GET /kegiatan-saya` | `role:peserta` | `ApplicationController::mine` | RINGKAS (menu Sertifikat mengarah ke verifikasi publik) |
| `Applications/Wizard.vue` | `GET /kegiatan/{activity}/daftar` + `POST /pendaftaran/{application}/simpan|ktp|ajukan|dokumen`, `DELETE .../dokumen/{document}` | `role:peserta`; aksi ber-Policy | `ApplicationController`, `ApplicationProfileService`, `KtpOcrService`, `ApplicationReviewService` | OK |
| `Applications/Claims.vue` | `GET /kegiatan/{activity}/klaim`; `POST /kegiatan/{activity}/keuangan/klaim` (form di `Finance/Index`) | `role:peserta` (GET tidak memeriksa pendaftaran — K-04) | `FinanceController::claim` | KERANGKA (satu rute, tanpa jendela/multi-bukti/status; lihat F1-05) |
| `Applications/Tasks.vue`, `TaskDetail.vue` | `GET /sesi/{session}/tugas`, `GET/POST /tugas/{task}`, `GET /tugas/{task}/unduh/{evaluation?}` | `role:peserta` + Policy | `TaskSubmissionController` → `TaskService` | OK |
| `Assessments/Instructions.vue`, `Take.vue` | `GET /tes/{assessment}`, `POST /tes/{assessment}/mulai`, `GET /tes/{assessment}/kerjakan`, `GET /tes/percobaan/{attempt}`, `POST /tes/{attempt}/jawaban`, `POST /tes/{attempt}/kumpulkan` | `role:peserta` + Policy | `AssessmentController` → `AssessmentService` | OK |
| `Assessments/Survey.vue` | `GET/POST /survei/{assessment}` | `role:peserta` (route di grup peserta), Policy | `SurveyController` → `SurveyService` | OK |
| `Applications/MyScores.vue` | `GET /kegiatan/{activity}/nilai` | `role:peserta` + Policy | `AssessmentGradingController::myScores` | OK |
| `Rtl/Index.vue`, `Rtl/Show.vue` | `GET /rtl`, `GET /rtl/{report}`, `POST /rtl/{report}/draf|ajukan|bukti`, `DELETE /rtl/{report}/bukti/{attachment}`, `GET /rtl/bukti/{attachment}/unduh` | `role:peserta` + Policy | `RtlController` → `RtlService`, `RtlComplianceService` | OK |
| `Graduation/Result.vue` | `GET /pendaftaran/{application}/hasil-kelulusan` | `auth, active` + Policy | `GraduationController::showResult` | OK |
| `Attendance/Scan.vue` | `GET /presensi/scan`, `POST /sesi/{session}/presensi` | `auth, active` (route scan berada di grup `auth, active` tanpa `role` — K-04) | `AttendanceController::scanPage/scan` | RINGKAS (input ID sesi + token manual, belum kamera QR) |
| `Attendance/History.vue` | `GET /presensi/riwayat` | `auth, active` | `AttendanceController::history` | OK |
| _Belum ada_ | daftar sertifikat milik peserta, halaman notifikasi, halaman klaim penuh | — | — | BELUM ADA |

## 3. Panitia Kegiatan

Middleware: `auth, active, role:panitia` untuk aksi; banyak halaman bersama memakai `auth, active` + Policy di controller.

| Layar (file) | Route | Akses | Controller / sumber | Status |
| --- | --- | --- | --- | --- |
| `Panitia/Dashboard.vue` | `GET /panitia` | `role:panitia` | `RoleDashboardController::panitia` | RINGKAS (menu utama masih `soon`) |
| `Participants/Index.vue` | `GET /panitia/kegiatan/{activity}/pendaftar`; aksi `POST /panitia/pendaftaran/{application}/review|seleksi|mundur`, `POST /panitia/kegiatan/{activity}/usulan-seleksi|ganti-peserta|sesi|fasilitator`, `POST /panitia/sesi/{session}/peserta` | `role:panitia` + `ApplicationPolicy` | `ParticipantController` → `ApplicationReviewService`, `ParticipantStatusService`, `AttendanceConfirmationService`, `QuotaService` | OK (pembedaan wewenang posisi belum tegas) |
| `Panitia/Learning.vue` | `GET /panitia/kegiatan/{activity}/pembelajaran`; `POST/PATCH/DELETE` kelas & jadwal sesi, assign/remove peserta kelas | `role:panitia` | `LearningScheduleController` | RINGKAS (UI/aksi kelas-sesi ringkas) |
| `Panitia/BankSoal.vue` | `GET/POST /panitia/kegiatan/{activity}/bank-soal`, `POST /panitia/kegiatan/{activity}/bobot-nilai`, `POST/PATCH/DELETE /panitia/assessment|soal/...`, duplikat | `role:panitia` + Policy | `AssessmentManagementController` → `AssessmentService` | OK |
| `Assessments/Preview.vue` | `GET /panitia/assessment/{assessment}/preview` | `role:panitia` + Policy | `AssessmentManagementController::preview` | OK |
| `Panitia/Tasks.vue` | `GET/POST /panitia/kegiatan/{activity}/tugas`, `DELETE /panitia/tugas-definisi/{task}` | `role:panitia` + Policy | `TaskDefinitionController` → `TaskService` | OK |
| `Panitia/SurveyResults.vue` | `GET /panitia/survei/{assessment}/hasil` | `role:panitia` + Policy | `SurveyController::results` | OK |
| `Facilitator/GradingQueue.vue` (dipakai Panitia) | `GET /panitia/kegiatan/{activity}/penilaian`; `POST /panitia/penilaian/{evaluation}`, `/penilaian/{evaluation}/jawaban/{answer}` | `role:panitia` + Policy | `AssessmentGradingController` → `AssessmentGradingService` | OK |
| `Panitia/ScoreRecap.vue` | `GET /panitia/kegiatan/{activity}/rekap-nilai` | `role:panitia` + Policy | `AssessmentGradingController::recap` | OK |
| `Graduation/Index.vue` | `GET /kegiatan/{activity}/kelulusan`, `GET .../export`; `POST .../kelulusan/{application}`, `.../massal`, `.../finalisasi`, `.../buka-kembali`, `.../teruskan-keuangan`, `.../sertifikat/ajukan`, `PATCH /kegiatan/{activity}/status` | `auth, active` + Policy (perlu role/Policy audit — K-04) | `GraduationController` → `GraduationService` | OK |
| `OfficialDocuments/Index.vue` | `GET/POST /kegiatan/{activity}/surat`, `POST /surat/{document}/ajukan-tte`, `GET /surat/{document}/preview|unduh` | `auth, active, 2fa.required` + Policy | `OfficialDocumentController` | RINGKAS |
| `Attendance/Screen.vue` | `GET /sesi/{session}/qr`, `GET /sesi/{session}/qr/token` | `auth, active` + Policy | `AttendanceController::screen/refreshToken` | RINGKAS (token teks, belum QR image) |
| `Attendance/Review.vue` | `GET /sesi/{session}/presensi/review`, `PATCH /sesi/{session}/presensi/{record}`, `PATCH .../bulk`, `POST .../manual` | `auth, active` + Policy (alasan tetap, koreksi manual belum di UI — K-08) | `AttendanceReviewController` | RINGKAS |
| `Attendance/Summary.vue` | `GET /sesi/{session}/presensi/rekap` | `auth, active` + Policy | `AttendanceReviewController::summary` | RINGKAS |
| `Attendance/Recap.vue` | `GET /kegiatan/{activity}/presensi/rekap` | `auth, active` + Policy | `AttendanceReviewController::activityRecap` | RINGKAS |
| `Panitia/RtlCompliance.vue` | `GET /panitia/kegiatan/{activity}/rtl`, `PATCH .../rtl/tenggat`, `GET .../rtl/export` | `role:panitia` | `RtlMonitoringController` | OK |

## 4. Fasilitator

Middleware: `auth, active, role:fasilitator` (+ Policy di controller).

| Layar (file) | Route | Akses | Controller / sumber | Status |
| --- | --- | --- | --- | --- |
| `Facilitator/Index.vue` | `GET /fasilitator/sesi` | `role:fasilitator` | `FacilitatorController::index` | RINGKAS |
| `Facilitator/Participants.vue` | `GET /fasilitator/sesi/{session}/peserta`, `PATCH /fasilitator/sesi/{session}/presensi` | `role:fasilitator` + Policy | `FacilitatorController::participants/validateAttendance` | RINGKAS (hanya "Validasi Hadir", alasan tetap) |
| `Facilitator/Materials.vue` | `GET/POST /fasilitator/sesi/{session}/materi`, `PATCH/DELETE .../materi/{material}`, `GET .../materi/{material}` | `role:fasilitator` + Policy | `FacilitatorController` | OK |
| `Facilitator/GradingQueue.vue` | `GET /fasilitator/kegiatan/{activity}/penilaian`, `POST ...`, `PATCH /fasilitator/sesi/{session}/evaluasi/{evaluation}`, `.../jawaban/{answer}` | `role:fasilitator` + Policy | `AssessmentGradingController`, `FacilitatorController::essay` | OK |
| `Facilitator/Summary.vue` | `GET /fasilitator/sesi/{session}/rekap` | `role:fasilitator` + Policy | `FacilitatorController::summary` | RINGKAS |
| `Facilitator/Rtl.vue` | `GET /fasilitator/rtl`, `POST /fasilitator/rtl/{report}/nilai|minta-revisi` | `role:fasilitator` + Policy | `RtlController::facilitator*` | OK |
| `OfficialDocuments/Signer.vue` | `GET /tte/antrean`, `POST /tte/{document}/tandatangani`, `POST /tte/batch`, `POST /tte/manual-zip` | `auth, active, 2fa.required`; halaman dirender untuk semua yang login, aksi dibatasi `ActivityPolicy::hasActiveLeadershipAuthority` | `OfficialDocumentController` | RINGKAS (UI perlu dirapikan; passphrase wajib input) |

## 5. Admin BGTK

Middleware: `auth, active, 2fa.required, role:admin_bgtk`, prefix `/admin-bgtk`.

| Layar (file) | Route | Akses | Controller / sumber | Status |
| --- | --- | --- | --- | --- |
| `AdminBgtk/Dashboard.vue` | `GET /admin-bgtk` | `role:admin_bgtk` | `RoleDashboardController::adminBgtk` | RINGKAS |
| `AdminBgtk/Activities.vue` | `GET /admin-bgtk/activities` | `role:admin_bgtk` | `ActivityController::index` → `ActivityService` | OK |
| `AdminBgtk/ActivityForm.vue` | `GET /admin-bgtk/activities/create`, `GET .../{activity}/edit`; `POST/PATCH/DELETE /admin-bgtk/activities` + `POST .../submit|facilitators` | `role:admin_bgtk` + Policy | `ActivityController` → `ActivityService` | OK |
| `AdminBgtk/ActivityApproval.vue`, `ActivityReview.vue` | `GET /approval/activities`, `GET /approval/activities/{activity}`, `POST .../approve|return`, `POST /approval/seleksi/{proposal}/approve|return` | `role:pimpinan,plh_pimpinan` | `ActivityApprovalController` → `ActivityApprovalService` | OK (catatan return di-hardcode di UI) |
| `AdminBgtk/Accounts.vue` | `GET/POST /admin-bgtk/accounts`, `PATCH /admin-bgtk/accounts/{user}/toggle` | `role:admin_bgtk` | `AdminBgtkController` | RINGKAS (peran belum divalidasi, tanpa audit — K-06) |
| `AdminBgtk/Delegations.vue` | `GET/POST /admin-bgtk/delegations` | `role:admin_bgtk` | `AdminBgtkController::delegations/delegate` | KERANGKA (hanya EmptyState; daftar delegasi belum tampil) |
| `AdminBgtk/Master.vue` | `GET/POST/PATCH /admin-bgtk/master/{table}`, `PATCH .../{id}/disable` | `role:admin_bgtk` + gate `manage-master` | `AdminBgtkController` → `MasterDataService`/`DocumentTemplateService` | OK (tarif ganda D22) |
| `AdminBgtk/Announcements.vue` | `GET/POST /admin-bgtk/announcements`, `PATCH /admin-bgtk/announcements/{announcement}` | `role:admin_bgtk` | `AnnouncementAdminController` (langsung DB, tanpa audit — K-15) | RINGKAS |
| `Attendance/Recap.vue` (reuse) | `GET /kegiatan/{activity}/presensi/rekap` | `auth, active` | `AttendanceReviewController::activityRecap` | RINGKAS |
| _Belum ada_ | Monitoring lintas kegiatan (presensi/kelengkapan/nilai) | — | — | BELUM ADA (F-03B) |

## 6. Pimpinan & Plh

Middleware: `auth, active, 2fa.required, role:pimpinan,plh_pimpinan`.

| Layar (file) | Route | Akses | Controller / sumber | Status |
| --- | --- | --- | --- | --- |
| `Pimpinan/Dashboard.vue` | `GET /pimpinan` | `role:pimpinan,plh_pimpinan` | `RoleDashboardController::pimpinan` | RINGKAS (tanpa filter/ekspor/grafik; panel sertifikat memakai `certificates` legacy — K-02) |
| `AdminBgtk/ActivityApproval.vue`, `ActivityReview.vue` | `/approval/activities*` | `role:pimpinan,plh_pimpinan` | `ActivityApprovalController` | OK |
| `OfficialDocuments/Signer.vue` | `/tte/antrean`, `/tte/{document}/tandatangani`, `/tte/batch`, `/tte/manual-zip` | `auth, active, 2fa.required` + `hasActiveLeadershipAuthority` | `OfficialDocumentController` → `TteSigningService` | RINGKAS |
| _Aksi sertifikat_ | `PATCH /sertifikat/{document}/tandatangani|cabut`, `POST /kegiatan/{activity}/sertifikat/{document}/terbitkan-ulang` | `role:pimpinan,plh_pimpinan` (reissue hanya `auth, active, 2fa.required` — K-04) | `CertificateController` → `TteSigningService`, `RenderDocumentPdf` | SEBAGIAN (reissue belum ada UI) |
| _Belum ada_ | Laporan per periode + ekspor Excel/PDF | — | — | BELUM ADA (F-13) |

## 7. Keuangan (PPK, PPSPM, Bendahara, Staf/Keuangan)

Middleware dashboard: `auth, active, 2fa.required, role:keuangan,staf_keuangan,ppk,ppspm,bendahara,admin_bgtk`. Aksi `/kegiatan/{activity}/keuangan/*` berada di grup `auth, active` dengan pengecekan ad-hoc di `FinanceController::allowed` (K-01, K-04).

| Layar (file) | Route | Akses | Controller / sumber | Status |
| --- | --- | --- | --- | --- |
| `Keuangan/Dashboard.vue` | `GET /keuangan` | role keuangan (termasuk `admin_bgtk` — D25) | `RoleDashboardController::keuangan` | RINGKAS (query loop per kegiatan K-16) |
| `Finance/Index.vue` | `GET /kegiatan/{activity}/keuangan`; `POST .../pagu`, `.../usulan/{proposal}/cek-komitmen`, `.../penerima/{user}`, `PATCH .../penerima/{profile}/verifikasi`, `GET .../penerima/{profile}/buka`, `PATCH .../klaim/{claim}`, `POST .../pagu/{budget}/kunci`, `GET .../export`; bukti `GET .../klaim/{claim}/bukti/{index}` | `auth, active` + `FinanceController::allowed` (ad-hoc) | `FinanceController` → `FinanceFoundationService`, `NotificationDispatchService` | RINGKAS (klaim/transisi/reveal belum benar — K-01/K-03/K-09) |
| _Belum ada_ | Halaman khusus klaim, nominatif, SPJ/SAKTI | — | — | BELUM ADA (F-16/F-17; nominatif diblokir D23) |

## 8. Super Admin

Middleware: `auth, active, 2fa.required, role:super_admin`, prefix `/super-admin`.

| Layar (file) | Route | Akses | Controller / sumber | Status |
| --- | --- | --- | --- | --- |
| `SuperAdmin/Dashboard.vue` | `GET /super-admin` | `role:super_admin` | `SuperAdminController::dashboard` | RINGKAS |
| `SuperAdmin/Admins.vue` | `GET/POST /super-admin/admins`, `PATCH /super-admin/admins/{user}/toggle` | `role:super_admin` | `SuperAdminController` | RINGKAS (sandi acak tak terkirim, tanpa audit — K-05) |
| `SuperAdmin/Integrations.vue` | `GET /super-admin/integrations` | `role:super_admin` | `SuperAdminController` | TIRUAN (daftar statis) |
| `SuperAdmin/Audit.vue` | `GET /super-admin/audit` | `role:super_admin` | `SuperAdminController::audit` | RINGKAS (100 baris, filter client-side — K-14) |
| _Belum ada_ | Konfigurasi keamanan, retensi, pemulihan akses | — | — | BELUM ADA (F-01B) |

## 9. Lintas peran

| Komponen / halaman | Fungsi | Status |
| --- | --- | --- |
| `AppSidebar.vue`, `AppSidebarHeader.vue` | Navigasi per peran dari `config/role-menu.ts`; bell notifikasi in-app (tandai semua dibaca → `POST /notifikasi/baca-semua`) | RINGKAS (banyak item `soon: true`; belum ada halaman daftar notifikasi) |
| `useRoleNav` / role switcher | `POST /pilih-peran` untuk akun multi-peran | OK |
| `Settings/*` | Profil, sandi, keamanan | RINGKAS (appearance 404) |
| `components/DataTable.vue`, `FilterPanel.vue`, `PageHeader.vue`, `StatCard.vue`, `StatusPill.vue`, `Panel.vue`, `EmptyState.vue` | Kit UI bersama mengikuti `DESIGN.md` | OK |
| `Monitor/…` (ECharts) | Belum dipakai di dashboard meski paket `echarts` terpasang | BELUM ADA |

## 10. Matriks route sensitif yang belum ber-middleware peran (K-04)

| Grup route | Middleware aktual | Seharusnya | Target |
| --- | --- | --- | --- |
| `/kegiatan/{activity}/keuangan/*` | `auth, active` + cek controller | role keuangan/pimpinan sesuai tahap + Policy (D25/D26) | F1-00/F1-05 |
| `/kegiatan/{activity}/kelulusan*`, `/kegiatan/{activity}/sertifikat/ajukan`, `/kegiatan/{activity}/status` | `auth, active` + Policy | `role:panitia,admin_bgtk` + Policy | F1-00/F1-02 |
| `/sesi/{session}/qr*`, `/sesi/{session}/presensi/review|bulk|manual`, `/kegiatan/{activity}/presensi/rekap`, `/presensi/scan|riwayat` | `auth, active` + Policy | `role:panitia,fasilitator,peserta` sesuai hak + Policy | F1-00/F1-02 |
| `/surat/*`, `/tte/antrean`, `/tte/*` | `auth, active, 2fa.required` | `role:panitia,pimpinan,plh_pimpinan` + Policy | F1-00/F1-02/F1-04 |
| `POST /kegiatan/{activity}/sertifikat/{document}/buat-ulang|terbitkan-ulang` | `auth, active, 2fa.required` | `role:panitia,admin_bgtk,pimpinan` + Policy | F1-00/F1-04 |
| `GET /kegiatan/{activity}/klaim` | `role:peserta` tanpa cek pendaftaran | Policy `view` application milik sendiri | F1-00/F1-01 |
| `GET /pendaftaran/{application}/hasil-kelulusan`, `GET /sertifikat/{document}/unduh|pratinjau`, `GET /pendaftaran/{application}/ktp`, `GET /tugas/{task}/unduh`, `GET /rtl/bukti/...` | `auth, active` + Policy | Pertahankan + test akses ditolak | F1-00 |

## 11. Layar yang direncanakan (Fase 1.2)

| Blok | Layar baru / perubahan besar |
| --- | --- |
| F1-00 | `Notifications/Index.vue` (daftar notifikasi), route appearance atau penghapusan halaman |
| F1-01 | Daftar sertifikat peserta, klaim penuh (multi-bukti, jendela, status), scan kamera QR, "perlu tindakan saya", pengaturan profil (NIK/rekening tersamar) |
| F1-02 | QR image di `Attendance/Screen.vue`, review/koreksi manual di `Attendance/Review.vue`, recap filter/ekspor; penyelesaian UI Panitia/Fasilitator; surat per kegiatan |
| F1-03 | Monitoring Admin BGTK (presensi/kelengkapan/nilai) + ekspor; Delegations penuh; Accounts multi-peran + audit; pengumuman via Service |
| F1-04 | Dashboard Pimpinan dengan filter/grafik/ekspor; panel sertifikat dari `tte_documents`; reissue UI; indikator Plh |
| F1-05 | Klaim multi-rute + jendela; penerima (bukti terdekripsi ber-audit); nominatif; SPD/kuitansi/daftar hadir; SPJ & SAKTI (setelah D5/D23) |
| F1-06 | Keamanan/retensi/recovery Super Admin; integrasi fungsional; audit server-side filter/ekspor; notifikasi lengkap; laporan performa |
