<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\EvaluationTask;
use App\Services\AssessmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AssessmentController extends Controller
{
    public function __construct(
        private readonly AssessmentService $assessments,
    ) {}

    public function instructions(Assessment $assessment): Response
    {
        $this->authorize('take', $assessment);
        abort_if($assessment->type === 'survey', 404);
        abort_if($assessment->status === 'draft', 403, 'Tes belum dipublikasikan.');

        return Inertia::render(
            'Assessments/Instructions',
            $this->assessments->instructionsData($assessment, auth()->user()),
        );
    }

    public function start(Assessment $assessment): RedirectResponse
    {
        $this->authorize('take', $assessment);

        $attempt = $this->assessments->startOrResume($assessment, auth()->user());

        return redirect('/tes/percobaan/'.$attempt->id);
    }

    public function show(Assessment $assessment): Response
    {
        $this->authorize('take', $assessment);

        $attempt = $this->assessments->startOrResume($assessment, auth()->user());

        return $this->renderAttempt($assessment, $attempt);
    }

    public function takeAttempt(EvaluationTask $attempt): Response
    {
        abort_unless((string) $attempt->user_id === (string) auth()->id(), 403);
        $assessment = $attempt->assessment()->with('setting')->firstOrFail();

        return $this->renderAttempt($assessment, $attempt);
    }

    public function answer(Request $request, EvaluationTask $attempt): RedirectResponse
    {
        abort_unless((string) $attempt->user_id === (string) auth()->id(), 403);

        $v = $request->validate([
            'question_id' => 'required|integer|exists:assessment_questions,id',
            'answer' => 'nullable|string|max:10000',
        ]);

        $saved = $this->assessments->saveAnswer($attempt, (int) $v['question_id'], $v['answer'] ?? null);

        if (! $saved) {
            return back()->withErrors(['timer' => 'Waktu habis. Tes dikumpulkan otomatis.']);
        }

        return back();
    }

    public function submit(EvaluationTask $attempt): RedirectResponse
    {
        abort_unless((string) $attempt->user_id === (string) auth()->id(), 403);

        if ($attempt->status === 'in_progress') {
            $expired = $attempt->expires_at && now()->greaterThan($attempt->expires_at);
            $this->assessments->finalize($attempt, (bool) $expired);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tes berhasil dikumpulkan.']);

        return back()->with('status', 'Tes berhasil dikumpulkan.');
    }

    private function renderAttempt(Assessment $assessment, EvaluationTask $attempt): Response
    {
        if ($attempt->status === 'in_progress' && $attempt->expires_at && now()->greaterThan($attempt->expires_at)) {
            $attempt = $this->assessments->finalize($attempt, true);
        }

        return Inertia::render('Assessments/Take', $this->assessments->attemptPayload($assessment, $attempt));
    }
}
