<?php

use App\Models\Activity;
use App\Models\ActivityClass;
use App\Models\ActivityClassMember;
use App\Models\ActivityScoreSetting;
use App\Models\Application;
use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use App\Models\ClassSession;
use App\Models\EvaluationAnswer;
use App\Models\EvaluationTask;
use App\Models\SurveyCompletion;
use App\Models\SurveyResponse;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Services\AssessmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function makeLearningUser(string $role): User
{
    $user = User::factory()->create([
        'is_active' => true,
        'two_factor_confirmed_at' => now(),
    ]);
    $user->roles()->create(['role' => $role]);

    return $user;
}

/**
 * @return array<string, mixed>
 */
function setupLearningScenario(): array
{
    $admin = makeLearningUser('admin_bgtk');
    $ketua = makeLearningUser('panitia');
    $fasilitator = makeLearningUser('fasilitator');
    $otherFacilitator = makeLearningUser('fasilitator');
    $peserta = makeLearningUser('peserta');
    $peserta2 = makeLearningUser('peserta');

    $activity = Activity::factory()->create([
        'created_by' => $admin->id,
        'status' => 'open',
        'approval_status' => 'approved',
        'starts_at' => now()->subDays(2)->toDateString(),
        'ends_at' => now()->addDays(5)->toDateString(),
        'registration_opens_at' => now()->subDays(10)->toDateString(),
        'registration_closes_at' => now()->addDays(1)->toDateString(),
    ]);

    DB::table('activity_committees')->insert([
        'activity_id' => $activity->id,
        'user_id' => $ketua->id,
        'position' => 'ketua',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $class = ActivityClass::create([
        'activity_id' => $activity->id,
        'name' => 'Kelas A',
    ]);

    $session = ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => $class->id,
        'facilitator_id' => $fasilitator->id,
        'title' => 'Sesi Pembelajaran 1',
        'starts_at' => now()->addDay()->setHour(8),
        'ends_at' => now()->addDay()->setHour(10),
        'total_jp' => 2,
        'qr_secret_encrypted' => 'secret-sesi-1',
        'min_attendance_pct' => 80,
    ]);

    foreach ([$peserta, $peserta2] as $user) {
        $application = Application::factory()->create([
            'activity_id' => $activity->id,
            'user_id' => $user->id,
            'status' => 'active_participant',
            'submitted_at' => now(),
        ]);

        ActivityClassMember::create([
            'activity_class_id' => $class->id,
            'activity_id' => $activity->id,
            'application_id' => $application->id,
            'user_id' => $user->id,
        ]);
    }

    return [
        'admin' => $admin,
        'ketua' => $ketua,
        'fasilitator' => $fasilitator,
        'otherFacilitator' => $otherFacilitator,
        'peserta' => $peserta,
        'peserta2' => $peserta2,
        'activity' => $activity,
        'class' => $class,
        'session' => $session,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 */
function createLearningAssessment(
    TestCase $case,
    User $facilitator,
    Activity $activity,
    array $overrides = [],
    string $type = 'pre_test',
): Assessment {
    $case->actingAs($facilitator)->post("/panitia/kegiatan/{$activity->id}/bank-soal", array_merge([
        'type' => $type,
        'title' => ucfirst(str_replace('_', ' ', $type)).' '.Str::random(5),
        'opens_at' => now()->subHour()->toDateTimeString(),
        'closes_at' => now()->addHours(3)->toDateTimeString(),
        'duration_minutes' => 30,
        'max_attempts' => 1,
        'show_explanations' => true,
        'auto_submit' => true,
        'status' => 'published',
    ], $overrides))->assertRedirect();

    return Assessment::query()->latest('id')->firstOrFail();
}

/**
 * @param  array<string, mixed>  $payload
 */
function addLearningQuestion(TestCase $case, User $facilitator, Assessment $assessment, array $payload): AssessmentQuestion
{
    $type = $payload['type'] ?? 'multiple_choice';
    $defaults = [
        'type' => $type,
        'prompt' => 'Pertanyaan '.Str::random(6),
        'allow_multiple' => false,
        'weight' => 10,
        'position' => (int) AssessmentQuestion::where('assessment_id', $assessment->id)->max('position') + 1,
    ];

    if ($type === 'multiple_choice') {
        $defaults['options'] = [
            ['label' => 'Opsi A', 'value' => 'A', 'is_correct' => true],
            ['label' => 'Opsi B', 'value' => 'B', 'is_correct' => false],
        ];
    } elseif ($type === 'essay') {
        $defaults['options'] = [];
    }

    $case->actingAs($facilitator)
        ->post("/panitia/assessment/{$assessment->id}/soal", array_merge($defaults, $payload))
        ->assertRedirect();

    return AssessmentQuestion::query()->latest('id')->firstOrFail();
}

it('memungkinkan fasilitator mengelola bank soal, bobot, duplikat, dan pratinjau tanpa membocorkan kunci', function () {
    $s = setupLearningScenario();
    $ketua = $s['ketua'];
    $fasilitator = $s['fasilitator'];
    $activity = $s['activity'];

    $this->actingAs($fasilitator)->get("/panitia/kegiatan/{$activity->id}/bank-soal")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/BankSoal')
            ->where('canManage', true)
            ->has('assessments', 0));

    // Panitia hanya memantau bank soal.
    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}/bank-soal")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->actingAs($ketua)->post("/panitia/kegiatan/{$activity->id}/bank-soal", [])->assertForbidden();

    $assessment = createLearningAssessment($this, $fasilitator, $activity, ['title' => 'Pre-Test Dasar']);
    expect($assessment->setting()->count())->toBe(1);
    expect(DB::table('audit_logs')->where('event', 'assessment.created')->exists())->toBeTrue();

    $this->actingAs($fasilitator)->post("/panitia/kegiatan/{$activity->id}/bobot-nilai", [
        'pre_test_weight' => 50,
        'post_test_weight' => 40,
        'task_weight' => 30,
    ])->assertStatus(422);

    $this->actingAs($fasilitator)->post("/panitia/kegiatan/{$activity->id}/bobot-nilai", [
        'pre_test_weight' => 20,
        'post_test_weight' => 50,
        'task_weight' => 30,
    ])->assertRedirect();

    $setting = ActivityScoreSetting::where('activity_id', $activity->id)->firstOrFail();
    expect($setting->post_test_weight)->toEqual(50.0);
    expect(DB::table('audit_logs')->where('event', 'activity_score_settings.updated')->exists())->toBeTrue();

    $mcq = addLearningQuestion($this, $fasilitator, $assessment, [
        'prompt' => 'Ibu kota Indonesia?',
        'weight' => 60,
        'options' => [
            ['label' => 'Jakarta', 'value' => 'A', 'is_correct' => true, 'explanation' => 'Benar'],
            ['label' => 'Bandung', 'value' => 'B', 'is_correct' => false],
        ],
    ]);
    expect($mcq->optionsList()->count())->toBe(2);
    expect(json_decode((string) $mcq->answer_key, true))->toBe(['A']);

    $essay = addLearningQuestion($this, $fasilitator, $assessment, [
        'type' => 'essay',
        'prompt' => 'Jelaskan makna pembelajaran mendalam.',
        'weight' => 30,
    ]);

    $scale = addLearningQuestion($this, $fasilitator, $assessment, [
        'type' => 'scale',
        'prompt' => 'Seberapa yakin Anda menerapkannya?',
        'weight' => 10,
    ]);

    $preview = app(AssessmentService::class)->previewData($assessment->fresh());
    expect($preview['questions'])->toHaveCount(3);
    expect($preview['questions']->first()->toArray())->not->toHaveKey('answer_key');
    expect($preview['questions']->first()->optionsList->first()->toArray())->not->toHaveKey('is_correct');

    $this->actingAs($fasilitator)->get("/panitia/assessment/{$assessment->id}/preview")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Assessments/Preview')
            ->has('questions', 3));

    $before = AssessmentQuestion::where('assessment_id', $assessment->id)->count();
    $this->actingAs($fasilitator)->post("/panitia/soal/{$essay->id}/duplikat")->assertRedirect();
    expect(AssessmentQuestion::where('assessment_id', $assessment->id)->count())->toBe($before + 1);

    $this->actingAs($fasilitator)->patch("/panitia/soal/{$scale->id}", [
        'prompt' => 'Seberapa yakin (revisi)?',
        'weight' => 15,
        'position' => $scale->position,
        'allow_multiple' => false,
    ])->assertRedirect();
    expect($scale->fresh()->prompt)->toBe('Seberapa yakin (revisi)?');

    $this->actingAs($fasilitator)->delete("/panitia/soal/{$scale->id}")->assertRedirect();
    expect(AssessmentQuestion::find($scale->id))->toBeNull();
});

it('mengunci soal setelah dijawab dan mengumpulkan attempt dengan penilaian otomatis', function () {
    $s = setupLearningScenario();
    $ketua = $s['ketua'];
    $fasilitator = $s['fasilitator'];
    $peserta = $s['peserta'];
    $activity = $s['activity'];

    $assessment = createLearningAssessment($this, $fasilitator, $activity);
    $mcq = addLearningQuestion($this, $fasilitator, $assessment, [
        'prompt' => 'Ibu kota Indonesia?',
        'weight' => 100,
    ]);

    $this->actingAs($peserta)->get("/tes/{$assessment->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Assessments/Instructions')
            ->where('canStart', true)
            ->where('assessment.question_count', 1));

    $this->actingAs($peserta)->post("/tes/{$assessment->id}/mulai")->assertRedirect();

    $attempt = EvaluationTask::where('user_id', $peserta->id)
        ->where('assessment_id', $assessment->id)
        ->firstOrFail();
    expect($attempt->status)->toBe('in_progress');
    expect($attempt->expires_at)->not->toBeNull();

    $this->actingAs($peserta)->get("/tes/percobaan/{$attempt->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Assessments/Take')
            ->where('attempt.id', $attempt->id)
            ->has('questions', 1)
            ->where('remainingSeconds', fn ($v) => (int) $v > 0));

    $this->actingAs($peserta)->post("/tes/{$attempt->id}/jawaban", [
        'question_id' => $mcq->id,
        'answer' => 'A',
    ])->assertRedirect();

    expect(EvaluationAnswer::where('evaluation_id', $attempt->id)->where('question_id', $mcq->id)->value('answer'))->toBe('A');
    expect($mcq->fresh()->locked_at)->not->toBeNull();

    $this->actingAs($fasilitator)->patch("/panitia/soal/{$mcq->id}", [
        'prompt' => 'Diubah setelah terkunci?',
        'weight' => 100,
        'position' => 1,
        'allow_multiple' => false,
    ])->assertStatus(422);

    $this->actingAs($fasilitator)->delete("/panitia/soal/{$mcq->id}")->assertStatus(422);

    $this->actingAs($peserta)->post("/tes/{$attempt->id}/kumpulkan")->assertRedirect();

    $attempt->refresh();
    expect($attempt->status)->toBe('graded');
    expect($attempt->auto_submitted)->toBeFalse();
    expect((float) $attempt->score)->toBe(100.0);
    expect($mcq->fresh()->locked_at)->not->toBeNull();

    $this->actingAs($peserta)->get("/kegiatan/{$activity->id}/nilai")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/MyScores')
            ->has('attempts', 1)
            ->where('breakdown.pretest', fn ($v) => (float) $v === 100.0));
});

it('menilai uraian melalui antrean fasilitator dan mewajibkan alasan amendemen', function () {
    $s = setupLearningScenario();
    $ketua = $s['ketua'];
    $fasilitator = $s['fasilitator'];
    $other = $s['otherFacilitator'];
    $peserta = $s['peserta'];
    $activity = $s['activity'];

    $assessment = createLearningAssessment($this, $fasilitator, $activity);
    $mcq = addLearningQuestion($this, $fasilitator, $assessment, [
        'prompt' => 'Pilih jawaban benar',
        'weight' => 50,
    ]);
    $essay = addLearningQuestion($this, $fasilitator, $assessment, [
        'type' => 'essay',
        'prompt' => 'Jelaskan konsep pembelajaran mendalam.',
        'weight' => 50,
    ]);

    $this->actingAs($peserta)->post("/tes/{$assessment->id}/mulai")->assertRedirect();
    $attempt = EvaluationTask::where('user_id', $peserta->id)
        ->where('assessment_id', $assessment->id)
        ->firstOrFail();

    $this->actingAs($peserta)->post("/tes/{$attempt->id}/jawaban", [
        'question_id' => $mcq->id,
        'answer' => 'A',
    ])->assertRedirect();
    $this->actingAs($peserta)->post("/tes/{$attempt->id}/jawaban", [
        'question_id' => $essay->id,
        'answer' => 'Pembelajaran mendalam berfokus pada pemahaman bermakna.',
    ])->assertRedirect();
    $this->actingAs($peserta)->post("/tes/{$attempt->id}/kumpulkan")->assertRedirect();

    $attempt->refresh();
    expect($attempt->status)->toBe('submitted');
    $essayAnswer = EvaluationAnswer::where('evaluation_id', $attempt->id)
        ->where('question_id', $essay->id)
        ->firstOrFail();
    expect($essayAnswer->score)->toBeNull();

    EvaluationTask::create([
        'user_id' => $peserta->id,
        'activity_id' => $activity->id,
        'activity_class_id' => $s['class']->id,
        'task_type' => 'rtl',
        'title' => 'Laporan RTL',
        'started_at' => now(),
        'status' => 'submitted',
        'submitted_at' => now(),
    ]);

    $this->actingAs($fasilitator)->get("/fasilitator/kegiatan/{$activity->id}/penilaian")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Facilitator/GradingQueue')
            ->has('evaluations', 1)
            ->where('evaluations.0.id', $attempt->id)
            ->where('evaluations.0.can_grade', true)
            ->where('isFacilitatorRoute', true)
            ->has('evaluations.0.answers', 2));

    $this->actingAs($other)->get("/fasilitator/kegiatan/{$activity->id}/penilaian")->assertForbidden();
    $this->actingAs($peserta)->get("/fasilitator/kegiatan/{$activity->id}/penilaian")->assertForbidden();

    $this->actingAs($fasilitator)->post("/fasilitator/penilaian/{$attempt->id}/jawaban/{$essayAnswer->id}", [
        'score' => 80,
        'feedback' => 'Analisis cukup baik',
    ])->assertRedirect();

    expect((float) $essayAnswer->fresh()->score)->toBe(80.0);
    $attempt->refresh();
    expect($attempt->status)->toBe('graded');
    expect((float) $attempt->score)->toBe(90.0);
    expect((string) $attempt->graded_by)->toBe((string) $fasilitator->id);
    expect(DB::table('assessment_audits')->where('evaluation_id', $attempt->id)->where('event', 'essay_score_graded')->exists())->toBeTrue();
    expect(DB::table('notifications')->where('user_id', $peserta->id)->where('type', 'grade_published')->exists())->toBeTrue();

    $this->actingAs($fasilitator)->post("/fasilitator/penilaian/{$attempt->id}", ['score' => 85])
        ->assertSessionHasErrors('reason');

    $this->actingAs($fasilitator)->post("/fasilitator/penilaian/{$attempt->id}", [
        'score' => 85,
        'reason' => 'Koreksi hasil verifikasi',
    ])->assertRedirect();

    expect((float) $attempt->fresh()->score)->toBe(85.0);
    expect(DB::table('assessment_audits')->where('evaluation_id', $attempt->id)->where('event', 'score_amended')->exists())->toBeTrue();

    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}/rekap-nilai")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/ScoreRecap')
            ->has('rows', 2)
            ->where('rows.0.final_score', fn ($v) => (float) $v === 85.0));
});

it('mengumpulkan otomatis saat waktu habis, membatasi percobaan, dan memvalidasi skala', function () {
    $s = setupLearningScenario();
    $ketua = $s['ketua'];
    $fasilitator = $s['fasilitator'];
    $peserta = $s['peserta'];
    $activity = $s['activity'];

    $assessment = createLearningAssessment($this, $fasilitator, $activity, [
        'duration_minutes' => 30,
        'max_attempts' => 1,
    ]);
    $mcq = addLearningQuestion($this, $fasilitator, $assessment, ['weight' => 100]);

    $this->actingAs($peserta)->post("/tes/{$assessment->id}/mulai")->assertRedirect();
    $attempt = EvaluationTask::where('user_id', $peserta->id)
        ->where('assessment_id', $assessment->id)
        ->firstOrFail();

    $this->travel(31)->minutes();

    $this->actingAs($peserta)->post("/tes/{$attempt->id}/jawaban", [
        'question_id' => $mcq->id,
        'answer' => 'A',
    ])->assertSessionHasErrors('timer');

    $attempt->refresh();
    expect($attempt->status)->toBe('graded');
    expect($attempt->auto_submitted)->toBeTrue();

    $this->actingAs($peserta)->post("/tes/{$assessment->id}/mulai")->assertStatus(422);

    $closed = createLearningAssessment($this, $fasilitator, $activity, [
        'title' => 'Post-Test Lewat Jendela',
        'opens_at' => now()->subDays(2)->toDateTimeString(),
        'closes_at' => now()->subDay()->toDateTimeString(),
    ]);

    $this->actingAs($peserta)->get("/tes/{$closed->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Assessments/Instructions')
            ->where('canStart', false));
    $this->actingAs($peserta)->post("/tes/{$closed->id}/mulai")->assertStatus(422);

    $scaleAssessment = createLearningAssessment($this, $fasilitator, $activity, ['title' => 'Tes Skala']);
    $scaleQuestion = addLearningQuestion($this, $fasilitator, $scaleAssessment, [
        'type' => 'scale',
        'prompt' => 'Skala keyakinan',
        'weight' => 100,
    ]);

    $this->actingAs($peserta)->post("/tes/{$scaleAssessment->id}/mulai")->assertRedirect();
    $scaleAttempt = EvaluationTask::where('user_id', $peserta->id)
        ->where('assessment_id', $scaleAssessment->id)
        ->firstOrFail();

    $this->actingAs($peserta)->post("/tes/{$scaleAttempt->id}/jawaban", [
        'question_id' => $scaleQuestion->id,
        'answer' => '6',
    ])->assertStatus(422);

    $this->actingAs($peserta)->post("/tes/{$scaleAttempt->id}/jawaban", [
        'question_id' => $scaleQuestion->id,
        'answer' => '4',
    ])->assertRedirect();
    expect(EvaluationAnswer::where('evaluation_id', $scaleAttempt->id)->where('question_id', $scaleQuestion->id)->value('answer'))->toBe('4');
});

it('menolak akses bank soal, tes, dan penilaian sesuai peran serta status draf', function () {
    $s = setupLearningScenario();
    $ketua = $s['ketua'];
    $fasilitator = $s['fasilitator'];
    $activity = $s['activity'];
    $peserta = $s['peserta'];
    $outsider = makeLearningUser('peserta');

    $assessment = createLearningAssessment($this, $fasilitator, $activity);
    $draft = Assessment::factory()->create([
        'activity_id' => $activity->id,
        'status' => 'draft',
    ]);

    $this->actingAs($peserta)->get("/panitia/kegiatan/{$activity->id}/bank-soal")->assertForbidden();
    $this->actingAs($peserta)->post("/panitia/kegiatan/{$activity->id}/bank-soal", [])->assertForbidden();
    $this->actingAs($peserta)->get("/panitia/assessment/{$assessment->id}/preview")->assertForbidden();

    $this->actingAs($outsider)->get("/tes/{$assessment->id}")->assertForbidden();
    $this->actingAs($outsider)->post("/tes/{$assessment->id}/mulai")->assertForbidden();
    $this->actingAs($peserta)->get("/tes/{$draft->id}")->assertForbidden();
    $this->actingAs($peserta)->post("/tes/{$draft->id}/mulai")->assertForbidden();

    $this->actingAs($peserta)->get("/panitia/kegiatan/{$activity->id}/penilaian")->assertForbidden();
    $this->actingAs($ketua)->get("/fasilitator/kegiatan/{$activity->id}/penilaian")->assertForbidden();
});

it('mengizinkan peserta aktif tanpa kelas dan fasilitator sesi tanpa kelas mengakses evaluasi', function () {
    $s = setupLearningScenario();
    $ketua = $s['ketua'];
    $fasilitator = $s['fasilitator'];
    $activity = $s['activity'];
    $classless = makeLearningUser('peserta');
    Application::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $classless->id,
        'status' => 'active_participant',
        'submitted_at' => now(),
    ]);

    $assessment = createLearningAssessment($this, $fasilitator, $activity);
    $survey = createLearningAssessment($this, $fasilitator, $activity, ['title' => 'Survei Tanpa Kelas'], 'survey');
    $task = TaskDefinition::factory()->create([
        'activity_id' => $activity->id,
        'created_by' => $ketua->id,
        'title' => 'Tugas Tanpa Kelas',
        'due_at' => now()->addDay(),
    ]);

    $this->actingAs($classless)->get("/tes/{$assessment->id}")->assertOk();
    $this->actingAs($classless)->get("/survei/{$survey->id}")->assertOk();
    $this->actingAs($classless)->get("/tugas/{$task->id}")->assertOk();

    $sessionFacilitator = makeLearningUser('fasilitator');
    ClassSession::create([
        'activity_id' => $activity->id,
        'activity_class_id' => null,
        'facilitator_id' => $sessionFacilitator->id,
        'title' => 'Sesi Tanpa Kelas',
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDay()->addHours(2),
        'total_jp' => 2,
        'qr_secret_encrypted' => 'secret-sesi-tanpa-kelas',
        'min_attendance_pct' => 80,
    ]);

    $this->actingAs($sessionFacilitator)->get("/fasilitator/kegiatan/{$activity->id}/penilaian")->assertOk();
    $this->actingAs($sessionFacilitator)->get("/fasilitator/kegiatan/{$activity->id}/rekap-nilai")->assertOk();
});

it('membuat, mengunggah, mengganti, dan menghapus tugas sesuai tenggat', function () {
    Storage::fake('private');
    $s = setupLearningScenario();
    $ketua = $s['ketua'];
    $fasilitator = $s['fasilitator'];
    $peserta = $s['peserta'];
    $activity = $s['activity'];
    $class = $s['class'];

    $this->actingAs($fasilitator)->post("/panitia/kegiatan/{$activity->id}/tugas", [
        'title' => 'Rancangan Modul',
        'instructions' => 'Unggah rancangan modul ajar.',
        'activity_class_id' => $class->id,
        'due_at' => now()->addDays(2)->toDateTimeString(),
        'grading_due_at' => now()->addDays(4)->toDateTimeString(),
        'allowed_mimes' => ['pdf'],
        'max_size_kb' => 2048,
    ])->assertRedirect();

    $task = TaskDefinition::where('title', 'Rancangan Modul')->firstOrFail();
    expect(DB::table('notifications')->where('type', 'task_deadline')->where('user_id', $peserta->id)->exists())->toBeTrue();
    expect(DB::table('audit_logs')->where('event', 'task_definition.created')->exists())->toBeTrue();

    $this->actingAs($peserta)->get("/tugas/{$task->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Applications/TaskDetail')
            ->where('task.title', 'Rancangan Modul')
            ->where('submission', null)
            ->where('isPastDue', false));

    $file = UploadedFile::fake()->create('modul.pdf', 120, 'application/pdf');
    $this->actingAs($peserta)->post("/tugas/{$task->id}", ['file' => $file])->assertRedirect();

    $evaluation = EvaluationTask::where('task_definition_id', $task->id)
        ->where('user_id', $peserta->id)
        ->firstOrFail();
    $firstPath = DB::table('task_submissions')->where('evaluation_id', $evaluation->id)->value('path');
    expect($firstPath)->not->toBeNull();
    Storage::disk('private')->assertExists($firstPath);

    $replacement = UploadedFile::fake()->create('modul-v2.pdf', 150, 'application/pdf');
    $this->actingAs($peserta)->post("/tugas/{$task->id}", ['file' => $replacement])->assertRedirect();

    $secondPath = DB::table('task_submissions')->where('evaluation_id', $evaluation->id)->value('path');
    expect($secondPath)->not->toBe($firstPath);
    Storage::disk('private')->assertExists($secondPath);
    Storage::disk('private')->assertMissing($firstPath);
    expect(DB::table('task_submissions')->where('evaluation_id', $evaluation->id)->count())->toBe(1);

    $this->actingAs($fasilitator)->get("/tugas/{$task->id}/unduh/{$evaluation->id}")->assertOk();
    $this->actingAs($s['otherFacilitator'])->get("/tugas/{$task->id}/unduh/{$evaluation->id}")->assertForbidden();
    $this->actingAs($fasilitator)->delete("/panitia/tugas-definisi/{$task->id}")->assertStatus(422);

    $emptyTask = TaskDefinition::factory()->create([
        'activity_id' => $activity->id,
        'created_by' => $ketua->id,
        'title' => 'Tugas Kosong',
        'due_at' => now()->addDay(),
    ]);
    $this->actingAs($fasilitator)->delete("/panitia/tugas-definisi/{$emptyTask->id}")->assertRedirect();
    expect(TaskDefinition::find($emptyTask->id))->toBeNull();

    $outsider = makeLearningUser('peserta');
    $this->actingAs($outsider)->get("/tugas/{$task->id}")->assertForbidden();

    $this->travel(3)->days();
    $lateFile = UploadedFile::fake()->create('telat.pdf', 50, 'application/pdf');
    $this->actingAs($peserta)->post("/tugas/{$task->id}", ['file' => $lateFile])->assertStatus(422);

    $this->actingAs($ketua)->get("/panitia/kegiatan/{$activity->id}/tugas")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/Tasks')
            ->has('tasks', 1)
            ->where('tasks.0.submissions_count', 1)
            ->where('tasks.0.graded_count', 0));
});

it('menyimpan survei sekali secara anonim dan menampilkan rekap hasil', function () {
    $s = setupLearningScenario();
    $ketua = $s['ketua'];
    $fasilitator = $s['fasilitator'];
    $peserta = $s['peserta'];
    $peserta2 = $s['peserta2'];
    $activity = $s['activity'];

    $survey = createLearningAssessment($this, $fasilitator, $activity, [
        'title' => 'Survei Kepuasan',
    ], 'survey');

    $scale = addLearningQuestion($this, $fasilitator, $survey, [
        'type' => 'scale',
        'prompt' => 'Kualitas materi pelatihan',
        'weight' => 1,
    ]);
    $essay = addLearningQuestion($this, $fasilitator, $survey, [
        'type' => 'essay',
        'prompt' => 'Saran perbaikan',
        'weight' => 1,
    ]);

    $this->actingAs($peserta)->get("/survei/{$survey->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Assessments/Survey')
            ->where('completed', false)
            ->where('isOpen', true)
            ->has('questions', 2));

    $this->actingAs($peserta)->post("/survei/{$survey->id}", [
        'answers' => [
            ['question_id' => $scale->id, 'scale_value' => 4, 'comment' => 'Bagus'],
            ['question_id' => $essay->id, 'answer' => 'Tambahkan studi kasus'],
        ],
    ])->assertRedirect();

    expect(SurveyCompletion::where('assessment_id', $survey->id)->where('user_id', $peserta->id)->count())->toBe(1);
    $row = SurveyResponse::where('assessment_id', $survey->id)->where('question_id', $scale->id)->firstOrFail();
    expect($row->scale_value)->toBe(4);
    expect(array_key_exists('user_id', $row->getAttributes()))->toBeFalse();
    expect($scale->fresh()->locked_at)->not->toBeNull();
    expect(DB::table('audit_logs')->where('event', 'survey.submitted')->exists())->toBeTrue();

    $this->actingAs($peserta)->post("/survei/{$survey->id}", [
        'answers' => [['question_id' => $scale->id, 'scale_value' => 5]],
    ])->assertStatus(409);

    $this->actingAs($fasilitator)->delete("/panitia/soal/{$scale->id}")->assertStatus(422);
    $this->actingAs($peserta)->get("/panitia/survei/{$survey->id}/hasil")->assertForbidden();

    $this->actingAs($ketua)->get("/panitia/survei/{$survey->id}/hasil")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Panitia/SurveyResults')
            ->where('respondentCount', 1)
            ->has('questions', 2)
            ->where('questions.0.average_scale', fn ($v) => (float) $v === 4.0)
            ->where('questions.0.comments', ['Bagus']));

    $this->travel(4)->hours();

    $this->actingAs($peserta2)->get("/survei/{$survey->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Assessments/Survey')
            ->where('isOpen', false));

    $this->actingAs($peserta2)->post("/survei/{$survey->id}", [
        'answers' => [['question_id' => $scale->id, 'scale_value' => 3]],
    ])->assertStatus(422);
});
