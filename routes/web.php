<?php

use App\Http\Controllers\ActiveRoleController;
use App\Http\Controllers\ActivityApprovalController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ActivitySupportController;
use App\Http\Controllers\AdminBgtkController;
use App\Http\Controllers\AnnouncementAdminController;
use App\Http\Controllers\AnnouncementsController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\AssessmentGradingController;
use App\Http\Controllers\AssessmentManagementController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceReviewController;
use App\Http\Controllers\CekGtkController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\DummyDataController;
use App\Http\Controllers\FacilitatorController;
use App\Http\Controllers\FacilitatorDashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GraduationController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LearningScheduleController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfficialDocumentController;
use App\Http\Controllers\OtpVerificationController;
use App\Http\Controllers\OutgoingMailController;
use App\Http\Controllers\PanitiaActivityController;
use App\Http\Controllers\ParticipantController;
use App\Http\Controllers\PasswordChangeController;
use App\Http\Controllers\ProgramsController;
use App\Http\Controllers\PublicHomeController;
use App\Http\Controllers\RoleDashboardController;
use App\Http\Controllers\RtlController;
use App\Http\Controllers\RtlMonitoringController;
use App\Http\Controllers\SuperAdminAccountController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\SurveyController;
use App\Http\Controllers\TaskDefinitionController;
use App\Http\Controllers\TaskSubmissionController;
use Illuminate\Support\Facades\Route;

Route::get('/api/health', HealthController::class)->name('health');

Route::get('/', PublicHomeController::class)->name('home');
Route::get('/program', [ProgramsController::class, 'index'])->name('programs.index');
Route::get('/program/{program}', [ProgramsController::class, 'show'])->name('programs.show');
Route::get('/pengumuman', [AnnouncementsController::class, 'index'])->name('announcements.index');
Route::get('/pengumuman/{announcement}', [AnnouncementsController::class, 'show'])->name('announcements.show');
Route::get('/cek-sertifikat', [CertificateController::class, 'index'])->name('certificates.index');
Route::post('/cek-sertifikat', [CertificateController::class, 'verify'])->middleware('throttle:30,1')->name('certificates.verify');
Route::get('/sertifikat/verifikasi/{token}', [CertificateController::class, 'verifyToken'])->middleware('throttle:30,1')->name('certificates.verify.token');
Route::get('/kartu-verifikasi/{code}', [ApplicationController::class, 'verifyCard'])->middleware('throttle:60,1')->name('cards.verify');

Route::middleware('auth')->group(function () {
    Route::get('/ganti-kata-sandi', [PasswordChangeController::class, 'edit'])->name('password.change');
    Route::put('/ganti-kata-sandi', [PasswordChangeController::class, 'update'])->name('password.change.update');
    Route::post('/pilih-peran', [ActiveRoleController::class, 'store'])->middleware('active')->name('role.switch');
    Route::get('/verifikasi-otp', [OtpVerificationController::class, 'show'])->name('verification.otp');
    Route::post('/verifikasi-otp', [OtpVerificationController::class, 'verify'])->name('verification.otp.verify');
    Route::post('/verifikasi-otp/kirim-ulang', [OtpVerificationController::class, 'resend'])->name('verification.otp.resend');
});

Route::middleware(['auth', 'otp.verified'])->group(function () {
    Route::get('/cek-gtk', [CekGtkController::class, 'show'])->name('cek-gtk');
    Route::post('/cek-gtk', [CekGtkController::class, 'check'])->name('cek-gtk.check');
});

Route::post('/sertifikat/{application}/terbitkan', [CertificateController::class, 'issue'])->middleware(['auth', 'active', '2fa.required', 'role:admin_bgtk,panitia']);
Route::patch('/sertifikat/{document}/tandatangani', [CertificateController::class, 'sign'])->middleware(['auth', 'active', '2fa.required', 'role:pimpinan']);
Route::patch('/sertifikat/{document}/cabut', [CertificateController::class, 'revoke'])->middleware(['auth', 'active', '2fa.required', 'role:pimpinan']);
Route::get('/pendaftaran/{application}/ktp', [ApplicationController::class, 'downloadKtp'])->middleware(['auth', 'active']);
Route::get('/sertifikat/{document}/unduh', [CertificateController::class, 'download'])->middleware(['auth', 'active']);
Route::get('/sertifikat/{document}/pratinjau', [CertificateController::class, 'preview'])->middleware(['auth', 'active']);
Route::post('/kegiatan/{activity}/sertifikat/{document}/buat-ulang', [CertificateController::class, 'regenerate'])->middleware(['auth', 'active', '2fa.required', 'role:panitia,admin_bgtk,pimpinan']);
Route::post('/kegiatan/{activity}/sertifikat/{document}/terbitkan-ulang', [CertificateController::class, 'reissue'])->middleware(['auth', 'active', '2fa.required', 'role:panitia,admin_bgtk,pimpinan']);
Route::middleware(['auth', 'active', '2fa.required'])->group(function () {
    Route::get('/kegiatan/{activity}/surat', [OfficialDocumentController::class, 'index'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/surat', [OfficialDocumentController::class, 'create'])->middleware('role:panitia,admin_bgtk');
    Route::post('/surat/{document}/ajukan-tte', [OfficialDocumentController::class, 'submit'])->middleware('role:panitia,admin_bgtk');
    Route::post('/surat/{document}/tinjauan', [OfficialDocumentController::class, 'review'])->middleware('role:admin_bgtk');
    Route::post('/surat/{document}/paraf', [OfficialDocumentController::class, 'paraf'])->middleware('role:admin_bgtk');
    Route::post('/surat/{document}/distribusi', [OfficialDocumentController::class, 'distribute'])->middleware('role:admin_bgtk');
    Route::get('/surat/{document}/preview', [OfficialDocumentController::class, 'preview'])->middleware('role:panitia,admin_bgtk,pimpinan,peserta,fasilitator');
    Route::get('/surat-saya', [OfficialDocumentController::class, 'mine'])->middleware('role:peserta,fasilitator,panitia,pimpinan,arsiparis');
    Route::post('/surat/{document}/registrasi-sinde', [OfficialDocumentController::class, 'registerSinde'])->middleware('role:admin_bgtk');
    Route::get('/tte/antrean', [OfficialDocumentController::class, 'queue'])->middleware('role:panitia,admin_bgtk,pimpinan');
    Route::post('/tte/{document}/tandatangani', [OfficialDocumentController::class, 'sign'])->middleware('role:pimpinan');
    Route::post('/tte/batch', [OfficialDocumentController::class, 'batch'])->middleware('role:pimpinan');
    Route::post('/tte/manual-zip', [OfficialDocumentController::class, 'manualZip'])->middleware('role:pimpinan');
    Route::get('/surat/{document}/unduh', [OfficialDocumentController::class, 'download'])->middleware('role:panitia,admin_bgtk,pimpinan,peserta,fasilitator');
    Route::get('/kegiatan/{activity}/format/{type}', [OfficialDocumentController::class, 'format'])->middleware('role:panitia,admin_bgtk');
    Route::get('/persuratan', [OutgoingMailController::class, 'index'])->middleware('role:admin_bgtk');
    Route::get('/arsip', [ArchiveController::class, 'index'])->middleware('role:arsiparis,admin_bgtk,pimpinan');
    Route::post('/arsip/{bundle}/verifikasi', [ArchiveController::class, 'verify'])->middleware('role:arsiparis');
});

Route::middleware(['auth', 'active', '2fa.required'])->group(function () {
    Route::get('/kegiatan/{activity}/operasional', [ActivitySupportController::class, 'index'])->middleware('role:panitia,admin_bgtk,pimpinan,fasilitator');
    Route::post('/kegiatan/{activity}/dokumen', [ActivitySupportController::class, 'uploadDocument'])->middleware('role:panitia,admin_bgtk');
    Route::delete('/kegiatan/{activity}/dokumen/{document}', [ActivitySupportController::class, 'destroyDocument'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/dokumen/{document}/tinjauan', [ActivitySupportController::class, 'reviewDocument'])->middleware('role:panitia,admin_bgtk,pimpinan');
    Route::get('/kegiatan/{activity}/dokumen/{document}/unduh', [ActivitySupportController::class, 'downloadDocument'])->middleware('role:panitia,admin_bgtk,pimpinan,fasilitator');
    Route::post('/kegiatan/{activity}/rab', [ActivitySupportController::class, 'storeRab'])->middleware('role:panitia,admin_bgtk');
    Route::delete('/kegiatan/{activity}/rab/{item}', [ActivitySupportController::class, 'destroyRab'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/logistik', [ActivitySupportController::class, 'storeLogistic'])->middleware('role:panitia,admin_bgtk');
    Route::delete('/kegiatan/{activity}/logistik/{item}', [ActivitySupportController::class, 'destroyLogistic'])->middleware('role:panitia,admin_bgtk');
    Route::patch('/kegiatan/{activity}/logistik/{item}/siap', [ActivitySupportController::class, 'toggleLogisticReady'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/notula', [ActivitySupportController::class, 'storeMinute'])->middleware('role:panitia,admin_bgtk');
    Route::delete('/kegiatan/{activity}/notula/{minute}', [ActivitySupportController::class, 'destroyMinute'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/notula/{minute}/sahkan', [ActivitySupportController::class, 'signMinute'])->middleware('role:panitia,admin_bgtk,pimpinan');
    Route::post('/kegiatan/{activity}/sesi/{session}/hadir', [ActivitySupportController::class, 'storeAttendee'])->middleware('role:panitia,admin_bgtk');
    Route::delete('/kegiatan/{activity}/hadir/{attendee}', [ActivitySupportController::class, 'destroyAttendee'])->middleware('role:panitia,admin_bgtk');
});

Route::match(['get', 'post'], '/cek-nuptk-nik', fn () => redirect()->route('cek-gtk'));
Route::inertia('/styleguide', 'Styleguide')->name('styleguide');

Route::middleware(['auth', 'active', '2fa.required', 'role:super_admin'])->prefix('super-admin')->name('super-admin.')->group(function () {
    Route::get('/', [SuperAdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/admins', fn () => redirect()->route('super-admin.accounts', ['role' => 'admin_bgtk']))->name('admins');
    Route::get('/accounts', [SuperAdminAccountController::class, 'accounts'])->name('accounts');
    Route::post('/accounts', [SuperAdminAccountController::class, 'storeAccount'])->name('accounts.store');
    Route::patch('/accounts/{user}/roles', [SuperAdminAccountController::class, 'updateRoles'])->name('accounts.roles');
    Route::post('/accounts/{user}/reset-password', [SuperAdminAccountController::class, 'resetPassword'])->name('accounts.reset-password');
    Route::patch('/accounts/{user}/toggle', [SuperAdminAccountController::class, 'toggle'])->name('accounts.toggle');
    Route::delete('/accounts/{user}', [SuperAdminAccountController::class, 'destroyAccount'])->name('accounts.destroy');
    Route::get('/master/{table}', [MasterDataController::class, 'master'])->name('master');
    Route::post('/master/{table}', [MasterDataController::class, 'save'])->name('master.store');
    Route::patch('/master/{table}/{id}', [MasterDataController::class, 'update'])->name('master.update');
    Route::patch('/master/{table}/{id}/disable', [MasterDataController::class, 'disable'])->name('master.disable');
    Route::delete('/master/{table}/{id}', [MasterDataController::class, 'destroy'])->name('master.destroy');
    Route::post('/users/{user}/recover', [SuperAdminController::class, 'recover'])->name('users.recover');
    Route::get('/identitas-balai', [SuperAdminController::class, 'office'])->name('office');
    Route::post('/identitas-balai', [SuperAdminController::class, 'updateOffice'])->name('office.update');
    Route::get('/security', [SuperAdminController::class, 'security'])->name('security');
    Route::post('/security', [SuperAdminController::class, 'updateSecurity'])->name('security.update');
    Route::get('/integrations', [SuperAdminController::class, 'integrations'])->name('integrations');
    Route::get('/audit', [SuperAdminController::class, 'audit'])->name('audit');
    Route::get('/audit/export', [SuperAdminController::class, 'exportAudit'])->name('audit.export');
    Route::delete('/audit/{id}', [SuperAdminController::class, 'destroyAudit'])->name('audit.destroy');
    Route::delete('/audit', [SuperAdminController::class, 'clearAudit'])->name('audit.clear');
});

Route::middleware(['auth', 'active', '2fa.required', 'role:admin_bgtk'])->prefix('admin-bgtk')->name('admin-bgtk.')->group(function () {
    Route::get('/', [RoleDashboardController::class, 'adminBgtk'])->name('dashboard');
    Route::get('/announcements', [AnnouncementAdminController::class, 'index']);
    Route::post('/announcements', [AnnouncementAdminController::class, 'store']);
    Route::patch('/announcements/{announcement}', [AnnouncementAdminController::class, 'update']);
    Route::delete('/announcements/{announcement}', [AnnouncementAdminController::class, 'destroy']);
    Route::get('/monitoring', [AdminBgtkController::class, 'monitoring'])->name('monitoring');
    Route::get('/monitoring/export', [AdminBgtkController::class, 'exportMonitoring'])->name('monitoring.export');
    Route::get('/monitoring/activities/{activity}', [AdminBgtkController::class, 'monitoringActivity'])->name('monitoring.activity');
    Route::get('/monitoring/activities/{activity}/pdf', [AdminBgtkController::class, 'monitoringActivityPdf'])->name('monitoring.activity.pdf');
    Route::get('/activities', [ActivityController::class, 'index'])->name('activities');
    Route::get('/activities/create', [ActivityController::class, 'create'])->name('activities.create');
    Route::post('/activities', [ActivityController::class, 'store'])->name('activities.store');
    Route::get('/activities/{activity}', [ActivityController::class, 'show'])->name('activities.show');
    Route::get('/activities/{activity}/edit', [ActivityController::class, 'edit'])->name('activities.edit');
    Route::patch('/activities/{activity}', [ActivityController::class, 'update'])->name('activities.update');
    Route::delete('/activities/{activity}', [ActivityController::class, 'destroy'])->name('activities.destroy');
    Route::post('/activities/{activity}/submit', [ActivityController::class, 'submit'])->name('activities.submit');
    Route::post('/activities/{activity}/facilitators', [ActivityController::class, 'assignFacilitator'])->name('activities.facilitators');
});

Route::middleware(['auth', 'active', '2fa.required', 'role:pimpinan'])->group(function () {
    Route::get('/pimpinan', [RoleDashboardController::class, 'pimpinan'])->name('pimpinan.dashboard');
    Route::get('/pimpinan/persetujuan', [RoleDashboardController::class, 'pimpinanPersetujuan'])->name('pimpinan.persetujuan');
    Route::get('/pimpinan/monitoring', [RoleDashboardController::class, 'pimpinanMonitoring'])->name('pimpinan.monitoring');
    Route::get('/pimpinan/monitoring/{activity}/detail/{section}', [RoleDashboardController::class, 'pimpinanMonitoringDetail'])
        ->whereIn('section', ['progres', 'sertifikat', 'tata-naskah', 'laporan-akhir', 'spj', 'beban-staf'])
        ->name('pimpinan.monitoring.detail');
    Route::get('/pimpinan/arsip', [RoleDashboardController::class, 'pimpinanArsip'])->name('pimpinan.arsip');
    Route::get('/pimpinan/laporan', [RoleDashboardController::class, 'pimpinanLaporan'])->name('pimpinan.report');
    Route::get('/pimpinan/laporan/pratinjau', [RoleDashboardController::class, 'pimpinanLaporanPreview'])->name('pimpinan.report.preview');
    Route::get('/pimpinan/laporan/export', [RoleDashboardController::class, 'exportPimpinanReport'])->name('pimpinan.report.export');
    Route::get('/pimpinan/laporan/pdf', [RoleDashboardController::class, 'exportPimpinanPdf'])->name('pimpinan.report.pdf');
});

Route::middleware(['auth', 'active', '2fa.required', 'role:panitia'])->group(function () {
    Route::get('/keuangan', fn () => redirect('/panitia/keuangan'))->name('keuangan.dashboard');
});

Route::middleware(['auth', 'active', '2fa.required', 'role:pimpinan'])->prefix('approval')->group(function () {
    Route::get('/activities', [ActivityApprovalController::class, 'index']);
    Route::get('/activities/{activity}', [ActivityApprovalController::class, 'show']);
    Route::post('/activities/{activity}/approve', [ActivityApprovalController::class, 'approve']);
    Route::post('/activities/{activity}/return', [ActivityApprovalController::class, 'return']);
    Route::post('/seleksi/{proposal}/approve', [ActivityApprovalController::class, 'approveSelection']);
    Route::post('/seleksi/{proposal}/return', [ActivityApprovalController::class, 'returnSelection']);
});

Route::middleware(['auth', 'active', 'role:peserta'])->group(function () {
    Route::get('/pendaftaran/{application}/rtl', [RtlController::class, 'legacyShow']);
    Route::get('/rtl', [RtlController::class, 'index']);
    Route::get('/rtl/{report}', [RtlController::class, 'show']);
    Route::post('/rtl/{report}/draf', [RtlController::class, 'saveDraft']);
    Route::post('/rtl/{report}/ajukan', [RtlController::class, 'submit']);
    Route::post('/rtl/{report}/bukti', [RtlController::class, 'uploadEvidence']);
    Route::delete('/rtl/{report}/bukti/{attachment}', [RtlController::class, 'destroyEvidence']);
    Route::get('/kegiatan/{activity}/klaim', [FinanceController::class, 'claimsPage']);
    Route::get('/tes/{assessment}', [AssessmentController::class, 'instructions']);
    Route::post('/tes/{assessment}/mulai', [AssessmentController::class, 'start']);
    Route::get('/tes/{assessment}/kerjakan', [AssessmentController::class, 'show']);
    Route::get('/tes/percobaan/{attempt}', [AssessmentController::class, 'takeAttempt']);
    Route::post('/tes/{attempt}/jawaban', [AssessmentController::class, 'answer']);
    Route::post('/tes/{attempt}/kumpulkan', [AssessmentController::class, 'submit']);
    Route::get('/sesi/{session}/tugas', [TaskSubmissionController::class, 'index']);
    Route::post('/sesi/{session}/tugas/{evaluation}', [TaskSubmissionController::class, 'submit']);
    Route::get('/sesi/{session}/tugas/{evaluation}/unduh', [TaskSubmissionController::class, 'download']);
    Route::get('/kegiatan/{activity}/daftar', [ApplicationController::class, 'create'])->middleware(['otp.verified', 'gtk.checked']);
    Route::post('/kegiatan/{activity}/kode-undangan', [ApplicationController::class, 'useInvitationCode'])->middleware(['otp.verified', 'gtk.checked']);
    Route::post('/pendaftaran/{application}/simpan', [ApplicationController::class, 'save'])->middleware(['otp.verified', 'gtk.checked']);
    Route::post('/pendaftaran/{application}/ktp', [ApplicationController::class, 'uploadKtp'])->middleware(['otp.verified', 'gtk.checked']);
    Route::post('/pendaftaran/{application}/ajukan', [ApplicationController::class, 'submit'])->middleware(['otp.verified', 'gtk.checked']);
    Route::post('/pendaftaran/{application}/dokumen', [ApplicationController::class, 'uploadDocument'])->middleware(['otp.verified', 'gtk.checked']);
    Route::delete('/pendaftaran/{application}/dokumen/{document}', [ApplicationController::class, 'deleteDocument'])->middleware(['otp.verified', 'gtk.checked']);
    Route::post('/pendaftaran/{application}/konfirmasi', [ParticipantController::class, 'confirm']);
    Route::post('/pendaftaran/{application}/mengundurkan-diri', [ParticipantController::class, 'withdraw']);
    Route::get('/pendaftaran/{application}', [ApplicationController::class, 'show'])->name('applications.show');
    Route::get('/pendaftaran/{application}/kartu', [ApplicationController::class, 'card']);
    Route::get('/pendaftaran/{application}/template/{type}', [ApplicationController::class, 'template']);
    Route::get('/kegiatan-saya', [ApplicationController::class, 'mine']);
    Route::get('/sertifikat-saya', [CertificateController::class, 'mine']);
    Route::get('/materi/{material}', [ApplicationController::class, 'downloadMaterial']);
    Route::get('/tugas/{task}', [TaskSubmissionController::class, 'showTask']);
    Route::post('/tugas/{task}', [TaskSubmissionController::class, 'submitTask']);
    Route::get('/survei/{assessment}', [SurveyController::class, 'show']);
    Route::post('/survei/{assessment}', [SurveyController::class, 'submit']);
    Route::get('/kegiatan/{activity}/nilai', [AssessmentGradingController::class, 'myScores']);
});

Route::middleware(['auth', 'active', '2fa.required'])->post('/data-dummy/{role}/{menu}', [DummyDataController::class, 'store']);

Route::middleware(['auth', 'active', 'role:fasilitator'])->prefix('fasilitator')->group(function () {
    Route::post('/kelas/{activity}/{class}/data-dummy', [DummyDataController::class, 'storeClass']);
    Route::get('/', [FacilitatorDashboardController::class, 'dashboard']);
    Route::get('/kelas', [FacilitatorDashboardController::class, 'classes']);
    Route::get('/kelas/{activity}/ringkasan-pdf', [FacilitatorDashboardController::class, 'summaryPdf']);
    Route::get('/kelas/{activity}/{class}/ringkasan-pdf', [FacilitatorDashboardController::class, 'summaryPdf']);
    Route::get('/kelas/{activity}/{class?}', [FacilitatorDashboardController::class, 'show']);
    Route::get('/riwayat', [FacilitatorDashboardController::class, 'history']);
    Route::post('/kegiatan/{activity}/rekap-nilai/kirim', [FacilitatorDashboardController::class, 'submitRecap']);
    Route::get('/sesi/{session}/tugas/{evaluation}/unduh', [TaskSubmissionController::class, 'download']);
    Route::get('/kegiatan/{activity}/penilaian', [AssessmentGradingController::class, 'queue']);
    Route::post('/penilaian/{evaluation}', [AssessmentGradingController::class, 'gradeEvaluation']);
    Route::post('/penilaian/{evaluation}/jawaban/{answer}', [AssessmentGradingController::class, 'gradeAnswer']);
    Route::get('/kegiatan/{activity}/rekap-nilai', [AssessmentGradingController::class, 'recap']);
    Route::get('/sesi/{session}/materi', [FacilitatorController::class, 'materials']);
    Route::post('/sesi/{session}/materi', [FacilitatorController::class, 'upload']);
    Route::patch('/sesi/{session}/materi/{material}', [FacilitatorController::class, 'replaceMaterial']);
    Route::delete('/sesi/{session}/materi/{material}', [FacilitatorController::class, 'destroyMaterial']);
    Route::get('/sesi/{session}/materi/{material}', [FacilitatorController::class, 'material']);
    Route::get('/rtl', [RtlController::class, 'facilitatorIndex']);
    Route::post('/rtl/{report}/nilai', [RtlController::class, 'facilitatorGrade']);
    Route::post('/rtl/{report}/minta-revisi', [RtlController::class, 'facilitatorRequestRevision']);
    Route::get('/pembayaran', [FacilitatorController::class, 'paymentProfile']);
    Route::post('/pembayaran', [FacilitatorController::class, 'savePaymentProfile']);
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/pendaftaran/{application}/dokumen/{document}', [ApplicationController::class, 'download']);
    Route::get('/rtl/bukti/{attachment}/unduh', [RtlController::class, 'downloadAttachment']);
    Route::get('/tugas/{task}/unduh/{evaluation?}', [TaskSubmissionController::class, 'downloadTask']);
    Route::get('/kegiatan/{activity}/keuangan', [FinanceController::class, 'index'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/keuangan/pagu', [FinanceController::class, 'budget'])->middleware('role:panitia');
    Route::post('/kegiatan/{activity}/keuangan/usulan/{proposal}/cek-komitmen', [FinanceController::class, 'checkCommitment'])->middleware('role:panitia');
    Route::post('/kegiatan/{activity}/keuangan/penerima/{user}', [FinanceController::class, 'profile'])->middleware('role:panitia');
    Route::patch('/kegiatan/{activity}/keuangan/penerima/{profile}/verifikasi', [FinanceController::class, 'verifyProfile'])->middleware('role:panitia');
    Route::get('/kegiatan/{activity}/keuangan/penerima/{profile}/buka', [FinanceController::class, 'revealProfile'])->middleware('role:panitia');
    Route::post('/kegiatan/{activity}/keuangan/klaim', [FinanceController::class, 'claim'])->middleware('role:peserta');
    Route::post('/kegiatan/{activity}/keuangan/klaim/{claim}/revisi', [FinanceController::class, 'reviseClaim'])->middleware('role:peserta');
    Route::get('/kegiatan/{activity}/keuangan/klaim/{claim}/bukti/{index}', [FinanceController::class, 'receipt']);
    Route::post('/kegiatan/{activity}/keuangan/klaim/{claim}/bukti-bayar', [FinanceController::class, 'uploadClaimPaymentProof'])->middleware('role:panitia');
    Route::patch('/kegiatan/{activity}/keuangan/klaim/{claim}/bukti/{receipt}/verifikasi', [FinanceController::class, 'verifyClaimReceipt'])->middleware('role:panitia');
    Route::patch('/kegiatan/{activity}/keuangan/dokumen/{document}/verifikasi', [FinanceController::class, 'verifyApplicationDocument'])->middleware('role:panitia');
    Route::get('/kegiatan/{activity}/spd-saya', [FinanceController::class, 'mySpd'])->middleware('role:peserta,fasilitator');
    Route::patch('/kegiatan/{activity}/keuangan/klaim/{claim}', [FinanceController::class, 'transition'])->middleware('role:panitia');
    Route::post('/kegiatan/{activity}/keuangan/pagu/{budget}/kunci', [FinanceController::class, 'lockBudget'])->middleware('role:panitia');
    Route::get('/kegiatan/{activity}/keuangan/export', [FinanceController::class, 'export'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/validasi-anggaran', [FinanceController::class, 'validateActivityBudget'])->middleware('role:panitia');
    Route::get('/kegiatan/{activity}/keuangan/nominatif', [FinanceController::class, 'nominative'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/keuangan/nominatif', [FinanceController::class, 'generateNominative'])->middleware('role:panitia');
    Route::patch('/kegiatan/{activity}/keuangan/nominatif/{list}', [FinanceController::class, 'transitionNominative'])->middleware('role:panitia');
    Route::post('/kegiatan/{activity}/keuangan/nominatif/{list}/bukti-bayar', [FinanceController::class, 'uploadPaymentProof'])->middleware('role:panitia');
    Route::get('/kegiatan/{activity}/keuangan/nominatif/export-sakti', [FinanceController::class, 'nominativeSaktiExport'])->middleware('role:panitia');
    Route::get('/kegiatan/{activity}/keuangan/nominatif/{list}/dokumen/{format}', [FinanceController::class, 'nominativeDocument'])->middleware('role:panitia');
    Route::get('/kegiatan/{activity}/keuangan/spj/bundel', [FinanceController::class, 'spjBundle'])->middleware('role:panitia');
    Route::get('/kegiatan/{activity}/kelulusan/berita-acara', [GraduationController::class, 'beritaAcara'])->middleware('role:panitia,admin_bgtk,pimpinan');
    Route::get('/kegiatan/{activity}/laporan-akhir', [GraduationController::class, 'laporanAkhir']);
    Route::get('/kegiatan/{activity}/laporan-akhir/pratinjau', [GraduationController::class, 'previewLaporanAkhir']);
    Route::post('/kegiatan/{activity}/laporan-akhir/unggah', [GraduationController::class, 'uploadFinalReport'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/laporan-akhir/ajukan', [GraduationController::class, 'submitFinalReport'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/laporan-akhir/setujui-internal', [GraduationController::class, 'approveFinalReportInternal'])->middleware('role:panitia');
    Route::post('/kegiatan/{activity}/laporan-akhir/kembalikan', [GraduationController::class, 'returnFinalReport'])->middleware('role:panitia,pimpinan,admin_bgtk');
    Route::post('/kegiatan/{activity}/laporan-akhir/sahkan', [GraduationController::class, 'approveFinalReport'])->middleware('role:pimpinan');
    Route::post('/kegiatan/{activity}/spj/sahkan', [GraduationController::class, 'approveSpj'])->middleware('role:pimpinan');
    Route::get('/nominatif', [FinanceController::class, 'nominativeIndex'])->middleware('role:panitia,admin_bgtk');
    Route::get('/kegiatan/{activity}/undangan', [InvitationController::class, 'index']);
    Route::post('/kegiatan/{activity}/undangan', [InvitationController::class, 'store']);
    Route::delete('/kegiatan/{activity}/undangan/{invitation}', [InvitationController::class, 'destroy']);
    Route::post('/kegiatan/{activity}/kunci-peserta', [ParticipantController::class, 'lock']);
    Route::post('/kegiatan/{activity}/buka-kunci-peserta', [ParticipantController::class, 'unlock']);
    Route::get('/kegiatan/{activity}/kelulusan', [GraduationController::class, 'index'])->middleware('role:panitia,admin_bgtk,pimpinan');
    Route::post('/kegiatan/{activity}/kelulusan/massal', [GraduationController::class, 'decideBulk'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/kelulusan/finalisasi', [GraduationController::class, 'finalize'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/kelulusan/buka-kembali', [GraduationController::class, 'reopen'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/kelulusan/teruskan-keuangan', [GraduationController::class, 'forwardToFinance'])->middleware('role:panitia,admin_bgtk');
    Route::get('/kegiatan/{activity}/kelulusan/export', [GraduationController::class, 'export'])->middleware('role:panitia,admin_bgtk,pimpinan');
    Route::post('/kegiatan/{activity}/kelulusan/{application}', [GraduationController::class, 'decide'])->middleware('role:panitia,admin_bgtk');
    Route::post('/kegiatan/{activity}/sertifikat/ajukan', [GraduationController::class, 'submitCertificates'])->middleware('role:panitia,admin_bgtk');
    Route::patch('/kegiatan/{activity}/status', [GraduationController::class, 'transitionStatus'])->middleware('role:panitia,admin_bgtk');
    Route::get('/pendaftaran/{application}/hasil-kelulusan', [GraduationController::class, 'showResult']);
    Route::get('/sesi/{session}/qr', [AttendanceController::class, 'screen'])->middleware('role:panitia,fasilitator,admin_bgtk');
    Route::get('/sesi/{session}/qr/token', [AttendanceController::class, 'refreshToken'])->middleware('role:panitia,fasilitator,admin_bgtk');
    Route::get('/sesi/{session}/presensi/rekap', [AttendanceReviewController::class, 'summary'])->middleware('role:panitia,fasilitator,admin_bgtk');
    Route::get('/kegiatan/{activity}/presensi/rekap', [AttendanceReviewController::class, 'activityRecap'])->middleware('role:panitia,fasilitator,admin_bgtk');
    Route::get('/kegiatan/{activity}/presensi/rekap/export', [AttendanceReviewController::class, 'exportActivityRecap'])->middleware('role:panitia,fasilitator,admin_bgtk');
    Route::get('/sesi/{session}/presensi/review', [AttendanceReviewController::class, 'index'])->middleware('role:panitia,fasilitator,admin_bgtk');
    Route::patch('/sesi/{session}/presensi/bulk', [AttendanceReviewController::class, 'bulkValidate'])->middleware('role:panitia');
    Route::post('/sesi/{session}/presensi/manual', [AttendanceReviewController::class, 'manualCorrect'])->middleware('role:panitia');
    Route::patch('/sesi/{session}/presensi/{record}', [AttendanceReviewController::class, 'validateRecord'])->whereNumber('record')->middleware('role:panitia');
    Route::get('/presensi/scan', [AttendanceController::class, 'scanPage'])->middleware('role:peserta');
    Route::get('/presensi/riwayat', [AttendanceController::class, 'history'])->middleware('role:peserta');
    Route::post('/sesi/{session}/presensi', [AttendanceController::class, 'scan'])->middleware('role:peserta');
});

Route::middleware(['auth', 'active', 'role:panitia'])->prefix('panitia')->group(function () {
    Route::get('/', [RoleDashboardController::class, 'panitia'])->name('panitia.dashboard');
    Route::get('/kegiatan', [RoleDashboardController::class, 'panitiaKegiatan']);
    Route::post('/kegiatan/{activity}/data-dummy', [PanitiaActivityController::class, 'fillDummy']);
    Route::get('/kegiatan/{activity}', [PanitiaActivityController::class, 'show']);
    Route::get('/riwayat', [RoleDashboardController::class, 'panitiaRiwayat']);
    Route::get('/riwayat/{activity}/pdf', [RoleDashboardController::class, 'panitiaRiwayatPdf']);
    Route::get('/pj', [RoleDashboardController::class, 'panitiaPj']);
    Route::get('/pj/kegiatan', [RoleDashboardController::class, 'panitiaSection'])->defaults('position', 'pj')->defaults('section', 'kegiatan');
    Route::get('/pj/monitoring', [RoleDashboardController::class, 'panitiaSection'])->defaults('position', 'pj')->defaults('section', 'monitoring');
    Route::get('/pj/persetujuan', [RoleDashboardController::class, 'panitiaSection'])->defaults('position', 'pj')->defaults('section', 'persetujuan');
    Route::get('/pj/evaluasi', [RoleDashboardController::class, 'panitiaSection'])->defaults('position', 'pj')->defaults('section', 'evaluasi');
    Route::get('/pj/arsip', [RoleDashboardController::class, 'panitiaSection'])->defaults('position', 'pj')->defaults('section', 'arsip');
    Route::get('/ketua', [RoleDashboardController::class, 'panitiaKetua']);
    Route::get('/ketua/kegiatan/{activity}', [RoleDashboardController::class, 'panitiaKetuaActivity']);
    Route::get('/anggota', [RoleDashboardController::class, 'panitiaAnggota']);
    Route::get('/keuangan', [RoleDashboardController::class, 'panitiaKeuangan']);
    Route::get('/{position}/{section}', [RoleDashboardController::class, 'panitiaSection'])
        ->whereIn('position', ['pj', 'ketua', 'anggota', 'keuangan']);
    Route::get('/kegiatan/{activity}/pendaftar', [ParticipantController::class, 'index']);
    Route::post('/pendaftaran/{application}/review', [ParticipantController::class, 'review']);
    Route::post('/pendaftaran/{application}/seleksi', [ParticipantController::class, 'select']);
    Route::post('/pendaftaran/{application}/mundur', [ParticipantController::class, 'managerWithdraw']);
    Route::post('/kegiatan/{activity}/usulan-seleksi', [ParticipantController::class, 'proposeSelection']);
    Route::post('/kegiatan/{activity}/ganti-peserta', [ParticipantController::class, 'replaceParticipant']);
    Route::get('/sesi/{session}/materi', [FacilitatorController::class, 'materials']);
    Route::post('/sesi/{session}/materi', [FacilitatorController::class, 'upload']);
    Route::patch('/sesi/{session}/materi/{material}', [FacilitatorController::class, 'replaceMaterial']);
    Route::delete('/sesi/{session}/materi/{material}', [FacilitatorController::class, 'destroyMaterial']);
    Route::get('/sesi/{session}/materi/{material}', [FacilitatorController::class, 'material']);
    Route::get('/kegiatan/{activity}/rtl', [RtlMonitoringController::class, 'index']);
    Route::patch('/kegiatan/{activity}/rtl/tenggat', [RtlMonitoringController::class, 'updateDueDate']);
    Route::get('/kegiatan/{activity}/rtl/export', [RtlMonitoringController::class, 'export']);
});

Route::middleware(['auth', 'active', 'role:panitia,fasilitator'])->prefix('panitia')->group(function () {
    Route::post('/kegiatan/{activity}/sesi', [ParticipantController::class, 'createSession']);
    Route::post('/kegiatan/{activity}/fasilitator', [ParticipantController::class, 'assignFacilitator']);
    Route::post('/sesi/{session}/peserta', [ParticipantController::class, 'enrollSession']);
    Route::get('/kegiatan/{activity}/pembelajaran', [LearningScheduleController::class, 'index']);
    Route::post('/kegiatan/{activity}/kelas', [LearningScheduleController::class, 'storeClass']);
    Route::patch('/kelas/{class}', [LearningScheduleController::class, 'updateClass']);
    Route::delete('/kelas/{class}', [LearningScheduleController::class, 'destroyClass']);
    Route::post('/kegiatan/{activity}/jadwal-sesi', [LearningScheduleController::class, 'storeSession']);
    Route::patch('/jadwal-sesi/{session}', [LearningScheduleController::class, 'updateSession']);
    Route::delete('/jadwal-sesi/{session}', [LearningScheduleController::class, 'destroySession']);
    Route::post('/kelas/{class}/peserta', [LearningScheduleController::class, 'assignMember']);
    Route::delete('/kelas/{class}/peserta/{member}', [LearningScheduleController::class, 'removeMember']);
    Route::get('/kegiatan/{activity}/bank-soal', [AssessmentManagementController::class, 'index']);
    Route::post('/kegiatan/{activity}/bank-soal', [AssessmentManagementController::class, 'storeAssessment']);
    Route::post('/kegiatan/{activity}/bobot-nilai', [AssessmentManagementController::class, 'updateScoreSettings']);
    Route::post('/assessment/{assessment}/soal', [AssessmentManagementController::class, 'storeQuestion']);
    Route::patch('/soal/{question}', [AssessmentManagementController::class, 'updateQuestion']);
    Route::delete('/soal/{question}', [AssessmentManagementController::class, 'destroyQuestion']);
    Route::post('/soal/{question}/duplikat', [AssessmentManagementController::class, 'duplicateQuestion']);
    Route::get('/assessment/{assessment}/preview', [AssessmentManagementController::class, 'preview']);
    Route::get('/kegiatan/{activity}/tugas', [TaskDefinitionController::class, 'index']);
    Route::post('/kegiatan/{activity}/tugas', [TaskDefinitionController::class, 'store']);
    Route::patch('/tugas-definisi/{task}', [TaskDefinitionController::class, 'update']);
    Route::delete('/tugas-definisi/{task}', [TaskDefinitionController::class, 'destroy']);
    Route::get('/survei/{assessment}/hasil', [SurveyController::class, 'results']);
    Route::get('/kegiatan/{activity}/penilaian', [AssessmentGradingController::class, 'queue']);
    Route::post('/penilaian/{evaluation}', [AssessmentGradingController::class, 'gradeEvaluation']);
    Route::post('/penilaian/{evaluation}/jawaban/{answer}', [AssessmentGradingController::class, 'gradeAnswer']);
    Route::get('/kegiatan/{activity}/rekap-nilai', [AssessmentGradingController::class, 'recap']);
});

Route::middleware(['auth', 'active', 'verified'])->group(function () {
    Route::get('dashboard', [RoleDashboardController::class, 'participant'])->name('dashboard');
    Route::get('notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifikasi/baca-semua', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifikasi/{notification}/baca', [NotificationController::class, 'read'])->name('notifications.read');
});

require __DIR__.'/settings.php';
