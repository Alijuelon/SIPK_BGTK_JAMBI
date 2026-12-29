<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Assessment;
use App\Models\AssessmentQuestion;
use App\Services\AssessmentService;
use App\Support\CommitteeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AssessmentManagementController extends Controller
{
    public function __construct(
        private readonly AssessmentService $assessments,
    ) {}

    public function index(Activity $activity): Response
    {
        $user = auth()->user();
        abort_unless(
            $user->hasRole('admin_bgtk')
            || CommitteeAccess::hasAnyPosition($user, $activity->id, ['pj', 'ketua', 'anggota'])
            || CommitteeAccess::isActivityFacilitator($user, $activity->id),
            403,
        );

        return Inertia::render('Panitia/BankSoal', $this->payload($activity));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Activity $activity): array
    {
        $user = auth()->user();

        return [
            'activity' => $activity->only(['id', 'title']),
            'canManage' => CommitteeAccess::canManageLearning($user, $activity->id)
                || CommitteeAccess::isActivityFacilitator($user, $activity->id),
            ...$this->assessments->indexData($activity),
        ];
    }

    public function storeAssessment(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless(
            CommitteeAccess::canManageLearning(auth()->user(), $activity->id)
            || CommitteeAccess::isActivityFacilitator(auth()->user(), $activity->id),
            403,
        );

        $v = $request->validate([
            'assessment_id' => 'nullable|integer|exists:assessments,id',
            'type' => 'required|in:pre_test,post_test,survey',
            'title' => 'required|string|max:200',
            'opens_at' => 'required|date',
            'closes_at' => 'required|date|after:opens_at',
            'duration_minutes' => 'required|integer|min:1|max:360',
            'max_attempts' => 'nullable|integer|min:1|max:10',
            'show_explanations' => 'nullable|boolean',
            'auto_submit' => 'nullable|boolean',
            'status' => 'required|in:draft,published,closed',
        ]);

        if (! empty($v['assessment_id'])) {
            abort_unless(
                Assessment::whereKey($v['assessment_id'])->where('activity_id', $activity->id)->exists(),
                404,
            );
        }

        $assessment = $this->assessments->saveAssessment($activity, $v, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan tes/survei disimpan.']);

        return back()->with('status', 'Pengaturan tes/survei disimpan: '.$assessment->title.'.');
    }

    public function updateScoreSettings(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless(
            CommitteeAccess::canManageLearning(auth()->user(), $activity->id)
                || CommitteeAccess::isActivityFacilitator(auth()->user(), $activity->id),
            403,
        );

        $v = $request->validate([
            'pre_test_weight' => 'required|numeric|min:0|max:100',
            'post_test_weight' => 'required|numeric|min:0|max:100',
            'task_weight' => 'required|numeric|min:0|max:100',
        ]);

        $this->assessments->updateScoreSettings($activity, $v, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bobot nilai akhir diperbarui.']);

        return back()->with('status', 'Bobot nilai akhir diperbarui.');
    }

    public function storeQuestion(Request $request, Assessment $assessment): RedirectResponse
    {
        $this->authorize('manage', $assessment);

        $v = $request->validate([
            'type' => 'required|in:multiple_choice,essay,scale',
            'prompt' => 'required|string|max:5000',
            'allow_multiple' => 'nullable|boolean',
            'weight' => 'required|numeric|min:0.1|max:100',
            'position' => 'nullable|integer|min:1',
            'options' => 'nullable|array',
            'options.*.label' => 'required_with:options|string|max:500',
            'options.*.value' => 'nullable|string|max:120',
            'options.*.is_correct' => 'nullable|boolean',
            'options.*.explanation' => 'nullable|string|max:1000',
        ]);

        $this->assessments->addQuestion($assessment, $v, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Soal ditambahkan.']);

        return back()->with('status', 'Soal ditambahkan.');
    }

    public function updateQuestion(Request $request, AssessmentQuestion $question): RedirectResponse
    {
        $assessment = $question->assessment()->firstOrFail();
        $this->authorize('manage', $assessment);
        abort_if($question->isLocked(), 422, 'Soal yang sudah dijawab peserta terkunci dan tidak dapat diubah.');

        $v = $request->validate([
            'prompt' => 'required|string|max:5000',
            'allow_multiple' => 'nullable|boolean',
            'weight' => 'required|numeric|min:0.1|max:100',
            'position' => 'required|integer|min:1',
            'options' => 'nullable|array',
            'options.*.label' => 'required_with:options|string|max:500',
            'options.*.value' => 'nullable|string|max:120',
            'options.*.is_correct' => 'nullable|boolean',
            'options.*.explanation' => 'nullable|string|max:1000',
        ]);

        $this->assessments->updateQuestion($question, $v, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Soal diperbarui.']);

        return back()->with('status', 'Soal diperbarui.');
    }

    public function destroyQuestion(AssessmentQuestion $question): RedirectResponse
    {
        $assessment = $question->assessment()->firstOrFail();
        $this->authorize('manage', $assessment);
        abort_if($question->isLocked(), 422, 'Soal yang sudah dijawab peserta terkunci dan tidak dapat dihapus.');

        $this->assessments->deleteQuestion($question, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Soal dihapus.']);

        return back()->with('status', 'Soal dihapus.');
    }

    public function duplicateQuestion(AssessmentQuestion $question): RedirectResponse
    {
        $assessment = $question->assessment;
        abort_if($assessment === null, 404);
        $this->authorize('manage', $assessment);

        $this->assessments->duplicateQuestion($question, auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Soal diduplikasi.']);

        return back()->with('status', 'Soal diduplikasi.');
    }

    public function preview(Assessment $assessment): Response
    {
        $this->authorize('manage', $assessment);

        return Inertia::render('Assessments/Preview', $this->assessments->previewData($assessment));
    }
}
