<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\EvaluationTask;
use App\Models\TteDocument;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Pemetaan aksi (route mutasi) ke alert:judul, peran penerima, dan pengguna terdampak.
 * Dipakai oleh middleware RecordActionAlert agar setiap aksi memiliki alert.
 */
final class AlertRegistry
{
    /** @var array<int, string> */
    private const MANAGEMENT = ['super_admin', 'admin_bgtk'];

    /** @var array<int, string> */
    private const LEADERSHIP = ['pimpinan'];

    /** @var array<int, string> */
    private const OPERATIONS = ['admin_bgtk', 'panitia'];

    /** @var array<int, string> */
    private const LEARNING = ['admin_bgtk', 'panitia', 'fasilitator'];

    /** @var array<int, string> */
    private const FINANCE = ['panitia', 'admin_bgtk'];

    /** @var array<int, string> */
    private const FINANCE_AND_LEADERSHIP = ['panitia', 'admin_bgtk', 'pimpinan'];

    /** @var array<int, string> */
    private const GOVERNANCE = ['super_admin', 'admin_bgtk', 'pimpinan', 'panitia', 'fasilitator', 'peserta'];

    /**
     * @return array{
     *     type: string,
     *     title: string,
     *     body: string,
     *     roles: array<int, string>,
     *     targets: array<int, int|string>,
     *     target_title: ?string,
     *     target_body: ?string,
     *     activity_id: ?int
     * }|null
     */
    public static function resolve(Request $request, User $actor): ?array
    {
        $uri = (string) ($request->route()?->uri() ?? '');
        $method = strtoupper($request->method());

        if ($uri === '' || self::excluded($uri, $method) || ($uri === 'settings/profile' && $method === 'DELETE')) {
            return null;
        }

        $toggledActive = fn (): bool => (bool) User::query()
            ->whereKey(self::routeId($request, 'user'))
            ->value('is_active');

        $rules = [
            // Super Admin & Manajemen Akun
            ['super-admin/users/*/recover', ['POST'], 'account.recovered', 'Akses akun dipulihkan', self::MANAGEMENT, ['route.user'], 'Akses akun Anda dipulihkan', fn () => 'Akses akun Anda telah dipulihkan oleh '.$actor->name.'.'],
            ['super-admin/accounts', ['POST'], 'account.created', 'Akun pengguna dibuat', self::MANAGEMENT, [], null, null],
            ['super-admin/accounts/*/reset-password', ['POST'], 'account.password_reset', 'Kata sandi akun diatur ulang', self::MANAGEMENT, ['route.user'], 'Kata sandi akun Anda diatur ulang', fn () => 'Kata sandi akun Anda telah diatur ulang oleh '.$actor->name.'.'],
            ['super-admin/accounts/*/toggle', ['PATCH'], 'account.toggled', fn () => $toggledActive() ? 'Akun pengguna diaktifkan' : 'Akun pengguna dinonaktifkan', self::MANAGEMENT, ['route.user'], fn () => $toggledActive() ? 'Akun Anda diaktifkan' : 'Akun Anda dinonaktifkan', fn () => ($toggledActive() ? 'Akun Anda telah diaktifkan' : 'Akun Anda telah dinonaktifkan').' oleh '.$actor->name.'.'],
            ['super-admin/accounts/*', ['DELETE'], 'account.deleted', 'Akun pengguna dihapus', self::MANAGEMENT, [], null, null],
            ['admin-bgtk/announcements', ['POST'], 'announcement.created', 'Pengumuman diterbitkan', self::GOVERNANCE, [], null, null],
            ['admin-bgtk/announcements/*', ['PATCH'], 'announcement.updated', 'Pengumuman diperbarui', self::GOVERNANCE, [], null, null],
            ['super-admin/master/*/*/disable', ['PATCH'], 'master.disabled', 'Data master dinonaktifkan', self::MANAGEMENT, [], null, null],
            ['super-admin/master/*/*', ['PATCH'], 'master.updated', 'Data master diperbarui', self::MANAGEMENT, [], null, null],
            ['super-admin/master/*/*', ['DELETE'], 'master.deleted', 'Data master dihapus', self::MANAGEMENT, [], null, null],
            ['super-admin/master/*', ['POST'], 'master.created', 'Data master ditambahkan', self::MANAGEMENT, [], null, null],
            ['super-admin/audit/*', ['DELETE'], 'audit_logs.deleted', 'Catatan audit dihapus', ['super_admin'], [], null, null],
            ['super-admin/audit', ['DELETE'], 'audit_logs.cleared', 'Catatan audit dibersihkan', ['super_admin'], [], null, null],
            ['admin-bgtk/activities/*/facilitators', ['POST'], 'activity.facilitator_assigned', 'Fasilitator kegiatan ditetapkan', self::OPERATIONS, ['request.user_id'], 'Anda ditetapkan sebagai fasilitator kegiatan', fn () => 'Anda ditetapkan sebagai fasilitator kegiatan oleh '.$actor->name.'.'],
            ['admin-bgtk/activities/*/submit', ['POST'], 'activity.submitted', 'Kegiatan diajukan untuk persetujuan', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.activity'], 'Kegiatan Anda diajukan untuk persetujuan', fn () => 'Kegiatan Anda diajukan untuk persetujuan oleh '.$actor->name.'.'],
            ['admin-bgtk/activities', ['POST'], 'activity.created', 'Kegiatan dibuat', array_merge(self::OPERATIONS, self::LEADERSHIP), [], null, null],
            ['admin-bgtk/activities/*', ['PATCH'], 'activity.updated', 'Kegiatan diperbarui', array_merge(self::OPERATIONS, self::LEADERSHIP), [], null, null],
            ['admin-bgtk/activities/*', ['DELETE'], 'activity.deleted', 'Kegiatan dihapus', array_merge(self::OPERATIONS, self::LEADERSHIP), [], null, null],

            // Approval Pimpinan
            ['approval/activities/*/approve', ['POST'], 'activity.approved', 'Kegiatan disetujui', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.activity'], 'Kegiatan Anda disetujui', fn () => 'Kegiatan Anda disetujui oleh '.$actor->name.'.'],
            ['approval/activities/*/return', ['POST'], 'activity.returned', 'Kegiatan dikembalikan untuk perbaikan', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.activity'], 'Kegiatan Anda dikembalikan', fn () => 'Kegiatan Anda dikembalikan untuk perbaikan oleh '.$actor->name.'.'],
            ['approval/seleksi/*/approve', ['POST'], 'selection.approved', 'Usulan seleksi disetujui', array_merge(self::LEADERSHIP, self::OPERATIONS), [], null, null],
            ['approval/seleksi/*/return', ['POST'], 'selection.returned', 'Usulan seleksi dikembalikan', array_merge(self::LEADERSHIP, self::OPERATIONS), [], null, null],

            // Panitia: peserta & seleksi
            ['panitia/pendaftaran/*/review', ['POST'], 'participant.reviewed', 'Pendaftaran peserta ditinjau', self::OPERATIONS, ['route.application'], 'Pendaftaran Anda ditinjau', fn () => 'Berkas pendaftaran Anda telah ditinjau oleh '.$actor->name.'.'],
            ['panitia/pendaftaran/*/seleksi', ['POST'], 'participant.selected', 'Status peserta ditetapkan', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.application'], 'Status pendaftaran Anda ditetapkan', fn () => 'Status pendaftaran Anda telah ditetapkan oleh '.$actor->name.'.'],
            ['panitia/pendaftaran/*/mundur', ['POST'], 'participant.withdrawn', 'Peserta diundurkan', self::OPERATIONS, ['route.application'], 'Status peserta Anda diubah', fn () => 'Peserta ditandai mundur oleh '.$actor->name.'.'],
            ['panitia/kegiatan/*/usulan-seleksi', ['POST'], 'selection.proposed', 'Usulan seleksi peserta dibuat', array_merge(self::LEADERSHIP, self::OPERATIONS), [], null, null],
            ['panitia/kegiatan/*/ganti-peserta', ['POST'], 'participant.replaced', 'Peserta kegiatan diganti', array_merge(self::LEADERSHIP, self::OPERATIONS), ['request.withdrawn_application_id', 'request.replacement_application_id'], 'Status peserta Anda diperbarui', fn () => 'Peserta kegiatan diganti oleh '.$actor->name.'.'],
            ['panitia/kegiatan/*/fasilitator', ['POST'], 'activity.facilitator_assigned', 'Fasilitator kegiatan ditetapkan', self::OPERATIONS, ['request.user_id'], 'Anda ditetapkan sebagai fasilitator kegiatan', fn () => 'Anda ditetapkan sebagai fasilitator kegiatan oleh '.$actor->name.'.'],
            ['panitia/sesi/*/peserta', ['POST'], 'session.participant_enrolled', 'Peserta ditambahkan ke sesi', self::LEARNING, ['request.application_id'], 'Anda terdaftar pada sesi pembelajaran', fn () => 'Anda ditambahkan ke sesi pembelajaran oleh '.$actor->name.'.'],
            ['panitia/kegiatan/*/sesi', ['POST'], 'session.created', 'Sesi kegiatan dibuat', self::LEARNING, [], null, null],
            ['panitia/kegiatan/*/jadwal-sesi', ['POST'], 'schedule.created', 'Jadwal sesi dibuat', self::LEARNING, [], null, null],
            ['panitia/jadwal-sesi/*', ['PATCH'], 'schedule.updated', 'Jadwal sesi diperbarui', self::LEARNING, [], null, null],
            ['panitia/jadwal-sesi/*', ['DELETE'], 'schedule.deleted', 'Jadwal sesi dihapus', self::LEARNING, [], null, null],
            ['panitia/kegiatan/*/kelas', ['POST'], 'class.created', 'Kelas pelatihan dibuat', self::LEARNING, [], null, null],
            ['panitia/kelas/*/peserta/*', ['DELETE'], 'class.member_removed', 'Peserta dikeluarkan dari kelas', self::LEARNING, [], null, null],
            ['panitia/kelas/*/peserta', ['POST'], 'class.member_assigned', 'Peserta ditambahkan ke kelas', self::LEARNING, ['request.application_id'], 'Anda ditempatkan ke kelas pelatihan', fn () => 'Anda ditempatkan ke kelas pelatihan oleh '.$actor->name.'.'],
            ['panitia/kelas/*', ['PATCH'], 'class.updated', 'Kelas pelatihan diperbarui', self::LEARNING, [], null, null],
            ['panitia/kelas/*', ['DELETE'], 'class.deleted', 'Kelas pelatihan dihapus', self::LEARNING, [], null, null],

            // Panitia: asesmen, tugas, penilaian, RTL
            ['panitia/kegiatan/*/bank-soal', ['POST'], 'assessment.created', 'Asesmen dibuat', self::OPERATIONS, [], null, null],
            ['panitia/kegiatan/*/bobot-nilai', ['POST'], 'assessment.score_settings_updated', 'Bobot nilai diperbarui', self::LEARNING, [], null, null],
            ['panitia/assessment/*/soal', ['POST'], 'assessment.question_created', 'Butir soal ditambahkan', self::OPERATIONS, [], null, null],
            ['panitia/soal/*/duplikat', ['POST'], 'assessment.question_duplicated', 'Butir soal diduplikasi', self::OPERATIONS, [], null, null],
            ['panitia/soal/*', ['PATCH'], 'assessment.question_updated', 'Butir soal diperbarui', self::OPERATIONS, [], null, null],
            ['panitia/soal/*', ['DELETE'], 'assessment.question_deleted', 'Butir soal dihapus', self::OPERATIONS, [], null, null],
            ['panitia/kegiatan/*/tugas', ['POST'], 'task.created', 'Definisi tugas dibuat', self::LEARNING, [], null, null],
            ['panitia/tugas-definisi/*', ['DELETE'], 'task.deleted', 'Definisi tugas dihapus', self::LEARNING, [], null, null],
            ['panitia/penilaian/*/jawaban/*', ['POST'], 'grading.answer', 'Nilai jawaban peserta diberikan', self::OPERATIONS, [], null, null],
            ['panitia/penilaian/*', ['POST'], 'grading.evaluation', 'Nilai peserta diberikan', self::OPERATIONS, [], null, null],
            ['panitia/kegiatan/*/rtl/tenggat', ['PATCH'], 'rtl.due_date_updated', 'Tenggat RTL diperbarui', self::LEARNING, [], null, null],

            // Fasilitator
            ['fasilitator/sesi/*/presensi', ['PATCH'], 'attendance.validated', 'Presensi peserta divalidasi', self::LEARNING, [], null, null],
            ['fasilitator/sesi/*/materi', ['POST'], 'material.uploaded', 'Materi pembelajaran diunggah', self::LEARNING, [], null, null],
            ['fasilitator/sesi/*/materi/*', ['PATCH'], 'material.updated', 'Materi pembelajaran diperbarui', self::LEARNING, [], null, null],
            ['fasilitator/sesi/*/materi/*', ['DELETE'], 'material.deleted', 'Materi pembelajaran dihapus', self::LEARNING, [], null, null],
            ['panitia/sesi/*/materi', ['POST'], 'material.uploaded', 'Materi pembelajaran diunggah', self::LEARNING, [], null, null],
            ['panitia/sesi/*/materi/*', ['PATCH'], 'material.updated', 'Materi pembelajaran diperbarui', self::LEARNING, [], null, null],
            ['panitia/sesi/*/materi/*', ['DELETE'], 'material.deleted', 'Materi pembelajaran dihapus', self::LEARNING, [], null, null],
            ['fasilitator/penilaian/*/jawaban/*', ['POST'], 'grading.answer', 'Nilai jawaban peserta diberikan', self::LEARNING, [], null, null],
            ['fasilitator/penilaian/*', ['POST'], 'grading.evaluation', 'Nilai peserta diberikan', self::LEARNING, [], null, null],
            ['fasilitator/rtl/*/nilai', ['POST'], 'rtl.graded', 'Laporan RTL dinilai', self::OPERATIONS, ['route.report'], 'Laporan RTL Anda telah dinilai', fn () => 'Laporan RTL Anda telah dinilai oleh '.$actor->name.'.'],
            ['fasilitator/rtl/*/minta-revisi', ['POST'], 'rtl.revision_requested', 'Revisi laporan RTL diminta', self::OPERATIONS, ['route.report'], 'Laporan RTL Anda perlu direvisi', fn () => 'Revisi laporan RTL Anda diminta oleh '.$actor->name.'.'],

            // Peserta: pendaftaran, RTL, tes, tugas, survei
            ['pendaftaran/*/simpan', ['POST'], 'application.saved', 'Draf pendaftaran disimpan', self::OPERATIONS, [], null, null],
            ['pendaftaran/*/ktp', ['POST'], 'application.ktp_uploaded', 'KTP pendaftaran diunggah', self::OPERATIONS, [], null, null],
            ['pendaftaran/*/ajukan', ['POST'], 'application.submitted', 'Pendaftaran diajukan', self::OPERATIONS, [], null, null],
            ['pendaftaran/*/dokumen', ['POST'], 'application.document_uploaded', 'Dokumen pendaftaran diunggah', self::OPERATIONS, [], null, null],
            ['pendaftaran/*/dokumen/*', ['DELETE'], 'application.document_deleted', 'Dokumen pendaftaran dihapus', self::OPERATIONS, [], null, null],
            ['pendaftaran/*/konfirmasi', ['POST'], 'application.confirmed', 'Kesediaan peserta dikonfirmasi', self::OPERATIONS, [], null, null],
            ['pendaftaran/*/mengundurkan-diri', ['POST'], 'application.withdrawn', 'Peserta mengundurkan diri', array_merge(self::LEADERSHIP, self::OPERATIONS), [], null, null],
            ['rtl/*/draf', ['POST'], 'rtl.draft_saved', 'Draf RTL disimpan', self::LEARNING, ['route.report'], 'Draf RTL Anda disimpan', fn () => 'Draf RTL Anda disimpan oleh '.$actor->name.'.'],
            ['rtl/*/ajukan', ['POST'], 'rtl.submitted', 'Laporan RTL diajukan', self::LEARNING, ['route.report'], 'Laporan RTL Anda diajukan', fn () => 'Laporan RTL Anda diajukan oleh '.$actor->name.'.'],
            ['rtl/*/bukti', ['POST'], 'rtl.evidence_uploaded', 'Bukti RTL diunggah', self::LEARNING, ['route.report'], 'Bukti RTL Anda diunggah', fn () => 'Bukti RTL Anda diunggah oleh '.$actor->name.'.'],
            ['rtl/*/bukti/*', ['DELETE'], 'rtl.evidence_deleted', 'Bukti RTL dihapus', self::LEARNING, ['route.report'], 'Bukti RTL Anda dihapus', fn () => 'Bukti RTL Anda dihapus oleh '.$actor->name.'.'],
            ['tes/*/mulai', ['POST'], 'assessment.started', 'Tes dimulai', [], [], null, null],
            ['tes/*/jawaban', ['POST'], 'assessment.answer_saved', 'Jawaban tes disimpan', [], [], null, null],
            ['tes/*/kumpulkan', ['POST'], 'assessment.submitted', 'Tes dikumpulkan', self::OPERATIONS, [], null, null],
            ['sesi/*/tugas/*', ['POST'], 'task.submitted', 'Tugas sesi diunggah', self::LEARNING, [], null, null],
            ['tugas/*', ['POST'], 'task.submitted', 'Tugas diunggah', self::LEARNING, [], null, null],
            ['survei/*', ['POST'], 'survey.submitted', 'Survei diisi', self::OPERATIONS, [], null, null],

            // Presensi
            ['sesi/*/presensi/bulk', ['PATCH'], 'attendance.bulk_validated', 'Validasi presensi massal disimpan', self::LEARNING, [], null, null],
            ['sesi/*/presensi/manual', ['POST'], 'attendance.manual_corrected', 'Koreksi presensi manual disimpan', self::LEARNING, [], null, null],
            ['sesi/*/presensi/*', ['PATCH'], 'attendance.validated', 'Presensi peserta divalidasi', self::LEARNING, ['route.record'], 'Presensi Anda telah divalidasi', fn () => 'Presensi Anda telah divalidasi oleh '.$actor->name.'.'],
            ['sesi/*/presensi', ['POST'], 'attendance.scanned', 'Presensi peserta dicatat', self::LEARNING, [], null, null],

            // Keuangan
            ['kegiatan/*/keuangan/usulan/*/cek-komitmen', ['POST'], 'finance.commitment_checked', 'Komitmen pagu diperiksa', self::FINANCE_AND_LEADERSHIP, [], null, null],
            ['kegiatan/*/keuangan/penerima/*/verifikasi', ['PATCH'], 'finance.profile_verified', 'Data penerima pembayaran diverifikasi', self::FINANCE, [], null, null],
            ['kegiatan/*/keuangan/penerima/*', ['POST'], 'finance.profile_saved', 'Data penerima pembayaran disimpan', self::FINANCE, [], null, null],
            ['kegiatan/*/keuangan/pagu/*/kunci', ['POST'], 'finance.budget_locked', 'Pagu anggaran dikunci', self::FINANCE_AND_LEADERSHIP, [], null, null],
            ['kegiatan/*/keuangan/pagu', ['POST'], 'finance.budget_set', 'Pagu kegiatan ditetapkan', self::FINANCE_AND_LEADERSHIP, [], null, null],
            ['kegiatan/*/keuangan/klaim/*/bukti/*/verifikasi', ['PATCH'], 'finance.claim_receipt_verified', 'Bukti klaim diverifikasi', self::FINANCE, [], null, null],
            ['kegiatan/*/keuangan/klaim/*', ['PATCH'], 'finance.claim_updated', 'Status klaim keuangan diperbarui', self::FINANCE, [], null, null],
            ['kegiatan/*/keuangan/klaim/*/bukti-bayar', ['POST'], 'finance.claim_payment_proof', 'Bukti pembayaran klaim disimpan', self::FINANCE_AND_LEADERSHIP, [], null, null],
            ['kegiatan/*/keuangan/nominatif/*/bukti-bayar', ['POST'], 'finance.nominative_payment_proof', 'Bukti pembayaran nominatif disimpan', self::FINANCE_AND_LEADERSHIP, [], null, null],
            ['kegiatan/*/keuangan/klaim', ['POST'], 'finance.claim_submitted', 'Klaim keuangan diajukan', self::FINANCE, [], null, null],

            // Kelulusan & sertifikat
            ['kegiatan/*/kelulusan/massal', ['POST'], 'graduation.bulk_decided', 'Kelulusan massal ditetapkan', array_merge(self::LEADERSHIP, self::OPERATIONS), [], null, null],
            ['kegiatan/*/kelulusan/finalisasi', ['POST'], 'graduation.finalized', 'Hasil kelulusan difinalisasi', array_merge(self::LEADERSHIP, self::OPERATIONS, self::FINANCE), [], null, null],
            ['kegiatan/*/kelulusan/buka-kembali', ['POST'], 'graduation.reopened', 'Hasil kelulusan dibuka kembali', array_merge(self::LEADERSHIP, self::OPERATIONS, self::FINANCE), [], null, null],
            ['kegiatan/*/kelulusan/teruskan-keuangan', ['POST'], 'graduation.forwarded_to_finance', 'Hasil kelulusan diteruskan ke keuangan', array_merge(self::LEADERSHIP, self::OPERATIONS, self::FINANCE), [], null, null],
            ['kegiatan/*/sertifikat/ajukan', ['POST'], 'certificate.submitted', 'Pengajuan sertifikat dibuat', array_merge(self::LEADERSHIP, self::OPERATIONS), [], null, null],
            ['kegiatan/*/kelulusan/*', ['POST'], 'graduation.decided', 'Keputusan kelulusan peserta disimpan', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.application'], 'Keputusan kelulusan Anda telah ditetapkan', fn () => 'Keputusan kelulusan Anda telah ditetapkan oleh '.$actor->name.'.'],
            ['kegiatan/*/status', ['PATCH'], 'activity.status_changed', 'Status kegiatan diubah', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.activity'], 'Status kegiatan Anda diubah', fn () => 'Status kegiatan Anda diubah oleh '.$actor->name.'.'],

            // Dokumen resmi & TTE
            ['kegiatan/*/sertifikat/*/buat-ulang', ['POST'], 'certificate.regenerated', 'Sertifikat dibuat ulang', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.document'], 'Sertifikat Anda sedang dibuat ulang', fn () => 'Sertifikat Anda sedang dibuat ulang oleh '.$actor->name.'.'],
            ['kegiatan/*/sertifikat/*/terbitkan-ulang', ['POST'], 'certificate.reissued', 'Sertifikat diterbitkan ulang', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.document'], 'Sertifikat Anda diterbitkan ulang', fn () => 'Sertifikat Anda diterbitkan ulang oleh '.$actor->name.'.'],
            ['sertifikat/*/terbitkan', ['POST'], 'certificate.issued', 'Sertifikat diterbitkan', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.application'], 'Sertifikat Anda telah diterbitkan', fn () => 'Sertifikat Anda telah diterbitkan oleh '.$actor->name.'.'],
            ['sertifikat/*/tandatangani', ['PATCH'], 'certificate.signed', 'Sertifikat ditandatangani', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.document'], 'Sertifikat Anda telah ditandatangani', fn () => 'Sertifikat Anda telah ditandatangani oleh '.$actor->name.'.'],
            ['sertifikat/*/cabut', ['PATCH'], 'certificate.revoked', 'Sertifikat dicabut', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.document'], 'Sertifikat Anda telah dicabut', fn () => 'Sertifikat Anda telah dicabut oleh '.$actor->name.'.'],
            ['kegiatan/*/surat', ['POST'], 'document.created', 'Dokumen resmi dibuat', array_merge(self::LEADERSHIP, self::OPERATIONS), [], null, null],
            ['surat/*/ajukan-tte', ['POST'], 'document.submitted_for_tte', 'Dokumen resmi diajukan ke TTE', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.document'], 'Dokumen resmi Anda diajukan ke TTE', fn () => 'Dokumen resmi Anda diajukan ke TTE oleh '.$actor->name.'.'],
            ['tte/batch', ['POST'], 'document.batch_signed', 'TTE massal diproses', array_merge(self::LEADERSHIP, self::OPERATIONS), [], null, null],
            ['tte/manual-zip', ['POST'], 'document.manual_signed', 'Dokumen ditandatangani manual', array_merge(self::LEADERSHIP, self::OPERATIONS), [], null, null],
            ['tte/*/tandatangani', ['POST'], 'document.signed', 'Dokumen resmi ditandatangani', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.document'], 'Dokumen resmi Anda telah ditandatangani', fn () => 'Dokumen resmi Anda telah ditandatangani oleh '.$actor->name.'.'],
            ['kegiatan/*/dokumen', ['POST'], 'activity_document.uploaded', 'Dokumen kegiatan diunggah', self::OPERATIONS, [], null, null],
            ['kegiatan/*/dokumen/*', ['DELETE'], 'activity_document.deleted', 'Dokumen kegiatan dihapus', self::OPERATIONS, [], null, null],
            ['kegiatan/*/logistik', ['POST'], 'activity_logistic.created', 'Kebutuhan logistik ditambahkan', self::OPERATIONS, [], null, null],
            ['kegiatan/*/logistik/*/siap', ['PATCH'], 'activity_logistic.ready', 'Kesiapan logistik diperbarui', self::OPERATIONS, [], null, null],
            ['kegiatan/*/logistik/*', ['DELETE'], 'activity_logistic.deleted', 'Kebutuhan logistik dihapus', self::OPERATIONS, [], null, null],
            ['kegiatan/*/dokumen/*/tinjauan', ['POST'], 'activity_document.reviewed', 'Dokumen kegiatan ditinjau', self::OPERATIONS, [], null, null],
            ['kegiatan/*/rab', ['POST'], 'activity_rab.created', 'Rincian RAB ditambahkan', self::OPERATIONS, [], null, null],
            ['kegiatan/*/rab/*', ['DELETE'], 'activity_rab.deleted', 'Rincian RAB dihapus', self::OPERATIONS, [], null, null],
            ['kegiatan/*/notula/*/sahkan', ['POST'], 'activity_minute.signed', 'Notula/berita acara disahkan', self::OPERATIONS, [], null, null],
            ['kegiatan/*/notula', ['POST'], 'activity_minute.created', 'Notula/berita acara ditambahkan', self::OPERATIONS, [], null, null],
            ['kegiatan/*/notula/*', ['DELETE'], 'activity_minute.deleted', 'Notula/berita acara dihapus', self::OPERATIONS, [], null, null],
            ['kegiatan/*/sesi/*/hadir', ['POST'], 'session_attendee.created', 'Kehadiran panitia/narasumber dicatat', self::OPERATIONS, [], null, null],
            ['kegiatan/*/hadir/*', ['DELETE'], 'session_attendee.deleted', 'Kehadiran panitia/narasumber dihapus', self::OPERATIONS, [], null, null],
            ['kegiatan/*/laporan-akhir/ajukan', ['POST'], 'activity.final_report_submitted', 'Laporan akhir kegiatan diajukan', array_merge(self::LEADERSHIP, self::OPERATIONS, ['arsiparis']), [], null, null],
            ['kegiatan/*/laporan-akhir/sahkan', ['POST'], 'activity.final_report_approved', 'Laporan akhir kegiatan disahkan', array_merge(self::LEADERSHIP, self::OPERATIONS, ['arsiparis']), [], null, null],
            ['kegiatan/*/spj/sahkan', ['POST'], 'activity.spj_approved', 'Dokumen SPJ disahkan', array_merge(self::LEADERSHIP, self::FINANCE), [], null, null],
            ['surat/*/registrasi-sinde', ['POST'], 'document.sinde_registered', 'Dokumen resmi diregistrasikan ke SINDE', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.document'], 'Dokumen resmi Anda telah diregistrasikan ke SINDE', fn () => 'Dokumen resmi Anda diregistrasikan ke SINDE oleh '.$actor->name.'.'],
            ['kegiatan/*/laporan-akhir/unggah', ['POST'], 'activity.final_report_uploaded', 'Draf laporan akhir diunggah', array_merge(self::LEADERSHIP, self::OPERATIONS, ['arsiparis']), [], null, null],
            ['fasilitator/pembayaran', ['POST'], 'finance.profile_saved', 'Data penerima honorarium disimpan', self::FINANCE, [], null, null],
            ['surat/*/tinjauan', ['POST'], 'document.reviewed', 'Dokumen resmi ditinjau', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.document'], 'Dokumen resmi Anda ditinjau', fn () => 'Dokumen resmi Anda ditinjau oleh '.$actor->name.'.'],
            ['surat/*/paraf', ['POST'], 'document.parafed', 'Dokumen resmi diparaf', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.document'], 'Dokumen resmi Anda diparaf', fn () => 'Dokumen resmi Anda diparaf oleh '.$actor->name.'.'],
            ['surat/*/distribusi', ['POST'], 'document.distributed', 'Dokumen resmi didistribusikan', array_merge(self::LEADERSHIP, self::OPERATIONS), ['route.document'], 'Dokumen resmi Anda telah didistribusikan', fn () => 'Dokumen resmi Anda didistribusikan oleh '.$actor->name.'.'],
            ['arsip/*/verifikasi', ['POST'], 'archive_bundle.verified', 'Bundel arsip diverifikasi', array_merge(self::LEADERSHIP, self::OPERATIONS, ['arsiparis']), [], null, null],

            // Akun & preferensi
            ['settings/profile', ['PATCH'], 'profile.updated', 'Profil diperbarui', [], [], null, null],
            ['settings/password', ['PUT'], 'account.password_changed', 'Kata sandi diperbarui', [], [], null, null],
            ['ganti-kata-sandi', ['PUT'], 'account.password_changed', 'Kata sandi diperbarui', [], [], null, null],
            ['pilih-peran', ['POST'], 'role.switched', 'Peran aktif diganti', [], [], null, null],
            ['cek-gtk', ['POST'], 'gtk.checked', 'Pemeriksaan GTK dilakukan', [], [], null, null],
        ];

        foreach ($rules as [$pattern, $methods, $type, $title, $roles, $targetSpecs, $targetTitle, $targetBody]) {
            if (! Str::is($pattern, $uri) || ! in_array($method, $methods, true)) {
                continue;
            }

            $resolvedTitle = $title instanceof \Closure ? (string) $title() : (string) $title;
            $resolvedTargetTitle = $targetTitle instanceof \Closure ? (string) $targetTitle() : $targetTitle;
            $resolvedTargetBody = $targetBody instanceof \Closure ? (string) $targetBody() : $targetBody;
            $actorSubjects = $type === 'survey.submitted'
                ? 'Tanggapan survei anonim telah tersimpan.'
                : ($type === 'role.switched' ? 'Peran aktif Anda telah diganti.' : 'Aksi dilakukan oleh '.$actor->name.'.');

            return [
                'type' => 'alert.'.$type,
                'title' => $resolvedTitle,
                'body' => $actorSubjects,
                'roles' => array_values(array_unique($roles)),
                'targets' => self::targetIds($request, $targetSpecs),
                'target_title' => $resolvedTargetTitle,
                'target_body' => $resolvedTargetBody,
                'activity_id' => self::activityId($request),
            ];
        }

        // Fallback: aksi lain yang belum dipetakan tetap memberi alert ke pelaku.
        return [
            'type' => 'alert.action_performed',
            'title' => 'Aksi berhasil dilakukan',
            'body' => 'Aksi pada '.str_replace(['-', '/'], ' ', $uri).' berhasil diproses.',
            'roles' => [],
            'targets' => [],
            'target_title' => null,
            'target_body' => null,
            'activity_id' => self::activityId($request),
        ];
    }

    private static function excluded(string $uri, string $method): bool
    {
        if (! in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return true;
        }

        $excludedPrefixes = [
            'login',
            'logout',
            'register',
            'forgot-password',
            'reset-password',
            'user/',
            'passkeys/',
            'two-factor',
            'email/',
            'verifikasi-otp',
            'cek-sertifikat',
            'notifikasi/',
            'storage/',
        ];

        foreach ($excludedPrefixes as $prefix) {
            if ($uri === $prefix || str_starts_with($uri, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $specs
     * @return array<int, int|string>
     */
    private static function targetIds(Request $request, array $specs): array
    {
        $ids = [];

        foreach ($specs as $spec) {
            $ids = array_merge($ids, match ($spec) {
                'route.user' => array_filter([self::routeId($request, 'user')]),
                'route.application' => array_filter([self::applicationUserId($request, 'application')]),
                'route.report' => array_filter([self::reportUserId($request)]),
                'route.document' => array_filter([self::documentUserId($request)]),
                'route.activity' => array_filter([self::activityCreatorId($request)]),
                'route.record' => array_filter([self::routeId($request, 'record') ? AttendanceRecord::query()->whereKey(self::routeId($request, 'record'))->value('user_id') : null]),
                'request.user_id' => array_filter([$request->input('user_id')]),
                'request.delegate_user_id' => array_filter([$request->input('delegate_user_id')]),
                'request.application_id' => array_filter([self::applicationUserIdFromId($request->input('application_id'))]),
                'request.withdrawn_application_id' => array_filter([self::applicationUserIdFromId($request->input('withdrawn_application_id'))]),
                'request.replacement_application_id' => array_filter([self::applicationUserIdFromId($request->input('replacement_application_id'))]),
                default => [],
            });
        }

        return array_values(array_unique(array_map(static fn ($id) => is_int($id) ? $id : (string) $id, $ids)));
    }

    private static function routeId(Request $request, string $key): int|string|null
    {
        $value = $request->route($key);

        if (is_object($value) && isset($value->id)) {
            return $value->id;
        }

        return is_scalar($value) && $value !== '' ? $value : null;
    }

    private static function routeModel(Request $request, string $key): mixed
    {
        $value = $request->route($key);

        return is_object($value) ? $value : null;
    }

    private static function applicationUserId(Request $request, string $key): int|string|null
    {
        $model = self::routeModel($request, $key);

        if ($model instanceof Application) {
            return $model->user_id;
        }

        return self::applicationUserIdFromId(self::routeId($request, $key));
    }

    private static function applicationUserIdFromId(int|string|null $id): int|string|null
    {
        if (! $id) {
            return null;
        }

        return Application::query()->whereKey($id)->value('user_id') ?: null;
    }

    private static function reportUserId(Request $request): int|string|null
    {
        $model = self::routeModel($request, 'report');

        if ($model instanceof EvaluationTask) {
            return $model->user_id;
        }

        $id = self::routeId($request, 'report');

        return $id ? (EvaluationTask::query()->whereKey($id)->value('user_id') ?: null) : null;
    }

    private static function documentUserId(Request $request): int|string|null
    {
        $model = self::routeModel($request, 'document');

        if (! $model instanceof TteDocument) {
            $id = self::routeId($request, 'document');
            $model = $id ? TteDocument::query()->find($id) : null;
        }

        if (! $model instanceof TteDocument) {
            return null;
        }

        $userId = $model->user_id;
        if (! $userId && $model->application_id) {
            $userId = Application::query()->whereKey($model->application_id)->value('user_id');
        }

        return $userId ?: null;
    }

    private static function activityCreatorId(Request $request): ?string
    {
        $model = self::routeModel($request, 'activity');

        if (! $model instanceof Activity) {
            $id = self::routeId($request, 'activity');
            $model = $id ? Activity::query()->find($id) : null;
        }

        return $model instanceof Activity && $model->created_by ? (string) $model->created_by : null;
    }

    private static function activityId(Request $request): ?int
    {
        foreach (['activity', 'application', 'report', 'session', 'document', 'assessment', 'class'] as $key) {
            $model = self::routeModel($request, $key);

            if ($model instanceof Activity) {
                return (int) $model->id;
            }

            if ($model instanceof Application || $model instanceof EvaluationTask || $model instanceof ClassSession || $model instanceof TteDocument || $model instanceof Assessment) {
                return $model->activity_id ? (int) $model->activity_id : null;
            }

            $id = self::routeId($request, $key);
            if ($id && is_numeric($id)) {
                $id = (int) $id;
                $activityId = match ($key) {
                    'activity' => $id,
                    'application' => Application::query()->whereKey($id)->value('activity_id'),
                    'report' => EvaluationTask::query()->whereKey($id)->value('activity_id'),
                    'session' => ClassSession::query()->whereKey($id)->value('activity_id'),
                    'document' => TteDocument::query()->whereKey($id)->value('activity_id'),
                    'assessment' => Assessment::query()->whereKey($id)->value('activity_id'),
                    default => null,
                };

                if ($activityId) {
                    return (int) $activityId;
                }
            }
        }

        $requestActivity = $request->input('activity_id');

        return is_numeric($requestActivity) ? (int) $requestActivity : null;
    }
}
