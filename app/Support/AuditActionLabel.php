<?php

namespace App\Support;

class AuditActionLabel
{
    /**
     * Satu peta aksi audit mentah -> kalimat Indonesia.
     *
     * @var array<string, string>
     */
    public const MAP = [
        'activity.submitted' => 'Mengajukan kegiatan untuk persetujuan',
        'activity.approved' => 'Menyetujui kegiatan',
        'activity.returned' => 'Mengembalikan kegiatan untuk perbaikan',
        'activity.status_changed' => 'Mengubah status kegiatan',
        'activity.created' => 'Membuat kegiatan',
        'activity.updated' => 'Memperbarui kegiatan',
        'activity.deleted' => 'Menghapus kegiatan',
        'activity_score_settings.updated' => 'Memperbarui pengaturan bobot nilai',
        'activity_document.uploaded' => 'Mengunggah dokumen kegiatan',
        'activity_document.deleted' => 'Menghapus dokumen kegiatan',
        'activity_document.downloaded' => 'Mengunduh dokumen kegiatan',
        'activity_logistic.created' => 'Menambah kebutuhan logistik',
        'activity_logistic.deleted' => 'Menghapus kebutuhan logistik',
        'assessment_question.created' => 'Menambah butir soal',
        'assessment_question.updated' => 'Memperbarui butir soal',
        'assessment_question.deleted' => 'Menghapus butir soal',
        'assessment_question.duplicated' => 'Menggandakan butir soal',
        'application.quota_full_waitlisted' => 'Memasukkan peserta ke daftar cadangan karena kuota penuh',
        'application.status_selected' => 'Menetapkan peserta terpilih',
        'activity_class.created' => 'Menambah kelas pelatihan',
        'activity_class.renamed' => 'Mengubah nama kelas pelatihan',
        'activity_class.deleted' => 'Menghapus kelas pelatihan',
        'class_member.assigned' => 'Menambahkan peserta ke kelas',
        'class_member.moved' => 'Memindahkan peserta antar kelas',
        'class_member.removed' => 'Mengeluarkan peserta dari kelas',
        'class_session.created' => 'Menambah jadwal sesi',
        'class_session.updated' => 'Mengubah jadwal sesi',
        'class_session.deleted' => 'Menghapus jadwal sesi',
        'application.confirmed' => 'Mengonfirmasi kesediaan peserta',
        'application.withdrawn' => 'Menarik pendaftaran peserta',
        'application.replaced' => 'Mengganti peserta kegiatan',
        'application_document.uploaded' => 'Mengunggah dokumen pendaftaran',
        'application_document.deleted' => 'Menghapus dokumen pendaftaran',
        'application_document.reviewed' => 'Meninjau dokumen pendaftaran',
        'application_document.downloaded' => 'Mengunduh dokumen pendaftaran',
        'application_ktp.downloaded' => 'Mengunduh KTP peserta',
        'attendance.qr_checked_in' => 'Mencatat presensi melalui QR',
        'attendance.validated' => 'Memvalidasi presensi peserta',
        'attendance.bulk_validated' => 'Memvalidasi presensi secara massal',
        'attendance.manual_corrected' => 'Mengoreksi presensi secara manual',
        'auth.password_changed' => 'Mengubah kata sandi',
        'budget_line.updated' => 'Memperbarui pagu anggaran',
        'certificate.signed' => 'Menandatangani sertifikat',
        'certificate.revoked' => 'Mencabut sertifikat',
        'certificate.reissued' => 'Menerbitkan ulang sertifikat',
        'certificate.rerendered' => 'Membuat ulang tampilan sertifikat',
        'certificate.downloaded' => 'Mengunduh sertifikat',
        'certificate.submitted_for_tte' => 'Mengajukan sertifikat untuk TTE',
        'essay_weighted_grade' => 'Menilai jawaban esai berbobot',
        'score_graded' => 'Memberikan nilai',
        'score_change' => 'Mengubah nilai',
        'score_amended' => 'Mengoreksi nilai',
        'essay_score_graded' => 'Memberikan nilai esai',
        'essay_score_amended' => 'Mengoreksi nilai esai',
        'evaluation.score_graded' => 'Memberikan nilai evaluasi',
        'evaluation.score_amended' => 'Mengoreksi nilai evaluasi',
        'evaluation.answer_score_graded' => 'Memberikan nilai jawaban',
        'evaluation.answer_score_amended' => 'Mengoreksi nilai jawaban',
        'finance_receipt.downloaded' => 'Mengunduh bukti keuangan',
        'financial_profile.revealed' => 'Menampilkan data penerima pembayaran',
        'financial_profile.verified' => 'Memverifikasi data penerima pembayaran',
        'gtk_check.performed' => 'Melakukan cek NUPTK/NIK',
        'graduation.decided' => 'Menetapkan kelulusan peserta',
        'graduation.overridden' => 'Mengubah keputusan kelulusan',
        'graduation.bulk_decided' => 'Menetapkan kelulusan secara massal',
        'graduation.finalized' => 'Memfinalisasi hasil kelulusan',
        'graduation.reopened' => 'Membuka kembali hasil kelulusan',
        'panitia.dummy_filled' => 'Mengisi data dummy menu panitia',
        'dummy.filled' => 'Mengisi data dummy',
        'graduation.forwarded_to_finance' => 'Meneruskan hasil kelulusan ke bagian keuangan',
        'graduation.exported' => 'Mengekspor hasil kelulusan',
        'learning_material.uploaded' => 'Mengunggah materi pembelajaran',
        'learning_material.replaced' => 'Mengganti materi pembelajaran',
        'learning_material.deleted' => 'Menghapus materi pembelajaran',
        'learning_material.downloaded' => 'Mengunduh materi pembelajaran',
        'master.created' => 'Menambah data master',
        'master.updated' => 'Memperbarui data master',
        'master.disabled' => 'Menonaktifkan data master',
        'master.deleted' => 'Menghapus data master',
        'super_admin.admin_created' => 'Membuat akun Admin BGTK',
        'super_admin.admin_password_reset' => 'Mengatur ulang kata sandi Admin BGTK',
        'super_admin.admin_toggled' => 'Mengubah status aktif Admin BGTK',
        'super_admin.admin_deleted' => 'Menghapus akun Admin BGTK',
        'super_admin.account_recovered' => 'Memulihkan akses akun',
        'super_admin.security_updated' => 'Memperbarui kebijakan keamanan',
        'super_admin.office_updated' => 'Memperbarui identitas balai',
        'super_admin.integration_saved' => 'Memperbarui konfigurasi integrasi',
        'super_admin.integration_tested' => 'Menguji koneksi integrasi',
        'admin_account.created' => 'Membuat akun operasional',
        'admin_account.roles_updated' => 'Memperbarui peran akun',
        'admin_account.password_reset' => 'Mengatur ulang kata sandi akun',
        'admin_account.toggled' => 'Mengubah status aktif akun',
        'admin_account.deleted' => 'Menghapus akun operasional',
        'audit_logs.exported' => 'Mengekspor catatan audit',
        'audit_logs.purged' => 'Membersihkan catatan audit lama',
        'monitoring.exported' => 'Mengekspor laporan pemantauan',
        'official_document.signed' => 'Menandatangani dokumen resmi',
        'official_document.submitted_for_tte' => 'Mengajukan dokumen resmi untuk TTE',
        'official_document.manual_signed' => 'Menandatangani dokumen resmi secara manual',
        'official_document.manual_batch_signed' => 'Menandatangani dokumen resmi secara massal',
        'official_document.downloaded' => 'Mengunduh dokumen resmi',
        'otp.sent' => 'Mengirim kode OTP',
        'otp.verified' => 'Memverifikasi kode OTP',
        'participant.status_changed' => 'Mengubah status peserta',
        'rtl.submitted' => 'Mengajukan laporan RTL',
        'rtl.graded' => 'Menilai laporan RTL',
        'rtl.grade_changed' => 'Mengubah nilai laporan RTL',
        'rtl.revision_requested' => 'Meminta revisi laporan RTL',
        'rtl.attachment_uploaded' => 'Mengunggah lampiran RTL',
        'rtl.attachment_deleted' => 'Menghapus lampiran RTL',
        'rtl.attachment_downloaded' => 'Mengunduh lampiran RTL',
        'rtl.due_date_updated' => 'Memperbarui tenggat RTL',
        'rtl.exported' => 'Mengekspor laporan RTL',
        'seeder.system_account_created' => 'Membuat akun sistem',
        'selection_proposal.approved' => 'Menyetujui usulan seleksi',
        'selection_proposal.returned' => 'Mengembalikan usulan seleksi',
        'spj.exported' => 'Mengekspor laporan SPJ',
        'survey.submitted' => 'Mengisi survei',
        'task_definition.created' => 'Membuat definisi tugas',
        'task_definition.deleted' => 'Menghapus definisi tugas',
        'task_submission.uploaded' => 'Mengunggah tugas',
        'task_submission.downloaded' => 'Mengunduh tugas',
        'tte.batch_processed' => 'Memproses TTE secara massal',
        'quota.waitlist_promoted' => 'Menaikkan peserta dari cadangan',
        'quota.waitlisted' => 'Memasukkan peserta ke daftar cadangan',
        'quota.replaced' => 'Mengganti peserta',
        'assessment.created' => 'Membuat asesmen',
        'assessment.updated' => 'Memperbarui asesmen',
        'assessment.published' => 'Menerbitkan asesmen',
        'question.created' => 'Menambah butir soal',
        'question.updated' => 'Memperbarui butir soal',
        'question.deleted' => 'Menghapus butir soal',
    ];

    public static function label(string $event): string
    {
        if (isset(self::MAP[$event])) {
            return self::MAP[$event];
        }

        $prefix = explode('.', $event)[0];

        $prefixLabels = [
            'activity' => 'Aktivitas',
            'admin_account' => 'Akun',
            'application' => 'Pendaftaran',
            'attendance' => 'Presensi',
            'audit_logs' => 'Audit',
            'auth' => 'Autentikasi',
            'certificate' => 'Sertifikat',
            'evaluation' => 'Evaluasi',
            'graduation' => 'Kelulusan',
            'master' => 'Data master',
            'monitoring' => 'Pemantauan',
            'rtl' => 'RTL',
            'score' => 'Nilai',
            'super_admin' => 'Super Admin',
            'task' => 'Tugas',
            'tte' => 'TTE',
        ];

        $readable = str_replace(['_', '.'], ' ', $event);

        if ($prefix !== '' && isset($prefixLabels[$prefix])) {
            $rest = trim(str_replace(['_', '.'], ' ', substr($event, strlen($prefix) + 1)));

            return trim($prefixLabels[$prefix].' — '.$rest);
        }

        return ucfirst($readable);
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public static function summarizeDetails(?string $metadataJson): array
    {
        $data = self::decodeJson($metadataJson);
        if ($data === []) {
            return [];
        }

        $ignored = ['user_id', 'id', 'actor_id', 'filters'];
        $items = [];

        foreach ($data as $key => $value) {
            if (in_array((string) $key, $ignored, true) || $value === null || $value === '') {
                continue;
            }

            $formatted = self::formatValue((string) $key, $value);
            if ($formatted === '') {
                continue;
            }

            $items[] = [
                'label' => self::fieldLabel((string) $key),
                'value' => $formatted,
            ];
        }

        return $items;
    }

    /**
     * @return array<int, array{label: string, before: string|null, after: string|null}>
     */
    public static function summarizeChanges(?string $beforeJson, ?string $afterJson): array
    {
        $before = self::decodeJson($beforeJson);
        $after = self::decodeJson($afterJson);
        $keys = array_values(array_unique(array_merge(array_keys($before), array_keys($after))));
        $ignored = ['id', 'created_at', 'updated_at', 'password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'];
        $changes = [];

        foreach ($keys as $key) {
            if (in_array((string) $key, $ignored, true)) {
                continue;
            }

            $hasBefore = array_key_exists($key, $before);
            $hasAfter = array_key_exists($key, $after);
            $beforeVal = $hasBefore ? self::formatValue((string) $key, $before[$key]) : null;
            $afterVal = $hasAfter ? self::formatValue((string) $key, $after[$key]) : null;

            if ($hasBefore && $hasAfter && $beforeVal === $afterVal) {
                continue;
            }

            if (($beforeVal === null || $beforeVal === '') && ($afterVal === null || $afterVal === '')) {
                continue;
            }

            $changes[] = [
                'label' => self::fieldLabel((string) $key),
                'before' => $beforeVal,
                'after' => $afterVal,
            ];
        }

        return $changes;
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeJson(?string $json): array
    {
        if (! is_string($json) || trim($json) === '') {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function fieldLabel(string $key): string
    {
        return match ($key) {
            'name' => 'Nama',
            'email' => 'Email',
            'roles', 'role' => 'Peran',
            'two_factor_roles' => 'Peran wajib 2FA',
            'is_active' => 'Status akun',
            'status' => 'Status',
            'must_change_password' => 'Wajib ganti sandi',
            'enforce_2fa' => 'Wajib 2FA',
            'password_min' => 'Panjang minimal sandi',
            'audit_retention_days' => 'Retensi audit (hari)',
            'session_lifetime_minutes' => 'Durasi sesi (menit)',
            'table' => 'Data master',
            'code' => 'Kode',
            'type' => 'Jenis',
            'npsn' => 'NPSN',
            'nuptk' => 'NUPTK',
            'nip' => 'NIP',
            'valid_from' => 'Berlaku mulai',
            'valid_until' => 'Berlaku sampai',
            'provider' => 'Layanan',
            'manual_mode' => 'Mode manual',
            'credentials_set' => 'Kredensial terpasang',
            'title' => 'Judul',
            'reason' => 'Alasan',
            'note' => 'Catatan',
            'amount' => 'Nominal',
            'ceiling' => 'Pagu',
            'score' => 'Nilai',
            'result' => 'Hasil',
            default => ucfirst(str_replace('_', ' ', $key)),
        };
    }

    private static function formatValue(string $key, mixed $value): string
    {
        if ($value === null) {
            return '-';
        }

        if (is_bool($value)) {
            if ($key === 'is_active') {
                return $value ? 'Aktif' : 'Nonaktif';
            }

            return $value ? 'Ya' : 'Tidak';
        }

        if (is_array($value)) {
            if ($key === 'roles' || $key === 'two_factor_roles') {
                return implode(', ', array_map(fn ($r) => self::roleLabel((string) $r), $value));
            }

            return implode(', ', array_map(fn ($item) => is_scalar($item) ? (string) $item : '', $value));
        }

        $str = (string) $value;

        return match ($key) {
            'table' => match ($str) {
                'regions' => 'Wilayah',
                'education_levels' => 'Jenjang Pendidikan',
                'schools' => 'Sekolah',
                'gtk_profiles' => 'Profil GTK',
                'sbm_rates' => 'Tarif SBM',
                'tax_rules' => 'Aturan Pajak',
                'document_templates' => 'Template Dokumen',
                default => ucfirst(str_replace('_', ' ', $str)),
            },
            'status' => match ($str) {
                'active' => 'Aktif',
                'inactive' => 'Nonaktif',
                'draft' => 'Draf',
                'submitted' => 'Diajukan',
                'approved' => 'Disetujui',
                'returned' => 'Dikembalikan',
                'signed' => 'Ditandatangani',
                'revoked' => 'Dicabut',
                'verified' => 'Terverifikasi',
                'paid' => 'Dibayar',
                default => ucfirst(str_replace('_', ' ', $str)),
            },
            'role' => self::roleLabel($str),
            'provider' => match ($str) {
                'dapodik' => 'Dapodik',
                'ocr' => 'OCR KTP',
                'bsre' => 'BSrE (TTE)',
                'whatsapp' => 'WhatsApp Gateway',
                'email' => 'Email',
                'sinde' => 'SINDE',
                'srikandi' => 'SRIKANDI',
                default => strtoupper($str),
            },
            default => $str,
        };
    }

    private static function roleLabel(string $role): string
    {
        return match ($role) {
            'super_admin' => 'Super Admin',
            'admin_bgtk' => 'Admin BGTK',
            'pimpinan' => 'Pimpinan',
            'panitia' => 'Panitia',
            'fasilitator' => 'Fasilitator',
            'peserta' => 'Peserta',
            'arsiparis' => 'Arsiparis',
            default => ucfirst(str_replace('_', ' ', $role)),
        };
    }
}
