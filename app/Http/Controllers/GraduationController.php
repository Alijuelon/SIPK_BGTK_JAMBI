<?php

namespace App\Http\Controllers;

use App\Exports\GraduationRecapExport;
use App\Models\Activity;
use App\Models\Application;
use App\Models\GraduationResult;
use App\Models\TteDocument;
use App\Policies\ActivityPolicy;
use App\Services\ArchiveService;
use App\Services\GraduationRecommendationService;
use App\Services\NotificationDispatchService;
use App\Services\OfficialDocumentService;
use App\Support\CommitteeAccess;
use App\Support\OfficeIdentity;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GraduationController extends Controller
{
    public function index(Request $request, Activity $activity, GraduationRecommendationService $recommendation): Response|JsonResponse
    {
        $payload = $this->payload($activity, $recommendation);

        return $request->boolean('embedded')
            ? response()->json($payload)
            : Inertia::render('Graduation/Index', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Activity $activity, ?GraduationRecommendationService $recommendation = null): array
    {
        $recommendation ??= app(GraduationRecommendationService::class);
        Gate::authorize('viewAny', [GraduationResult::class, $activity]);

        $user = auth()->user();
        $position = CommitteeAccess::position($user, $activity->id);
        $blockers = $recommendation->pendingGradingBlockers($activity);
        $activeRows = $this->buildActiveRows($activity, $recommendation);
        $inactiveRows = $this->buildInactiveRows($activity);

        $hasSignedTte = TteDocument::where('activity_id', $activity->id)
            ->where('tte_status', 'signed')
            ->exists()
            || DB::table('certificates')
                ->where('activity_id', $activity->id)
                ->where('status', 'issued')
                ->exists();

        $allDecided = $activeRows->isNotEmpty()
            && $activeRows->every(fn (array $row) => $row['result'] !== null);

        $passedCount = $activeRows->where('result', 'passed')->count();
        $submittedTteCount = $activeRows->whereNotNull('tte_document')->count();

        return [
            'activity' => $activity,
            'rows' => $activeRows->values(),
            'inactiveParticipants' => $inactiveRows->values(),
            'blockers' => $blockers,
            'summary' => [
                'active_count' => $activeRows->count(),
                'inactive_count' => $inactiveRows->count(),
                'decided_count' => $activeRows->whereNotNull('result')->count(),
                'passed_count' => $passedCount,
                'failed_count' => $activeRows->where('result', 'failed')->count(),
                'tte_submitted_count' => $submittedTteCount,
                'all_decided' => $allDecided,
                'is_finalized' => $activity->graduation_finalized_at !== null,
                'has_signed_certificate' => $hasSignedTte,
                'forwarded_to_finance' => $activity->forwarded_to_finance_at !== null,
            ],
            'permissions' => [
                'position' => $position,
                'can_decide' => $user->can('decide', [GraduationResult::class, $activity]),
                'can_finalize' => $user->can('finalize', [GraduationResult::class, $activity]),
                'can_reopen' => $user->can('reopen', [GraduationResult::class, $activity]),
                'can_submit_certificates' => $user->can('submitCertificate', [GraduationResult::class, $activity]),
                'can_forward_to_finance' => $user->can('forwardToFinance', [GraduationResult::class, $activity]),
                'can_transition_status' => $user->can('transitionStatus', [GraduationResult::class, $activity]),
                'can_export' => $user->can('export', [GraduationResult::class, $activity]),
            ],
            'finalReport' => [
                'status' => $activity->final_report_status,
                'path' => $activity->final_report_path,
                'submitted_at' => $activity->final_report_submitted_at,
                'internal_approved_at' => $activity->final_report_internal_approved_at,
                'internal_note' => $activity->final_report_internal_note,
                'approved_at' => $activity->final_report_approved_at,
                'note' => $activity->final_report_note,
                'spj_approved_at' => $activity->spj_approved_at,
            ],
            'canSubmitFinalReport' => in_array($activity->status, ['ongoing', 'completed'], true)
                && CommitteeAccess::canSubmitFinalReport($user, $activity->id)
                && ! in_array($activity->final_report_status, ['submitted', 'internally_approved', 'approved'], true),
            'canUploadFinalReport' => in_array($activity->status, ['ongoing', 'completed'], true)
                && (CommitteeAccess::canSubmitFinalReport($user, $activity->id)
                    || CommitteeAccess::canAssistFinalReport($user, $activity->id))
                && ! in_array($activity->final_report_status, ['submitted', 'internally_approved', 'approved'], true),
            'canApproveInternalFinalReport' => CommitteeAccess::canApproveInternal($user, $activity->id)
                && $activity->final_report_status === 'submitted'
                && $activity->final_report_internal_approved_at === null,
            'canApproveFinalReport' => ActivityPolicy::hasActiveLeadershipAuthority($user)
                && $activity->final_report_status === 'internally_approved'
                && $activity->final_report_approved_at === null,
            'canApproveSpj' => ActivityPolicy::hasActiveLeadershipAuthority($user)
                && $activity->spj_approved_at === null,
            'canReturnFinalReport' => in_array($activity->final_report_status, ['submitted', 'internally_approved'], true)
                && (CommitteeAccess::canApproveInternal($user, $activity->id)
                    || ActivityPolicy::hasActiveLeadershipAuthority($user)),
        ];
    }

    public function decide(
        Request $request,
        Activity $activity,
        Application $application,
        GraduationRecommendationService $recommendation,
    ): RedirectResponse {
        Gate::authorize('decide', [GraduationResult::class, $activity]);
        abort_unless($application->activity_id === $activity->id, 404);
        abort_if($activity->graduation_finalized_at !== null, 422, 'Kelulusan sudah difinalkan. Buka kembali terlebih dahulu untuk mengubah.');
        abort_unless($application->status === 'active_participant', 422, 'Hanya peserta berstatus active_participant yang dapat dinilai.');

        $blockers = $recommendation->pendingGradingBlockers($activity);
        abort_if(
            $blockers['blocked'],
            422,
            "Penetapan kelulusan diblokir karena masih ada {$blockers['total_pending']} uraian/tugas melewati tenggat yang belum dinilai.",
        );

        $validated = $request->validate([
            'result' => 'nullable|in:passed,failed',
            'reason' => 'nullable|string|max:1000',
        ]);

        $eval = $recommendation->evaluateParticipant($activity, $application);
        $chosenResult = $validated['result'] ?? $eval['system_recommendation'];
        $isOverride = $chosenResult !== $eval['system_recommendation'];
        $reason = isset($validated['reason']) ? trim($validated['reason']) : null;

        if ($isOverride && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan wajib diisi apabila keputusan berbeda dari rekomendasi sistem.',
            ]);
        }

        DB::transaction(function () use ($request, $activity, $application, $eval, $chosenResult, $isOverride, $reason) {
            $app = Application::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $existing = GraduationResult::where('application_id', $app->id)->first();
            $before = $existing ? [
                'result' => $existing->result,
                'is_override' => $existing->is_override,
                'override_reason' => $existing->override_reason,
                'reason' => $existing->reason,
            ] : null;

            $payload = [
                'activity_id' => $activity->id,
                'attendance_pct' => $eval['attendance_pct'],
                'pre_test_score' => $eval['pre_test_score'],
                'post_test_score' => $eval['post_test_score'] ?? 0,
                'task_average' => $eval['task_average'] ?? 0,
                'pre_test_weight' => $eval['weights']['pretest'],
                'post_test_weight' => $eval['weights']['posttest'],
                'task_weight' => $eval['weights']['task'],
                'final_score' => $eval['final_score'] ?? 0,
                'system_recommendation' => $eval['system_recommendation'],
                'recommendation_reasons' => $eval['recommendation_reasons'],
                'result' => $chosenResult,
                'is_override' => $isOverride,
                'override_reason' => $isOverride ? $reason : null,
                'reason' => $reason ?: ($eval['recommendation_reasons'] !== [] ? implode(' ', $eval['recommendation_reasons']) : null),
                'min_attendance_snapshot' => $eval['min_attendance'],
                'passing_score_snapshot' => $eval['passing_score'],
                'decided_by' => auth()->id(),
                'decided_at' => now(),
                'locked' => false,
                'previous_application_status' => $existing?->previous_application_status ?? $app->status,
            ];

            $saved = GraduationResult::updateOrCreate(['application_id' => $app->id], $payload);

            $this->audit($request, $isOverride ? 'graduation.overridden' : 'graduation.decided', [
                'activity_id' => $activity->id,
                'application_id' => $app->id,
                'user_id' => $app->user_id,
                'system_recommendation' => $eval['system_recommendation'],
            ], $before, [
                'result' => $saved->result,
                'is_override' => $saved->is_override,
                'override_reason' => $saved->override_reason,
                'reason' => $saved->reason,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Keputusan kelulusan peserta disimpan.']);

        return back();
    }

    public function decideBulk(
        Request $request,
        Activity $activity,
        GraduationRecommendationService $recommendation,
    ): RedirectResponse {
        Gate::authorize('decide', [GraduationResult::class, $activity]);
        abort_if($activity->graduation_finalized_at !== null, 422, 'Kelulusan sudah difinalkan. Buka kembali terlebih dahulu untuk mengubah.');

        $blockers = $recommendation->pendingGradingBlockers($activity);
        abort_if(
            $blockers['blocked'],
            422,
            "Penetapan massal diblokir karena masih ada {$blockers['total_pending']} uraian/tugas melewati tenggat yang belum dinilai.",
        );

        $activeApps = Application::where('activity_id', $activity->id)
            ->where('status', 'active_participant')
            ->get();

        abort_if($activeApps->isEmpty(), 422, 'Tidak ada peserta aktif untuk ditetapkan kelulusannya.');

        $count = 0;
        DB::transaction(function () use ($request, $activity, $activeApps, $recommendation, &$count) {
            foreach ($activeApps as $app) {
                $lockedApp = Application::whereKey($app->id)->lockForUpdate()->firstOrFail();
                $eval = $recommendation->evaluateParticipant($activity, $lockedApp);
                $existing = GraduationResult::where('application_id', $lockedApp->id)->first();
                if ($existing && $existing->is_override) {
                    continue;
                }

                GraduationResult::updateOrCreate(
                    ['application_id' => $lockedApp->id],
                    [
                        'activity_id' => $activity->id,
                        'attendance_pct' => $eval['attendance_pct'],
                        'pre_test_score' => $eval['pre_test_score'],
                        'post_test_score' => $eval['post_test_score'] ?? 0,
                        'task_average' => $eval['task_average'] ?? 0,
                        'pre_test_weight' => $eval['weights']['pretest'],
                        'post_test_weight' => $eval['weights']['posttest'],
                        'task_weight' => $eval['weights']['task'],
                        'final_score' => $eval['final_score'] ?? 0,
                        'system_recommendation' => $eval['system_recommendation'],
                        'recommendation_reasons' => $eval['recommendation_reasons'],
                        'result' => $eval['system_recommendation'],
                        'is_override' => false,
                        'override_reason' => null,
                        'reason' => $eval['recommendation_reasons'] !== [] ? implode(' ', $eval['recommendation_reasons']) : null,
                        'min_attendance_snapshot' => $eval['min_attendance'],
                        'passing_score_snapshot' => $eval['passing_score'],
                        'decided_by' => auth()->id(),
                        'decided_at' => now(),
                        'locked' => false,
                        'previous_application_status' => $existing?->previous_application_status ?? $lockedApp->status,
                    ],
                );
                $count++;
            }

            $this->audit($request, 'graduation.bulk_decided', [
                'activity_id' => $activity->id,
                'count' => $count,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Berhasil menetapkan {$count} peserta sesuai rekomendasi sistem."]);

        return back();
    }

    public function finalize(
        Request $request,
        Activity $activity,
        GraduationRecommendationService $recommendation,
        NotificationDispatchService $notifier,
    ): RedirectResponse {
        Gate::authorize('finalize', [GraduationResult::class, $activity]);
        abort_if($activity->graduation_finalized_at !== null, 422, 'Kelulusan kegiatan ini sudah difinalkan.');

        $blockers = $recommendation->pendingGradingBlockers($activity);
        abort_if(
            $blockers['blocked'],
            422,
            "Finalisasi diblokir karena masih ada {$blockers['total_pending']} uraian/tugas melewati tenggat yang belum dinilai.",
        );

        DB::transaction(function () use ($request, $activity, $recommendation, $notifier) {
            $lockedActivity = Activity::whereKey($activity->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedActivity->graduation_finalized_at !== null, 422, 'Kelulusan kegiatan ini sudah difinalkan.');

            $apps = Application::where('activity_id', $lockedActivity->id)
                ->where('status', 'active_participant')
                ->lockForUpdate()
                ->get();

            abort_if($apps->isEmpty(), 422, 'Tidak ada peserta aktif untuk difinalkan.');

            $resultsByApp = GraduationResult::whereIn('application_id', $apps->pluck('id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('application_id');

            $missingCount = $apps->filter(fn (Application $a) => ! $resultsByApp->has($a->id))->count();
            abort_if($missingCount > 0, 422, "Masih ada {$missingCount} peserta aktif yang belum memiliki keputusan kelulusan.");

            $now = now();
            $passedUserIds = [];
            $failedUserIds = [];

            foreach ($apps as $app) {
                $res = $resultsByApp->get($app->id);
                $eval = $recommendation->evaluateParticipant($lockedActivity, $app);

                $snapshot = [
                    'captured_at' => $now->toIso8601String(),
                    'attendance_pct' => $eval['attendance_pct'],
                    'pre_test_score' => $eval['pre_test_score'],
                    'post_test_score' => $eval['post_test_score'],
                    'task_average' => $eval['task_average'],
                    'final_score' => $eval['final_score'],
                    'weights' => $eval['weights'],
                    'minimum_attendance' => $eval['min_attendance'],
                    'passing_score' => $eval['passing_score'],
                    'system_recommendation' => $eval['system_recommendation'],
                    'recommendation_reasons' => $eval['recommendation_reasons'],
                    'decided_result' => $res->result,
                    'is_override' => $res->is_override,
                    'override_reason' => $res->override_reason,
                ];

                $res->update([
                    'attendance_pct' => $eval['attendance_pct'],
                    'pre_test_score' => $eval['pre_test_score'],
                    'post_test_score' => $eval['post_test_score'] ?? 0,
                    'task_average' => $eval['task_average'] ?? 0,
                    'pre_test_weight' => $eval['weights']['pretest'],
                    'post_test_weight' => $eval['weights']['posttest'],
                    'task_weight' => $eval['weights']['task'],
                    'final_score' => $eval['final_score'] ?? 0,
                    'system_recommendation' => $eval['system_recommendation'],
                    'recommendation_reasons' => $eval['recommendation_reasons'],
                    'min_attendance_snapshot' => $eval['min_attendance'],
                    'passing_score_snapshot' => $eval['passing_score'],
                    'calculation_snapshot' => $snapshot,
                    'previous_application_status' => $app->status,
                    'locked' => true,
                    'finalized_at' => $now,
                    'finalized_by' => auth()->id(),
                ]);

                $app->update(['status' => $res->result]);

                if ($res->result === 'passed') {
                    $passedUserIds[] = $app->user_id;
                } else {
                    $failedUserIds[] = $app->user_id;
                }
            }

            $lockedActivity->update([
                'graduation_finalized_at' => $now,
                'graduation_finalized_by' => auth()->id(),
            ]);

            if ($passedUserIds !== []) {
                $notifier->send(
                    $passedUserIds,
                    $lockedActivity->id,
                    'graduation_finalized',
                    'Hasil Kelulusan: Lulus',
                    "Selamat, Anda dinyatakan LULUS pada kegiatan {$lockedActivity->title}.",
                );
            }

            if ($failedUserIds !== []) {
                $notifier->send(
                    $failedUserIds,
                    $lockedActivity->id,
                    'graduation_finalized',
                    'Hasil Kelulusan: Tidak Lulus',
                    "Hasil kelulusan kegiatan {$lockedActivity->title} telah difinalkan (Tidak Lulus). Silakan cek rincian pada menu Kegiatan Saya.",
                );
            }

            $this->audit($request, 'graduation.finalized', [
                'activity_id' => $lockedActivity->id,
                'passed_count' => count($passedUserIds),
                'failed_count' => count($failedUserIds),
            ], ['graduation_finalized_at' => null], ['graduation_finalized_at' => $now->toIso8601String()]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kelulusan berhasil difinalkan dan notifikasi dikirim ke peserta.']);

        return back();
    }

    public function reopen(Request $request, Activity $activity): RedirectResponse
    {
        Gate::authorize('reopen', [GraduationResult::class, $activity]);
        abort_if($activity->graduation_finalized_at === null, 422, 'Kelulusan belum difinalkan.');

        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:1000',
        ]);

        $hasSignedTte = TteDocument::where('activity_id', $activity->id)
            ->where('tte_status', 'signed')
            ->exists()
            || DB::table('certificates')
                ->where('activity_id', $activity->id)
                ->where('status', 'issued')
                ->exists();

        abort_if($hasSignedTte, 422, 'Pembukaan kembali ditolak karena sertifikat kegiatan ini sudah bertanda tangan elektronik (TTE).');

        DB::transaction(function () use ($request, $activity, $validated) {
            $lockedActivity = Activity::whereKey($activity->id)->lockForUpdate()->firstOrFail();
            $results = GraduationResult::where('activity_id', $lockedActivity->id)->lockForUpdate()->get();

            foreach ($results as $res) {
                $app = Application::whereKey($res->application_id)->lockForUpdate()->first();
                if ($app) {
                    $app->update(['status' => $res->previous_application_status ?: 'active_participant']);
                }
                $res->update([
                    'locked' => false,
                    'finalized_at' => null,
                    'finalized_by' => null,
                ]);
            }

            $beforeFinalized = $lockedActivity->graduation_finalized_at?->toIso8601String();
            $lockedActivity->update([
                'graduation_finalized_at' => null,
                'graduation_finalized_by' => null,
                'graduation_unlocked_at' => now(),
                'graduation_unlocked_by' => auth()->id(),
                'graduation_unlock_reason' => $validated['reason'],
            ]);

            $this->audit($request, 'graduation.reopened', [
                'activity_id' => $lockedActivity->id,
                'reason' => $validated['reason'],
            ], ['graduation_finalized_at' => $beforeFinalized], ['graduation_finalized_at' => null, 'unlock_reason' => $validated['reason']]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kelulusan berhasil dibuka kembali oleh PJ.']);

        return back();
    }

    public function submitCertificates(
        Request $request,
        Activity $activity,
        OfficialDocumentService $documents,
    ): RedirectResponse {
        Gate::authorize('submitCertificate', [GraduationResult::class, $activity]);
        abort_if($activity->graduation_finalized_at === null, 422, 'Finalisasi kelulusan terlebih dahulu sebelum mengajukan sertifikat.');

        $validated = $request->validate([
            'application_ids' => 'nullable|array',
            'application_ids.*' => 'integer|exists:applications,id',
        ]);

        $createdCount = 0;

        DB::transaction(function () use ($request, $activity, $validated, $documents, &$createdCount) {
            $lockedActivity = Activity::whereKey($activity->id)->lockForUpdate()->firstOrFail();

            $passedApps = Application::where('activity_id', $lockedActivity->id)
                ->where('status', 'passed')
                ->when(! empty($validated['application_ids']), fn ($q) => $q->whereIn('id', $validated['application_ids']))
                ->lockForUpdate()
                ->get();

            abort_if($passedApps->isEmpty(), 422, 'Tidak ada peserta berstatus lulus untuk diajukan sertifikat.');

            $existingIds = TteDocument::where('activity_id', $lockedActivity->id)
                ->where('doc_type', 'sertifikat')
                ->whereIn('application_id', $passedApps->pluck('id'))
                ->pluck('application_id')
                ->all();

            $toCreate = $passedApps->reject(fn (Application $a) => in_array($a->id, $existingIds, true));
            abort_if($toCreate->isEmpty(), 409, 'Pengajuan sertifikat untuk peserta lulus sudah pernah dilakukan.');

            foreach ($toCreate as $app) {
                $documents->createCertificate($lockedActivity, $app, auth()->id());
                $createdCount++;
            }

            $this->audit($request, 'certificate.submitted_for_tte', [
                'activity_id' => $lockedActivity->id,
                'created_count' => $createdCount,
                'doc_type' => 'sertifikat',
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$createdCount} pengajuan sertifikat masuk ke antrean tanda tangan (TTE)."]);

        return back();
    }

    public function forwardToFinance(
        Request $request,
        Activity $activity,
        NotificationDispatchService $notifier,
    ): RedirectResponse {
        Gate::authorize('forwardToFinance', [GraduationResult::class, $activity]);
        abort_if($activity->graduation_finalized_at === null, 422, 'Finalisasi kelulusan terlebih dahulu sebelum meneruskan ke Keuangan.');
        abort_if($activity->forwarded_to_finance_at !== null, 409, 'Data kelulusan sudah diteruskan ke Panitia Keuangan.');

        DB::transaction(function () use ($request, $activity, $notifier) {
            $lockedActivity = Activity::whereKey($activity->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedActivity->forwarded_to_finance_at !== null, 409, 'Data kelulusan sudah diteruskan ke Panitia Keuangan.');

            $now = now();
            $lockedActivity->update([
                'forwarded_to_finance_at' => $now,
                'forwarded_to_finance_by' => auth()->id(),
            ]);

            $financeCommitteeIds = DB::table('activity_committees')
                ->where('activity_id', $lockedActivity->id)
                ->where('position', 'keuangan')
                ->pluck('user_id');

            $notifier->send(
                $financeCommitteeIds,
                $lockedActivity->id,
                'graduation_forwarded_to_finance',
                'Rekap Kelulusan Diteruskan ke Keuangan',
                "Hasil kelulusan kegiatan {$lockedActivity->title} telah difinalkan dan diteruskan untuk proses nominatif/keuangan.",
            );

            $this->audit($request, 'graduation.forwarded_to_finance', [
                'activity_id' => $lockedActivity->id,
                'notified_finance_users' => $financeCommitteeIds->values()->all(),
            ], ['forwarded_to_finance_at' => null], ['forwarded_to_finance_at' => $now->toIso8601String()]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data kelulusan diteruskan ke Panitia Keuangan.']);

        return back();
    }

    public function transitionStatus(Request $request, Activity $activity, ArchiveService $archive): RedirectResponse
    {
        Gate::authorize('transitionStatus', [GraduationResult::class, $activity]);

        $validated = $request->validate([
            'status' => 'required|in:ongoing,completed,archived',
        ]);

        $target = $validated['status'];
        $current = $activity->status;

        if ($target === 'ongoing') {
            abort_unless(
                $current === 'open' && $activity->approval_status === 'approved',
                422,
                'Status kegiatan hanya dapat diubah ke berlangsung (ongoing) dari status terbuka (open) yang sudah disetujui.',
            );
        } elseif ($target === 'completed') {
            abort_unless(
                $current === 'ongoing' && $activity->graduation_finalized_at !== null,
                422,
                'Kegiatan hanya dapat ditutup (completed) dari status berlangsung (ongoing) setelah kelulusan difinalkan.',
            );
        } elseif ($target === 'archived') {
            abort_unless(
                $current === 'completed',
                422,
                'Kegiatan hanya dapat diarsipkan (archived) setelah ditutup (completed).',
            );
            abort_if(
                $activity->final_report_approved_at === null,
                422,
                'Laporan akhir harus disahkan Pimpinan sebelum kegiatan diarsipkan.',
            );
        }

        $update = ['status' => $target];
        $bundleMeta = null;
        if ($target === 'completed') {
            $update['completed_at'] = now();
            $update['completed_by'] = auth()->id();
        }
        if ($target === 'archived') {
            $bundle = $archive->createBundle($activity, (string) auth()->id());
            $update['archived_at'] = now();
            $update['archived_by'] = auth()->id();
            $update['final_report_path'] = $activity->fresh()?->final_report_path;
            $bundleMeta = ['bundle_id' => $bundle->id, 'checksum' => $bundle->checksum, 'sinde_reference' => $bundle->sinde_reference];
        }

        $activity->update($update);

        $this->audit($request, 'activity.status_changed', array_filter([
            'activity_id' => $activity->id,
            'archive' => $bundleMeta,
        ]), ['status' => $current], ['status' => $target]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => match ($target) {
                'completed' => 'Kegiatan berhasil ditutup (selesai).',
                'archived' => 'Kegiatan berhasil diarsipkan beserta laporan akhir dan bundel arsip.',
                default => 'Status kegiatan diubah ke berlangsung.',
            },
        ]);

        return back();
    }

    public function beritaAcara(Activity $activity, GraduationRecommendationService $recommendation): \Symfony\Component\HttpFoundation\Response
    {
        Gate::authorize('export', [GraduationResult::class, $activity]);

        $rows = $this->buildActiveRows($activity, $recommendation);
        $passed = $rows->where('result', 'passed')->count();
        $failed = $rows->where('result', 'failed')->count();
        $lines = '';
        foreach ($rows as $index => $row) {
            $resultLabel = ($row['result'] ?? null) === 'passed' ? 'Lulus' : (($row['result'] ?? null) === 'failed' ? 'Tidak Lulus' : '-');
            $lines .= '<tr><td>'.($index + 1).'</td><td>'.e((string) ($row['name'] ?? '-')).'</td><td>'.e($resultLabel).'</td><td>'.e((string) ($row['final_score'] ?? '-')).'</td><td>'.e((string) ($row['reason'] ?? '-')).'</td></tr>';
        }
        $title = e((string) $activity->title);
        $final = $activity->graduation_finalized_at;
        $issued = $final ?? now();
        $number = 'BA-KEL/'.e((string) ($activity->code ?: $activity->id)).'/'.$issued->format('Y');
        $period = e($activity->starts_at->translatedFormat('d F Y').' s.d. '.$activity->ends_at->translatedFormat('d F Y'));
        $location = e((string) ($activity->location ?: '-'));
        $date = $issued->translatedFormat('l, d F Y');
        $office = e(OfficeIdentity::name());
        $city = e(OfficeIdentity::get('city'));
        $undecided = $rows->count() - $passed - $failed;
        $draft = $final ? '' : '<p class="draft">DRAF: kelulusan belum difinalkan'.($undecided > 0 ? ", {$undecided} peserta belum ditetapkan" : '').'.</p>';
        $members = DB::table('activity_committees')->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->leftJoin('gtk_profiles', 'gtk_profiles.user_id', '=', 'users.id')
            ->where('activity_committees.activity_id', $activity->id)
            ->get(['users.name', 'gtk_profiles.nip', 'activity_committees.position'])->keyBy('position');
        $signature = fn (string $position, string $label) => "{$label},<div class=\"space\"></div><strong>".e($members->get($position)->name ?? OfficeIdentity::BLANK_NAME).'</strong><br>NIP. '.e($members->get($position)->nip ?? '-');
        $signPj = $signature('pj', 'Penanggung Jawab');
        $signKetua = $signature('ketua', 'Ketua Panitia');

        $html = <<<HTML
<!doctype html><html lang="id"><head><meta charset="utf-8">
<style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17233C}table{width:100%;border-collapse:collapse;margin-top:8px}th,td{border:1px solid #CBD5E1;padding:4px 6px;text-align:left}th{background:#EFF6FF}h1{font-size:15px;text-align:center;margin:0} .sub{text-align:center;margin-bottom:14px}.kop{text-align:center;border-bottom:2px solid #17233C;padding-bottom:6px;margin-bottom:14px;font-weight:bold;text-transform:uppercase}.draft{text-align:center;color:#B45309;font-weight:bold}.sig{margin-top:24px;page-break-inside:avoid}.sig td{border:none;width:50%;text-align:center;vertical-align:top}.space{height:46px}</style>
</head><body>
<div class="kop">Kementerian Pendidikan Dasar dan Menengah<br>{$office}</div>
<h1>BERITA ACARA KELULUSAN</h1>
<div class="sub">Nomor: {$number}</div>
{$draft}
<p>Kegiatan <strong>{$title}</strong> dilaksanakan pada {$period} di {$location}. Berdasarkan rapat penentuan kelulusan, ditetapkan {$passed} peserta Lulus dan {$failed} peserta Tidak Lulus.</p>
<table><tr><th>No</th><th>Nama Peserta</th><th>Hasil</th><th>Nilai Akhir</th><th>Keterangan</th></tr>{$lines}</table>
<p style="margin-top:18px">Ditetapkan di {$city} pada {$date}.</p>
<table class="sig"><tr><td>{$signPj}</td><td>{$signKetua}</td></tr></table>
</body></html>
HTML;

        $this->audit(request(), 'graduation.berita_acara_downloaded', ['activity_id' => $activity->id]);

        return response(Pdf::loadHTML($html)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="berita-acara-kelulusan-'.$activity->id.'.pdf"',
        ]);
    }

    public function laporanAkhir(Activity $activity): StreamedResponse
    {
        Gate::authorize('export', [GraduationResult::class, $activity]);

        $path = (string) $activity->final_report_path;
        abort_unless($path !== '' && Storage::disk('private')->exists($path), 404);

        $this->audit(request(), 'activity.final_report_downloaded', ['activity_id' => $activity->id]);

        return Storage::disk('private')->download($path, 'laporan-akhir-'.$activity->id.'.pdf');
    }

    public function previewLaporanAkhir(Activity $activity): StreamedResponse
    {
        Gate::authorize('export', [GraduationResult::class, $activity]);

        $path = (string) $activity->final_report_path;
        abort_unless($path !== '' && Storage::disk('private')->exists($path), 404);

        $filename = 'laporan-akhir-'.$activity->id.'.pdf';

        return Storage::disk('private')->response($path, $filename, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * F3: Panitia mengajukan laporan akhir untuk disahkan Pimpinan.
     */
    public function submitFinalReport(Request $request, Activity $activity, ArchiveService $archive): RedirectResponse
    {
        Gate::authorize('transitionStatus', [GraduationResult::class, $activity]);
        abort_unless(in_array($activity->status, ['ongoing', 'completed'], true), 422, 'Laporan akhir dapat diajukan saat kegiatan berlangsung atau selesai.');
        abort_if($activity->final_report_status === 'approved', 422, 'Laporan akhir sudah disahkan.');
        abort_if($activity->final_report_status === 'submitted', 422, 'Laporan akhir sudah diajukan dan menunggu persetujuan internal PJ.');
        abort_if($activity->final_report_status === 'internally_approved', 422, 'Laporan akhir sudah disetujui internal dan menunggu pengesahan Pimpinan.');

        // Laporan buatan sistem disusun ulang agar memuat data terbaru saat diajukan.
        $path = $activity->final_report_path && ! $archive->isGenerated($activity) && Storage::disk('private')->exists($activity->final_report_path)
            ? (string) $activity->final_report_path
            : $archive->generateFinalReport($activity);
        $activity->update([
            'final_report_path' => $path,
            'final_report_status' => 'submitted',
            'final_report_submitted_at' => now(),
            'final_report_internal_approved_at' => null,
            'final_report_internal_approved_by' => null,
            'final_report_internal_note' => null,
            'final_report_note' => null,
        ]);

        $this->audit($request, 'activity.final_report_submitted', ['activity_id' => $activity->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan akhir diajukan untuk pengesahan Pimpinan.']);

        return back();
    }

    /**
     * Panitia mengunggah draf laporan akhir manual (PDF) sebagai pengganti
     * laporan hasil generate otomatis.
     */
    public function uploadFinalReport(Request $request, Activity $activity): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            CommitteeAccess::canSubmitFinalReport($user, $activity->id)
                || CommitteeAccess::canAssistFinalReport($user, $activity->id),
            403,
            'Hanya Ketua (atau Anggota sebagai pembantu) yang dapat mengunggah draf laporan akhir.',
        );
        abort_unless(in_array($activity->status, ['ongoing', 'completed'], true), 422, 'Draf laporan akhir hanya dapat diunggah saat kegiatan berlangsung atau selesai.');
        abort_if($activity->final_report_status === 'approved', 422, 'Laporan akhir sudah disahkan.');
        abort_if($activity->final_report_status === 'submitted', 422, 'Laporan akhir sudah diajukan dan menunggu persetujuan internal PJ.');
        abort_if($activity->final_report_status === 'internally_approved', 422, 'Laporan akhir sudah disetujui internal dan menunggu pengesahan Pimpinan.');

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $path = $request->file('file')->store('archives/'.$activity->id.'/laporan-akhir', 'private');
        if ($activity->final_report_path && $activity->final_report_path !== $path && Storage::disk('private')->exists($activity->final_report_path)) {
            Storage::disk('private')->delete($activity->final_report_path);
        }

        $activity->update([
            'final_report_path' => $path,
            'final_report_note' => $validated['note'] ?? null,
        ]);

        $this->audit($request, 'activity.final_report_uploaded', [
            'activity_id' => $activity->id,
            'file_name' => $request->file('file')?->getClientOriginalName(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draf laporan akhir diunggah. Ajukan untuk pengesahan Pimpinan.']);

        return back();
    }

    /**
     * Persetujuan internal laporan akhir oleh Panitia posisi PJ sebelum
     * diajukan untuk pengesahan Pimpinan.
     */
    public function approveFinalReportInternal(Request $request, Activity $activity): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            CommitteeAccess::canApproveInternal($user, $activity->id),
            403,
            'Persetujuan internal laporan akhir hanya dapat dilakukan oleh PJ panitia.',
        );

        $validated = $request->validate([
            'note' => 'nullable|string|max:1000',
        ]);

        abort_unless($activity->final_report_status === 'submitted', 422, 'Laporan akhir belum diajukan oleh Ketua panitia.');
        abort_if($activity->final_report_internal_approved_at !== null, 422, 'Laporan akhir sudah disetujui internal.');

        $activity->update([
            'final_report_status' => 'internally_approved',
            'final_report_internal_approved_at' => now(),
            'final_report_internal_approved_by' => $user->id,
            'final_report_internal_note' => $validated['note'] ?? null,
        ]);

        $this->audit($request, 'activity.final_report_internally_approved', array_filter([
            'activity_id' => $activity->id,
            'note' => $validated['note'] ?? null,
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan akhir disetujui secara internal. Menunggu pengesahan Pimpinan.']);

        return back();
    }

    /**
     * Mengembalikan laporan akhir yang sudah diajukan untuk direvisi panitia.
     */
    public function returnFinalReport(Request $request, Activity $activity): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            CommitteeAccess::canApproveInternal($user, $activity->id)
                || ActivityPolicy::hasActiveLeadershipAuthority($user),
            403,
            'Hanya PJ atau Pimpinan yang dapat mengembalikan laporan akhir untuk revisi.',
        );

        $validated = $request->validate([
            'note' => 'required|string|max:1000',
        ]);

        abort_unless(
            in_array($activity->final_report_status, ['submitted', 'internally_approved'], true),
            422,
            'Laporan akhir belum diajukan.',
        );

        $activity->update([
            'final_report_status' => 'revision',
            'final_report_note' => $validated['note'],
            'final_report_internal_approved_at' => null,
            'final_report_internal_approved_by' => null,
            'final_report_internal_note' => null,
        ]);

        $this->audit($request, 'activity.final_report_returned', [
            'activity_id' => $activity->id,
            'note' => $validated['note'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan akhir dikembalikan untuk revisi.']);

        return back();
    }

    /**
     * F3: Pimpinan mengesahkan laporan akhir kegiatan.
     */
    public function approveFinalReport(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($request->user()), 403);

        $validated = $request->validate([
            'note' => 'nullable|string|max:1000',
        ]);

        abort_unless($activity->final_report_status === 'internally_approved', 422, 'Laporan akhir belum disetujui internal oleh PJ panitia.');
        abort_if($activity->final_report_approved_at !== null, 422, 'Laporan akhir sudah disahkan.');

        $activity->update([
            'final_report_status' => 'approved',
            'final_report_approved_at' => now(),
            'final_report_approved_by' => $request->user()->id,
            'final_report_note' => $validated['note'] ?? null,
        ]);

        $this->audit($request, 'activity.final_report_approved', ['activity_id' => $activity->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan akhir disahkan.']);

        return back();
    }

    /**
     * F3: Pimpinan mengesahkan SPJ kegiatan setelah nominatif dibayar.
     */
    public function approveSpj(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority($request->user()), 403);

        $validated = $request->validate([
            'note' => 'nullable|string|max:1000',
        ]);

        abort_if($activity->spj_approved_at !== null, 422, 'SPJ kegiatan sudah disahkan.');
        abort_unless(
            DB::table('nominative_lists')->where('activity_id', $activity->id)->where('status', 'paid')->exists(),
            422,
            'SPJ hanya dapat disahkan setelah daftar nominatif dibayar.',
        );

        $activity->update([
            'spj_approved_at' => now(),
            'spj_approved_by' => $request->user()->id,
        ]);

        $this->audit($request, 'activity.spj_approved', array_filter([
            'activity_id' => $activity->id,
            'note' => $validated['note'] ?? null,
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'SPJ kegiatan disahkan.']);

        return back();
    }

    public function export(Request $request, Activity $activity, GraduationRecommendationService $recommendation)
    {
        Gate::authorize('export', [GraduationResult::class, $activity]);

        $rows = $this->buildActiveRows($activity, $recommendation);

        $this->audit($request, 'graduation.exported', [
            'activity_id' => $activity->id,
            'row_count' => $rows->count(),
        ]);

        return Excel::download(
            new GraduationRecapExport($rows),
            "kelulusan-kegiatan-{$activity->id}.xlsx",
        );
    }

    public function showResult(Application $application): Response
    {
        abort_unless($application->user_id === auth()->id(), 403);
        $application->load('activity');

        $isFinalized = $application->activity?->graduation_finalized_at !== null;
        $result = $isFinalized
            ? GraduationResult::where('application_id', $application->id)->first()
            : null;
        $tteDoc = $isFinalized
            ? TteDocument::where('application_id', $application->id)->where('doc_type', 'sertifikat')->latest('id')->first()
            : null;

        return Inertia::render('Graduation/Result', [
            'activity' => $application->activity,
            'finalized' => $isFinalized,
            'result' => $result,
            'tteDocument' => $tteDoc ? [
                'id' => $tteDoc->id,
                'document_number' => $tteDoc->document_number,
                'verification_code' => $tteDoc->verification_code,
                'verification_url' => $tteDoc->verification_url ?: url('/sertifikat/verifikasi/'.$tteDoc->verification_code),
                'tte_status' => $tteDoc->tte_status,
                'render_status' => $tteDoc->render_status,
                'status_label' => match ($tteDoc->tte_status) {
                    'pending_tte' => 'Menunggu penerbitan',
                    'signed' => 'Sudah diterbitkan',
                    'revoked' => 'Dicabut',
                    default => $tteDoc->tte_status,
                },
            ] : null,
        ]);
    }

    private function buildActiveRows(Activity $activity, GraduationRecommendationService $recommendation): Collection
    {
        $apps = Application::where('activity_id', $activity->id)
            ->whereIn('status', ['active_participant', 'passed', 'failed'])
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get();

        $results = GraduationResult::where('activity_id', $activity->id)
            ->get()
            ->keyBy('application_id');

        $tteDocs = TteDocument::where('activity_id', $activity->id)
            ->where('doc_type', 'sertifikat')
            ->orderBy('id')
            ->get()
            ->keyBy('application_id');

        $isFinalized = $activity->graduation_finalized_at !== null;

        return $apps->map(function (Application $app) use ($activity, $results, $tteDocs, $recommendation, $isFinalized) {
            $res = $results->get($app->id);
            $tte = $tteDocs->get($app->id);

            if ($isFinalized && $res && $res->locked) {
                $snapshot = $res->calculation_snapshot ?? [];
                $attendancePct = (float) ($snapshot['attendance_pct'] ?? $res->attendance_pct);
                $preTest = $snapshot['pre_test_score'] ?? $res->pre_test_score;
                $postTest = $snapshot['post_test_score'] ?? $res->post_test_score;
                $taskAvg = $snapshot['task_average'] ?? $res->task_average;
                $finalScore = $snapshot['final_score'] ?? $res->final_score;
                $sysRec = $snapshot['system_recommendation'] ?? $res->system_recommendation;
                $recReasons = $snapshot['recommendation_reasons'] ?? ($res->recommendation_reasons ?? []);
                $minAttendance = (float) ($snapshot['minimum_attendance'] ?? $res->min_attendance_snapshot ?? $activity->minimum_attendance);
                $passingScore = (float) ($snapshot['passing_score'] ?? $res->passing_score_snapshot ?? $activity->passing_score);
            } else {
                $eval = $recommendation->evaluateParticipant($activity, $app);
                $attendancePct = $eval['attendance_pct'];
                $preTest = $eval['pre_test_score'];
                $postTest = $eval['post_test_score'];
                $taskAvg = $eval['task_average'];
                $finalScore = $eval['final_score'];
                $sysRec = $eval['system_recommendation'];
                $recReasons = $eval['recommendation_reasons'];
                $minAttendance = $eval['min_attendance'];
                $passingScore = $eval['passing_score'];
            }

            $tteLabel = match ($tte?->tte_status) {
                'pending_tte' => 'Menunggu tanda tangan',
                'signed' => 'Sudah ditandatangani (TTE)',
                'revoked' => 'Dicabut',
                default => null,
            };

            return [
                'application_id' => $app->id,
                'user_id' => $app->user_id,
                'name' => $app->user?->name ?? '-',
                'email' => $app->user?->email ?? '-',
                'application_status' => $app->status,
                'attendance_pct' => $attendancePct,
                'pre_test_score' => $preTest,
                'post_test_score' => $postTest,
                'task_average' => $taskAvg,
                'final_score' => $finalScore,
                'min_attendance' => $minAttendance,
                'passing_score' => $passingScore,
                'system_recommendation' => $sysRec,
                'recommendation_reasons' => $recReasons,
                'result' => $res?->result,
                'is_override' => (bool) ($res?->is_override ?? false),
                'override_reason' => $res?->override_reason,
                'reason' => $res?->reason,
                'is_finalized' => $isFinalized && (bool) ($res?->locked ?? false),
                'decided_at' => $res?->decided_at?->toIso8601String(),
                'document_number' => $tte?->document_number,
                'tte_status_label' => $tteLabel,
                'tte_document' => $tte ? [
                    'id' => $tte->id,
                    'document_number' => $tte->document_number,
                    'verification_code' => $tte->verification_code,
                    'tte_status' => $tte->tte_status,
                    'render_status' => $tte->render_status,
                    'render_error' => $tte->render_error,
                    'status_label' => $tteLabel,
                ] : null,
            ];
        });
    }

    private function buildInactiveRows(Activity $activity): Collection
    {
        $apps = Application::where('activity_id', $activity->id)
            ->whereIn('status', ['selected', 'confirmed', 'withdrawn'])
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get();

        $replacedIds = DB::table('participant_status_histories')
            ->whereIn('application_id', $apps->pluck('id'))
            ->where('to_status', 'withdrawn')
            ->whereNotNull('replacement_application_id')
            ->pluck('application_id')
            ->all();

        return $apps->map(function (Application $app) use ($replacedIds) {
            $reasonLabel = match (true) {
                $app->status === 'withdrawn' && in_array($app->id, $replacedIds, true) => 'Diganti peserta cadangan',
                $app->status === 'withdrawn' => 'Mengundurkan diri',
                default => 'Tidak pernah presensi',
            };

            return [
                'application_id' => $app->id,
                'user_id' => $app->user_id,
                'name' => $app->user?->name ?? '-',
                'email' => $app->user?->email ?? '-',
                'status' => $app->status,
                'inactive_label' => $reasonLabel,
            ];
        });
    }

    private function audit(Request $request, string $event, array $metadata = [], ?array $before = null, ?array $after = null): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => $event,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode($metadata),
            'before_values' => $before !== null ? json_encode($before) : null,
            'after_values' => $after !== null ? json_encode($after) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
