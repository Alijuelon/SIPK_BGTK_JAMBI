<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class SingleActivitySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $admin = User::whereHas('roles', fn ($query) => $query->where('role', 'admin_bgtk'))->firstOrFail();
        $facilitator = User::whereHas('roles', fn ($query) => $query->where('role', 'fasilitator'))->firstOrFail();
        $committee = User::whereHas('roles', fn ($query) => $query->where('role', 'panitia'))->orderBy('email')->get();
        $participants = User::whereHas('roles', fn ($query) => $query->where('role', 'peserta'))->orderBy('email')->get();
        $pimpinan = User::whereHas('roles', fn ($query) => $query->where('role', 'pimpinan'))->orderBy('email')->first();
        $approverId = $pimpinan?->id ?? $committee[0]->id;

        if ($committee->count() < 4 || $participants->count() !== 12) {
            throw new RuntimeException('Seeder membutuhkan 4 akun panitia dan tepat 12 akun peserta.');
        }

        DB::transaction(function () use ($admin, $facilitator, $committee, $participants, $approverId): void {
            DB::table('notifications')->whereNotNull('activity_id')->delete();
            DB::table('task_definitions')->delete();
            Activity::query()->delete();

            $now = now();
            $activity = Activity::create([
                'code' => 'KEG-2026-200',
                'title' => 'Workshop Penguatan Kompetensi Pedagogik GTK',
                'type' => 'Workshop',
                'mode' => 'Hybrid',
                'description' => 'Workshop penguatan kompetensi pedagogik GTK melalui praktik pembelajaran, asesmen, dan tindak lanjut berbasis kebutuhan peserta.',
                'location' => 'Aula BGTK',
                'work_team' => 'Tim Kerja GTK',
                'level' => 'SD',
                'region' => 'Kota Bandung',
                'gtk_type' => 'Guru Kelas',
                'fiscal_year' => (int) $now->format('Y'),
                'starts_at' => $now->copy()->subDays(7)->toDateString(),
                'ends_at' => $now->copy()->addDays(14)->toDateString(),
                'registration_opens_at' => $now->copy()->subDays(30)->toDateString(),
                'registration_closes_at' => $now->copy()->subDays(8)->toDateString(),
                'claim_opens_at' => $now->copy()->subDay(),
                'claim_closes_at' => $now->copy()->addDays(14),
                'quota' => 30,
                'minimum_attendance' => 80,
                'passing_score' => 70,
                'post_test_weight' => 40,
                'task_weight' => 40,
                'status' => 'ongoing',
                'approval_status' => 'approved',
                'submitted_at' => $now->copy()->subDays(32),
                'approved_at' => $now->copy()->subDays(31),
                'approved_by' => $approverId,
                'targets' => [['level' => 'SD', 'region' => 'Kota Bandung', 'gtk_type' => 'Guru Kelas']],
                'requirements' => [['name' => 'Surat Tugas', 'required' => true, 'notes' => 'Surat tugas dari satuan pendidikan.']],
                'required_documents' => ['Surat Tugas', 'KTP'],
                'created_by' => $admin->id,
            ]);

            foreach (['PJ', 'Ketua', 'Anggota', 'Keuangan'] as $index => $position) {
                DB::table('activity_committees')->insert([
                    'activity_id' => $activity->id,
                    'user_id' => $committee[$index]->id,
                    'position' => strtolower($position),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $classes = [];
            foreach (['Kelas A', 'Kelas B'] as $name) {
                $classes[$name] = DB::table('activity_classes')->insertGetId([
                    'activity_id' => $activity->id,
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $applications = [];
            foreach ($participants as $index => $participant) {
                $status = match ($index) {
                    0 => 'passed',
                    1, 2 => 'selected',
                    3 => 'confirmed',
                    11 => 'withdrawn',
                    default => 'active_participant',
                };
                $applicationId = DB::table('applications')->insertGetId([
                    'activity_id' => $activity->id,
                    'user_id' => $participant->id,
                    'status' => $status,
                    'registration_code' => 'REG-'.Str::upper(Str::random(8)),
                    'submitted_at' => $now->copy()->subDays(25),
                    'created_at' => $now->copy()->subDays(26),
                    'updated_at' => $now,
                ]);
                $applications[$participant->id] = $applicationId;
                DB::table('application_profiles')->insert([
                    'application_id' => $applicationId,
                    'name' => $participant->name,
                    'asn_status' => 'ASN',
                    'grade' => 'III/c',
                    'school' => 'SD Negeri '.($index + 1),
                    'level' => 'SD',
                    'region' => 'Kota Bandung',
                    'class_choice' => $index % 2 === 0 ? 'Kelas A' : 'Kelas B',
                    'departure_point' => 'Kota Bandung',
                    'emergency_contact' => '08'.str_pad((string) (100000000 + $index), 9, '0', STR_PAD_LEFT),
                    'account_masked' => '****'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'tax_id_masked' => '************'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $documentId = DB::table('application_documents')->insertGetId([
                    'application_id' => $applicationId,
                    'type' => 'surat_tugas',
                    'path' => "seed/applications/{$applicationId}-surat-tugas.pdf",
                    'mime' => 'application/pdf',
                    'size' => 0,
                    'sha256' => hash('sha256', "sample-application-{$applicationId}"),
                    'status' => $index === 11 ? 'rejected' : 'verified',
                    'verification_status' => $index === 11 ? 'rejected' : 'verified',
                    'review_note' => $index === 11 ? 'Perlu dokumen yang lebih jelas.' : 'Dokumen contoh terverifikasi.',
                    'verified_by' => $committee[1]->id,
                    'verified_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('application_reviews')->insert([
                    'application_id' => $applicationId,
                    'document_id' => $documentId,
                    'reviewer_id' => $committee[1]->id,
                    'status' => $index === 11 ? 'revision_requested' : 'approved',
                    'note' => 'Pemeriksaan data pendaftaran contoh.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('application_revisions')->insert([
                    'application_id' => $applicationId,
                    'document_id' => $documentId,
                    'actor_id' => $committee[1]->id,
                    'note' => 'Catatan pemeriksaan dokumen kegiatan contoh.',
                    'status' => $index === 11 ? 'revision_requested' : 'accepted',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $classId = $classes[$index % 2 === 0 ? 'Kelas A' : 'Kelas B'];
                DB::table('activity_class_members')->insert([
                    'activity_class_id' => $classId,
                    'activity_id' => $activity->id,
                    'application_id' => $applicationId,
                    'user_id' => $participant->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('participant_status_histories')->insert([
                    'application_id' => $applicationId,
                    'from_status' => 'under_review',
                    'to_status' => $status,
                    'actor_id' => $committee[1]->id,
                    'note' => 'Data contoh kegiatan untuk pengujian modul.',
                    'created_at' => $now->copy()->subDays(20),
                    'updated_at' => $now->copy()->subDays(20),
                ]);
            }

            $proposalId = DB::table('selection_proposals')->insertGetId([
                'activity_id' => $activity->id,
                'created_by' => $committee[1]->id,
                'status' => 'approved',
                'note' => 'Daftar seleksi contoh untuk seluruh pendaftar.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach (array_values($applications) as $index => $applicationId) {
                DB::table('selection_items')->insert([
                    'proposal_id' => $proposalId,
                    'application_id' => $applicationId,
                    'list_type' => $index === 11 ? 'waitlisted' : 'selected',
                    'position' => $index + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            DB::table('selection_approval_histories')->insert([
                'proposal_id' => $proposalId,
                'actor_id' => $approverId,
                'action' => 'approved',
                'note' => 'Seleksi disetujui untuk data contoh.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sessions = [];
            foreach ($classes as $className => $classId) {
                foreach ([['Sesi 1', -5], ['Sesi 2', -2], ['Sesi 3', 3]] as [$title, $offset]) {
                    $startsAt = $now->copy()->addDays($offset)->setTime(9, 0);
                    $sessionId = DB::table('class_sessions')->insertGetId([
                        'activity_id' => $activity->id,
                        'activity_class_id' => $classId,
                        'facilitator_id' => $facilitator->id,
                        'title' => "{$className} - {$title}",
                        'starts_at' => $startsAt,
                        'ends_at' => $startsAt->copy()->addHours(3),
                        'total_jp' => 4,
                        'qr_secret_encrypted' => encrypt(Str::random(32)),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $sessions[$className][] = $sessionId;
                    DB::table('session_facilitators')->insert([
                        'class_session_id' => $sessionId,
                        'user_id' => $facilitator->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            foreach ($participants as $index => $participant) {
                if (in_array($index, [1, 2, 11], true)) {
                    continue;
                }
                $className = $index % 2 === 0 ? 'Kelas A' : 'Kelas B';
                foreach ($sessions[$className] as $sessionIndex => $sessionId) {
                    DB::table('class_session_participants')->insert([
                        'class_session_id' => $sessionId,
                        'user_id' => $participant->id,
                        'application_id' => $applications[$participant->id],
                        'status' => $sessionIndex < 2 ? 'active_participant' : 'confirmed',
                        'checked_in_at' => $sessionIndex < 2 ? $now->copy()->addDays($sessionIndex === 0 ? -5 : -2)->setTime(9, 10) : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    DB::table('session_attendees')->insert([
                        'class_session_id' => $sessionId,
                        'user_id' => $participant->id,
                        'attendee_type' => 'peserta',
                        'status' => $sessionIndex < 2 ? 'present' : 'registered',
                        'note' => 'Data presensi contoh.',
                        'recorded_by' => $facilitator->id,
                        'recorded_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    if ($sessionIndex < 2) {
                        $attendanceId = DB::table('attendance_records')->insertGetId([
                            'class_session_id' => $sessionId,
                            'user_id' => $participant->id,
                            'checked_in_at' => $now->copy()->addDays($sessionIndex === 0 ? -5 : -2)->setTime(9, 10),
                            'validated_at' => $now->copy()->addDays($sessionIndex === 0 ? -5 : -2)->setTime(12, 0),
                            'validated_by' => $facilitator->id,
                            'status' => 'present',
                            'validation_status' => 'validated',
                            'source' => 'qr',
                            'method' => 'qr_dynamic',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        DB::table('attendance_audits')->insert([
                            'attendance_record_id' => $attendanceId,
                            'actor_id' => $facilitator->id,
                            'after_values' => json_encode(['status' => 'present', 'validation_status' => 'validated']),
                            'reason' => 'Validasi presensi contoh.',
                            'event' => 'validated',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            foreach ($classes as $className => $classId) {
                foreach ($sessions[$className] as $sessionIndex => $sessionId) {
                    DB::table('learning_materials')->insert([
                        'class_session_id' => $sessionId,
                        'activity_class_id' => $classId,
                        'uploaded_by' => $facilitator->id,
                        'title' => "Materi {$className} Sesi ".($sessionIndex + 1),
                        'material_type' => 'materi',
                        'description' => 'Materi pembelajaran dan praktik untuk sesi ini.',
                        'path' => 'seed/material.pdf',
                        'mime' => 'application/pdf',
                        'size' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $classTaskId = DB::table('class_tasks')->insertGetId([
                        'class_session_id' => $sessionId,
                        'title' => "Refleksi {$className} Sesi ".($sessionIndex + 1),
                        'instructions' => 'Tuliskan refleksi praktik dan unggah berkas PDF.',
                        'due_at' => $now->copy()->addDays($sessionIndex < 2 ? 2 : 6),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    foreach ($participants as $index => $participant) {
                        if ($index % 2 !== ($className === 'Kelas A' ? 0 : 1) || in_array($index, [1, 2, 11], true)) {
                            continue;
                        }
                        $taskEvaluationId = DB::table('evaluations_and_tasks')->insertGetId([
                            'user_id' => $participant->id,
                            'activity_id' => $activity->id,
                            'application_id' => $applications[$participant->id],
                            'activity_class_id' => $classId,
                            'class_session_id' => $sessionId,
                            'task_id' => $classTaskId,
                            'evaluation_type' => 'task',
                            'started_at' => $now->copy()->subDays(1),
                            'submitted_at' => $sessionIndex === 0 ? $now->copy()->subDays(4) : null,
                            'score' => $sessionIndex === 0 ? 88 : null,
                            'feedback' => $sessionIndex === 0 ? 'Contoh jawaban baik; pertajam tindak lanjut.' : null,
                            'status' => $sessionIndex === 0 ? 'graded' : 'in_progress',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        if ($sessionIndex === 0) {
                            DB::table('task_submissions')->insert([
                                'evaluation_id' => $taskEvaluationId,
                                'path' => "seed/tasks/{$taskEvaluationId}-refleksi.pdf",
                                'mime' => 'application/pdf',
                                'size' => 0,
                                'sha256' => hash('sha256', "sample-task-{$taskEvaluationId}"),
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        }
                    }
                }
            }

            foreach ($classes as $className => $classId) {
                DB::table('task_definitions')->insert([
                    'activity_id' => $activity->id,
                    'activity_class_id' => $classId,
                    'created_by' => $facilitator->id,
                    'title' => "Rencana Aksi {$className}",
                    'instructions' => 'Susun rencana aksi dari hasil workshop dan unggah PDF.',
                    'due_at' => $now->copy()->addDays(5),
                    'grading_due_at' => $now->copy()->addDays(9),
                    'allowed_mimes' => json_encode(['pdf', 'doc', 'docx']),
                    'max_size_kb' => 20480,
                    'status' => 'published',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $assessments = [];
            foreach ([['pre_test', 'Pre-test', -6], ['post_test', 'Post-test', 4], ['survey', 'Evaluasi Akhir', 5]] as [$type, $title, $offset]) {
                $assessmentId = DB::table('assessments')->insertGetId([
                    'activity_id' => $activity->id,
                    'type' => $type,
                    'title' => $title,
                    'opens_at' => $now->copy()->addDays($offset)->setTime(8, 0),
                    'closes_at' => $now->copy()->addDays($offset)->setTime(17, 0),
                    'duration_minutes' => 45,
                    'status' => 'published',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('assessment_settings')->insert([
                    'assessment_id' => $assessmentId,
                    'max_attempts' => 1,
                    'duration_minutes' => 45,
                    'opens_at' => $now->copy()->addDays($offset)->setTime(8, 0),
                    'closes_at' => $now->copy()->addDays($offset)->setTime(17, 0),
                    'show_explanations' => true,
                    'auto_submit' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $assessments[$type] = $assessmentId;
                foreach ([['multiple_choice', 'Strategi pembelajaran mana yang paling sesuai dengan kebutuhan peserta didik?', 'B', 1], ['true_false', 'Asesmen formatif digunakan untuk memberi umpan balik selama proses belajar.', 'true', 2]] as [$questionType, $prompt, $answerKey, $position]) {
                    $questionId = DB::table('assessment_questions')->insertGetId([
                        'assessment_id' => $assessmentId,
                        'type' => $questionType,
                        'prompt' => $prompt,
                        'options' => $questionType === 'multiple_choice' ? json_encode(['A' => 'Ceramah satu arah', 'B' => 'Praktik dan refleksi', 'C' => 'Hafalan materi']) : null,
                        'answer_key' => $answerKey,
                        'weight' => 1,
                        'position' => $position,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    foreach (['A' => 'Pilihan A', 'B' => 'Pilihan B', 'C' => 'Pilihan C'] as $value => $label) {
                        DB::table('question_options')->insert([
                            'question_id' => $questionId,
                            'label' => $label,
                            'value' => $value,
                            'position' => ord($value) - 64,
                            'is_correct' => $value === $answerKey,
                            'explanation' => 'Pilihan contoh untuk latihan asesmen.',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            foreach ($participants as $index => $participant) {
                if (in_array($index, [1, 2, 11], true)) {
                    continue;
                }
                foreach (['pre_test', 'post_test'] as $type) {
                    $evaluationId = DB::table('evaluations_and_tasks')->insertGetId([
                        'user_id' => $participant->id,
                        'activity_id' => $activity->id,
                        'application_id' => $applications[$participant->id],
                        'assessment_id' => $assessments[$type],
                        'evaluation_type' => $type,
                        'started_at' => $now->copy()->subDays($type === 'pre_test' ? 6 : 1),
                        'submitted_at' => $now->copy()->subDays($type === 'pre_test' ? 6 : 1),
                        'score' => $type === 'pre_test' ? 72 : 88,
                        'status' => 'graded',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    foreach (DB::table('assessment_questions')->where('assessment_id', $assessments[$type])->get() as $question) {
                        DB::table('evaluation_answers')->insert([
                            'evaluation_id' => $evaluationId,
                            'question_id' => $question->id,
                            'answer' => $question->answer_key,
                            'score' => 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
                DB::table('survey_completions')->insert([
                    'assessment_id' => $assessments['survey'],
                    'activity_id' => $activity->id,
                    'user_id' => $participant->id,
                    'completed_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                foreach (DB::table('assessment_questions')->where('assessment_id', $assessments['survey'])->get() as $question) {
                    DB::table('survey_responses')->insert([
                        'assessment_id' => $assessments['survey'],
                        'activity_id' => $activity->id,
                        'question_id' => $question->id,
                        'answer' => 'Latihan dan refleksi membantu penerapan materi.',
                        'scale_value' => 4,
                        'comment' => 'Data respons contoh.',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
                $rtlEvaluationId = DB::table('evaluations_and_tasks')->insertGetId([
                    'user_id' => $participant->id,
                    'activity_id' => $activity->id,
                    'application_id' => $applications[$participant->id],
                    'activity_class_id' => $classes[$index % 2 === 0 ? 'Kelas A' : 'Kelas B'],
                    'evaluation_type' => 'rtl',
                    'task_type' => 'rtl',
                    'title' => 'Rencana Tindak Lanjut Workshop',
                    'plan_text' => 'Menerapkan asesmen formatif mingguan.',
                    'implementation_text' => $index === 0 ? 'Sudah mencoba asesmen formatif pada kelas.' : null,
                    'result_text' => $index === 0 ? 'Partisipasi diskusi meningkat.' : null,
                    'started_at' => $now->copy()->subDays(1),
                    'submitted_at' => $index === 0 ? $now : null,
                    'status' => $index === 0 ? 'submitted' : 'in_progress',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('rtl_reports')->insert([
                    'application_id' => $applications[$participant->id],
                    'reviewer_id' => $committee[1]->id,
                    'report' => $index === 0 ? 'Penerapan asesmen formatif pada pembelajaran.' : null,
                    'score' => $index === 0 ? 85 : null,
                    'feedback' => $index === 0 ? 'Lanjutkan dan dokumentasikan hasil.' : null,
                    'status' => $index === 0 ? 'reviewed' : 'draft',
                    'due_at' => $now->copy()->addDays(14),
                    'submitted_at' => $index === 0 ? $now : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('rtl_attachments')->insert([
                    'evaluation_id' => $rtlEvaluationId,
                    'original_name' => 'rencana-tindak-lanjut.pdf',
                    'path' => "seed/rtl/{$rtlEvaluationId}-rtl.pdf",
                    'mime' => 'application/pdf',
                    'size' => 0,
                    'sha256' => hash('sha256', "sample-rtl-{$rtlEvaluationId}"),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('rtl_reminders')->insert([
                    'evaluation_id' => $rtlEvaluationId,
                    'reminder_type' => 'due_soon',
                    'sent_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('attendance_confirmations')->insert([
                    'application_id' => $applications[$participant->id],
                    'decision' => $index === 11 ? 'withdrawn' : 'confirmed',
                    'withdrawal_reason' => $index === 11 ? 'Data contoh pengunduran diri.' : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($participants as $index => $participant) {
                $applicationId = $applications[$participant->id];
                if (in_array($index, [1, 2, 11], true)) {
                    continue;
                }
                DB::table('financial_claims')->insert([
                    'activity_id' => $activity->id,
                    'user_id' => $participant->id,
                    'amount' => 350000,
                    'gross_amount' => 350000,
                    'tax_amount' => 0,
                    'net_amount' => 350000,
                    'status' => $index === 0 ? 'verified' : 'submitted',
                    'note' => 'Klaim perjalanan kegiatan contoh.',
                    'routes' => json_encode([['from' => 'Sekolah', 'to' => 'Aula BGTK', 'amount' => 350000]]),
                    'created_at' => $now->copy()->subDay(),
                    'updated_at' => $now,
                ]);
                $claimId = DB::table('financial_claims')->orderByDesc('id')->value('id');
                DB::table('financial_claim_receipts')->insert([
                    'claim_id' => $claimId,
                    'route_index' => 0,
                    'route_from' => 'Sekolah',
                    'route_to' => 'Aula BGTK',
                    'amount' => 350000,
                    'path' => "seed/claims/{$claimId}-receipt.pdf",
                    'original_name' => 'bukti-klaim-contoh.pdf',
                    'mime' => 'application/pdf',
                    'size' => 0,
                    'verification_status' => $index === 0 ? 'verified' : 'pending',
                    'verified_by' => $index === 0 ? $committee[3]->id : null,
                    'verified_at' => $index === 0 ? $now : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('financial_claim_histories')->insert([
                    'claim_id' => $claimId,
                    'actor_id' => $committee[3]->id,
                    'from_status' => 'draft',
                    'to_status' => $index === 0 ? 'verified' : 'submitted',
                    'note' => 'Riwayat klaim data contoh.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                    DB::table('certificates')->insert([
                        'activity_id' => $activity->id,
                        'application_id' => $applicationId,
                        'number' => 'CERT-KEG-2026-200-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT),
                        'status' => $index === 0 ? 'issued' : 'draft',
                        'verification_token' => Str::lower(Str::random(48)),
                        'issued_at' => $index === 0 ? $now : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    if ($index === 0) {
                    DB::table('graduation_results')->insert([
                        'activity_id' => $activity->id,
                        'application_id' => $applicationId,
                        'attendance_pct' => 100,
                        'post_test_score' => 88,
                        'task_average' => 90,
                        'post_test_weight' => 40,
                        'task_weight' => 40,
                        'final_score' => 89,
                        'result' => 'passed',
                        'decided_by' => $committee[1]->id,
                        'decided_at' => $now,
                        'pre_test_score' => 72,
                        'pre_test_weight' => 20,
                        'system_recommendation' => 'passed',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $code = Str::upper(Str::random(32));
                    DB::table('tte_documents')->insert([
                        'activity_id' => $activity->id,
                        'application_id' => $applicationId,
                        'user_id' => $participant->id,
                        'recipient_type' => 'peserta',
                        'source_type' => 'application',
                        'source_id' => $applicationId,
                        'doc_type' => 'sertifikat',
                        'document_number' => 'SERT-KEG-2026-200-001',
                        'verification_code' => $code,
                        'verification_url' => url('/sertifikat/verifikasi/'.$code),
                        'tte_status' => 'signed',
                        'review_status' => 'approved',
                        'render_status' => 'rendered',
                        'signed_by' => $approverId,
                        'signed_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    DB::table('outgoing_mail_registers')->insert([
                        'activity_id' => $activity->id,
                        'tte_document_id' => DB::table('tte_documents')->orderByDesc('id')->value('id'),
                        'doc_type' => 'sertifikat',
                        'year' => (int) $now->format('Y'),
                        'sequence' => (int) DB::table('outgoing_mail_registers')->where('year', $now->year)->where('doc_type', 'sertifikat')->max('sequence') + 1,
                        'number' => 'SURAT-KEG-2026-'.str_pad((string) ((int) DB::table('outgoing_mail_registers')->where('year', $now->year)->where('doc_type', 'sertifikat')->max('sequence') + 1), 3, '0', STR_PAD_LEFT),
                        'classification_code' => '421.3',
                        'subject' => 'Penyampaian sertifikat workshop GTK',
                        'recipient' => $participant->name,
                        'registered_by' => $committee[2]->id,
                        'registered_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            DB::table('activity_score_settings')->insert([
                'activity_id' => $activity->id,
                'pre_test_weight' => 20,
                'post_test_weight' => 40,
                'task_weight' => 40,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('budget_lines')->insert([
                'activity_id' => $activity->id,
                'account_code' => '521219',
                'description' => 'Dukungan kegiatan workshop GTK',
                'account_name' => 'Belanja kegiatan',
                'component_type' => 'umum',
                'ceiling' => 25000000,
                'committed' => 4200000,
                'realized' => 350000,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $budgetLineId = DB::table('budget_lines')->orderByDesc('id')->value('id');
            DB::table('budget_commitments')->insert([
                'activity_id' => $activity->id,
                'budget_line_id' => $budgetLineId,
                'selection_proposal_id' => $proposalId,
                'component_type' => 'umum',
                'amount' => 4200000,
                'status' => 'committed',
                'note' => 'Komitmen anggaran contoh.',
                'committed_by' => $committee[3]->id,
                'committed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $nominativeListId = DB::table('nominative_lists')->insertGetId([
                'activity_id' => $activity->id,
                'budget_line_id' => $budgetLineId,
                'status' => 'verified',
                'total_gross' => 3150000,
                'total_tax' => 0,
                'total_net' => 3150000,
                'note' => 'Daftar nominatif contoh.',
                'created_by' => $committee[3]->id,
                'verified_by' => $committee[0]->id,
                'verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($participants as $index => $participant) {
                if (in_array($index, [1, 2, 11], true)) {
                    continue;
                }
                DB::table('nominative_items')->insert([
                    'list_id' => $nominativeListId,
                    'user_id' => $participant->id,
                    'application_id' => $applications[$participant->id],
                    'recipient_type' => 'peserta',
                    'name' => $participant->name,
                    'components' => json_encode(['transport' => 350000]),
                    'gross_amount' => 350000,
                    'tax_amount' => 0,
                    'net_amount' => 350000,
                    'status' => $index === 0 ? 'paid' : 'unpaid',
                    'paid_at' => $index === 0 ? $now : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            DB::table('activity_rab_items')->insert([
                'activity_id' => $activity->id,
                'description' => 'Konsumsi peserta workshop',
                'volume' => 12,
                'unit' => 'paket',
                'unit_price' => 75000,
                'total' => 900000,
                'created_by' => $admin->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('activity_logistics')->insert([
                'activity_id' => $activity->id,
                'category' => 'ruangan',
                'item_name' => 'Aula BGTK',
                'quantity' => 1,
                'unit' => 'ruang',
                'notes' => 'Ruang utama kegiatan.',
                'created_by' => $admin->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach (['kak' => 'Kerangka Acuan Kerja', 'tor' => 'Term of Reference'] as $category => $title) {
                DB::table('activity_documents')->insert([
                    'activity_id' => $activity->id,
                    'category' => $category,
                    'title' => $title,
                    'notes' => 'Dokumen data contoh kegiatan.',
                    'path' => 'seed/'.$category.'.pdf',
                    'original_name' => $category.'.pdf',
                    'mime' => 'application/pdf',
                    'size' => 0,
                    'uploaded_by' => $admin->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            DB::table('activity_minutes')->insert([
                'activity_id' => $activity->id,
                'class_session_id' => $sessions['Kelas A'][0],
                'type' => 'notula',
                'title' => 'Notula pembukaan workshop',
                'content' => 'Pembukaan, penyampaian tujuan, dan kesepakatan belajar peserta.',
                'created_by' => $committee[2]->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('archive_bundles')->insert([
                'activity_id' => $activity->id,
                'created_by' => $admin->id,
                'sinde_reference' => 'SINDE/'.$activity->code,
                'document_number' => 'ARS/'.$activity->code,
                'classification_code' => '421.3',
                'archive_number' => 'ARS/'.$activity->code.'/'.now()->year,
                'verification_status' => 'verified',
                'verified_by' => $admin->id,
                'verified_at' => $now,
                'verification_note' => 'Arsip contoh untuk pengujian.',
                'file_path' => 'seed/archive/activity-bundle.zip',
                'checksum' => hash('sha256', 'sample-archive-'.$activity->id),
                'manifest' => json_encode(['dokumen' => 2, 'notula' => 1, 'sertifikat' => 1]),
                'archived_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($classes as $classId) {
                DB::table('facilitator_recap_submissions')->insert([
                    'activity_id' => $activity->id,
                    'activity_class_id' => $classId,
                    'user_id' => $facilitator->id,
                    'submitted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }
}
