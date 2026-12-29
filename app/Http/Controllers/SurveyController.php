<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Services\SurveyService;
use App\Support\CommitteeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SurveyController extends Controller
{
    public function __construct(
        private readonly SurveyService $surveys,
    ) {}

    public function show(Assessment $assessment): Response
    {
        $this->authorize('take', $assessment);
        abort_unless($assessment->type === 'survey', 404);
        abort_if($assessment->status === 'draft', 403, 'Survei belum dibuka.');

        return Inertia::render(
            'Assessments/Survey',
            $this->surveys->showData($assessment, auth()->user()),
        );
    }

    public function submit(Request $request, Assessment $assessment): RedirectResponse
    {
        $this->authorize('take', $assessment);
        abort_unless($assessment->type === 'survey', 404);
        abort_if($assessment->status === 'draft', 403);

        $v = $request->validate([
            'answers' => 'required|array|min:1',
            'answers.*.question_id' => 'required|integer|exists:assessment_questions,id',
            'answers.*.scale_value' => 'nullable|integer|min:1|max:5',
            'answers.*.comment' => 'nullable|string|max:2000',
            'answers.*.answer' => 'nullable|string|max:500',
        ]);

        $this->surveys->submit($assessment, $v['answers'], auth()->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tanggapan survei anonim Anda telah tersimpan.']);

        return back()->with('status', 'Terima kasih, tanggapan survei anonim Anda telah tersimpan.');
    }

    public function results(Assessment $assessment): Response
    {
        $user = auth()->user();
        abort_unless(
            $user->hasRole('admin_bgtk')
            || CommitteeAccess::hasAnyPosition($user, $assessment->activity_id, ['pj', 'ketua', 'anggota'])
            || CommitteeAccess::isActivityFacilitator($user, $assessment->activity_id),
            403,
        );
        abort_unless($assessment->type === 'survey', 404);

        return Inertia::render(
            'Panitia/SurveyResults',
            $this->surveys->results($assessment),
        );
    }
}
