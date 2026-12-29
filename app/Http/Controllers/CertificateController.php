<?php

namespace App\Http\Controllers;

use App\Jobs\RenderDocumentPdf;
use App\Models\Application;
use App\Policies\ActivityPolicy;
use App\Services\NotificationDispatchService;
use App\Services\OfficialDocumentService;
use App\Services\TteSigningService;
use App\Support\CommitteeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CertificateController extends Controller
{
    public function __construct(
        private OfficialDocumentService $documents,
        private TteSigningService $signing,
    ) {}

    /** @return array<string, mixed>|null */
    private function findFormatted(string $codeOrToken): ?array
    {
        $doc = DB::table('tte_documents')
            ->join('users', 'users.id', '=', 'tte_documents.user_id')
            ->join('activities', 'activities.id', '=', 'tte_documents.activity_id')
            ->where(fn ($q) => $q->where('tte_documents.document_number', $codeOrToken)->orWhere('tte_documents.verification_code', $codeOrToken))
            ->whereIn('tte_documents.tte_status', ['signed', 'revoked'])
            ->select(
                'tte_documents.id',
                'tte_documents.doc_type',
                'tte_documents.document_number as number',
                'tte_documents.tte_status as status',
                'tte_documents.signed_at',
                'tte_documents.revoked_at',
                'tte_documents.revocation_reason as revoke_reason',
                'users.name as participant_name',
                'activities.title as activity_title',
            )
            ->first();

        if (! $doc) {
            return null;
        }

        return [
            'id' => $doc->id,
            'number' => $doc->number,
            'name' => $doc->participant_name,
            'activity' => $doc->activity_title,
            'date' => $doc->signed_at ? substr((string) $doc->signed_at, 0, 10) : '-',
            'doc_type' => $doc->doc_type,
            'doc_type_label' => $this->docTypeLabel((string) $doc->doc_type),
            'status' => $doc->status === 'signed' ? 'Valid' : 'Dicabut',
            'raw_status' => $doc->status,
            'revoke_reason' => $doc->revoke_reason,
        ];
    }

    private function docTypeLabel(string $type): string
    {
        return match ($type) {
            'sertifikat' => 'Sertifikat Pelatihan',
            'surat_pemanggilan' => 'Surat Pemanggilan',
            'surat_tugas' => 'Surat Tugas',
            default => ucfirst(str_replace('_', ' ', $type)),
        };
    }

    private function canViewCertificates(int|string|null $activityId): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        if ($user->hasRole('admin_bgtk')) {
            return true;
        }
        if ($activityId === null) {
            return false;
        }
        $position = CommitteeAccess::position($user, (int) $activityId);

        return in_array($position, ['pj', 'ketua', 'anggota'], true);
    }

    /** Penerbitan, pembuatan ulang, dan penerbitan kembali e-sertifikat. */
    private function canIssueCertificates(int $activityId): bool
    {
        $user = auth()->user();

        return $user !== null
            && ($user->hasRole('admin_bgtk') || CommitteeAccess::canIssueCertificates($user, $activityId));
    }

    public function index(Request $request): Response
    {
        $code = trim((string) $request->query('code', ''));

        return Inertia::render('Certificates/Index', [
            'code' => $code,
            'certificate' => $code === '' ? null : $this->findFormatted($code),
        ]);
    }

    public function verify(Request $r): Response
    {
        $v = $r->validate([
            'code' => 'nullable|string|required_without:number',
            'number' => 'nullable|string|required_without:code',
        ]);
        $code = (string) ($v['code'] ?? $v['number']);

        return Inertia::render('Certificates/Index', [
            'code' => $code,
            'certificate' => $this->findFormatted($code),
        ]);
    }

    public function verifyToken(string $token): Response
    {
        return Inertia::render('Certificates/Index', [
            'code' => $token,
            'certificate' => $this->findFormatted($token),
        ]);
    }

    public function issue(int $application): RedirectResponse
    {
        $app = Application::with('activity')->findOrFail($application);
        $user = auth()->user();
        abort_unless($this->canIssueCertificates($app->activity_id), 403);
        abort_unless($app->status === 'passed', 422, 'Hanya peserta berstatus lulus yang dapat diterbitkan sertifikat.');
        abort_unless($app->activity?->graduation_finalized_at !== null, 422, 'Finalisasi kelulusan terlebih dahulu sebelum menerbitkan sertifikat.');

        DB::transaction(function () use ($app) {
            $lockedApp = Application::whereKey($app->id)->lockForUpdate()->firstOrFail();
            $exists = DB::table('tte_documents')
                ->where('activity_id', $lockedApp->activity_id)
                ->where('application_id', $lockedApp->id)
                ->where('doc_type', 'sertifikat')
                ->where('tte_status', '!=', 'revoked')
                ->exists();
            abort_if($exists, 409, 'Sertifikat peserta ini sudah pernah diajukan.');

            $doc = $this->documents->createCertificate($lockedApp->activity, $lockedApp, auth()->id());

            DB::table('audit_logs')->insert([
                'user_id' => auth()->id(),
                'event' => 'certificate.submitted_for_tte',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                'metadata' => json_encode([
                    'activity_id' => $lockedApp->activity_id,
                    'application_id' => $lockedApp->id,
                    'document_id' => $doc->id,
                    'document_number' => $doc->document_number,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sertifikat masuk ke antrean pembuatan PDF dan tanda tangan (TTE).']);

        return back();
    }

    public function mine(Request $request): Response
    {
        $request->validate(['activity_id' => ['nullable', 'integer']]);
        $userId = $request->user()->id;
        $documents = DB::table('tte_documents')
            ->join('activities', 'activities.id', '=', 'tte_documents.activity_id')
            ->where('tte_documents.user_id', $userId)
            ->when($request->integer('activity_id') ?: null, fn ($q, $activityId) => $q->where('tte_documents.activity_id', $activityId))
            ->where('tte_documents.doc_type', 'sertifikat')
            ->whereIn('tte_documents.tte_status', ['signed', 'revoked', 'pending_tte'])
            ->orderByDesc('tte_documents.id')
            ->get([
                'tte_documents.id', 'tte_documents.activity_id', 'tte_documents.document_number',
                'tte_documents.tte_status', 'tte_documents.signed_at', 'tte_documents.revoked_at',
                'tte_documents.verification_code', 'tte_documents.application_id',
                'activities.title as activity_title',
            ])
            ->map(fn ($doc) => [
                'id' => $doc->id,
                'activity_id' => $doc->activity_id,
                'activity_title' => $doc->activity_title,
                'document_number' => $doc->document_number,
                'tte_status' => $doc->tte_status,
                'signed_at' => $doc->signed_at,
                'revoked_at' => $doc->revoked_at,
                'verification_url' => url('/sertifikat/verifikasi/'.$doc->verification_code),
                'download_url' => '/sertifikat/'.$doc->id.'/unduh',
                'preview_url' => '/sertifikat/'.$doc->id.'/pratinjau',
                'can_download' => $doc->tte_status === 'signed' && $this->hasCompletedFinalEvaluation((int) $doc->activity_id, (string) $userId),
            ]);

        return Inertia::render('Certificates/Mine', ['certificates' => $documents]);
    }

    public function preview(Request $request, int $document): SymfonyResponse
    {
        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        $user = auth()->user();
        $allowed = $this->canViewCertificates($doc->activity_id)
            || ActivityPolicy::hasActiveLeadershipAuthority($user)
            || ($doc->user_id === $user->id && $doc->tte_status === 'signed');
        abort_unless($allowed, 403);

        if ($doc->tte_status === 'signed' && $doc->file_path && Storage::disk('private')->exists($doc->file_path)) {
            $pdf = Storage::disk('private')->get($doc->file_path);
        } else {
            $pdf = $this->documents->pdf($doc);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="pratinjau-'.$doc->id.'.pdf"',
        ]);
    }

    public function regenerate(Request $request, int $document): RedirectResponse
    {
        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        abort_unless($doc->doc_type === 'sertifikat', 404);
        abort_unless($this->canIssueCertificates($doc->activity_id) || ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);
        abort_unless(in_array($doc->tte_status, ['draft', 'pending_tte'], true), 409, 'Dokumen yang sudah ditandatangani atau dicabut tidak dapat dibuat ulang.');

        DB::table('tte_documents')->where('id', $document)->update([
            'render_status' => 'queued',
            'render_error' => null,
            'updated_at' => now(),
        ]);
        RenderDocumentPdf::dispatch($document);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'certificate.rerendered',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['document_id' => $document, 'document_number' => $doc->document_number]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pembuatan ulang PDF sertifikat dijadwalkan.']);

        return back();
    }

    public function sign(Request $request, int $document): SymfonyResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);
        $v = $request->validate([
            'passphrase' => 'required|string|min:6',
            'mode' => 'nullable|in:fake,bsre',
        ]);
        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        abort_unless($doc->doc_type === 'sertifikat', 404);
        $mode = $v['mode'] ?? $this->signing->defaultMode();

        $result = $this->signing->signDocument($document, $v['passphrase'], $mode);
        if (! $result['success']) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'error' => $result['error']], 422);
            }

            return back()->withErrors(['passphrase' => (string) $result['error']]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sertifikat berhasil ditandatangani secara elektronik.']);

        return back();
    }

    public function revoke(Request $request, int $document): RedirectResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);
        $v = $request->validate(['reason' => 'required|string|max:1000']);
        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        abort_unless($doc->doc_type === 'sertifikat', 404);

        DB::transaction(function () use ($request, $document, $v) {
            $locked = DB::table('tte_documents')->where('id', $document)->lockForUpdate()->firstOrFail();
            abort_unless($locked->tte_status === 'signed', 409, 'Hanya sertifikat yang sudah ditandatangani yang dapat dicabut.');

            DB::table('tte_documents')->where('id', $document)->update([
                'tte_status' => 'revoked',
                'revoked_by' => auth()->id(),
                'revoked_at' => now(),
                'revocation_reason' => $v['reason'],
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => auth()->id(),
                'event' => 'certificate.revoked',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'metadata' => json_encode([
                    'document_id' => $locked->id,
                    'document_number' => $locked->document_number,
                    'reason' => $v['reason'],
                ]),
                'before_values' => json_encode(['tte_status' => 'signed']),
                'after_values' => json_encode(['tte_status' => 'revoked', 'revocation_reason' => $v['reason']]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $committeeIds = DB::table('activity_committees')
                ->where('activity_id', $locked->activity_id)
                ->pluck('user_id')
                ->all();
            $recipients = array_values(array_unique(array_filter(array_merge([$locked->user_id], $committeeIds))));
            app(NotificationDispatchService::class)->send(
                $recipients,
                $locked->activity_id,
                'certificate.revoked',
                'Sertifikat dicabut',
                'Sertifikat '.$locked->document_number.' telah dicabut. Alasan: '.$v['reason'],
            );
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sertifikat berhasil dicabut.']);

        return back();
    }

    public function reissue(Request $request, int $document): RedirectResponse
    {
        $original = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        abort_unless($original->doc_type === 'sertifikat', 404);
        $user = auth()->user();
        $allowed = $this->canIssueCertificates($original->activity_id)
            || ActivityPolicy::hasActiveLeadershipAuthority($user);
        abort_unless($allowed, 403);
        abort_unless($original->tte_status === 'revoked', 409, 'Hanya sertifikat yang sudah dicabut yang dapat diterbitkan ulang.');

        $v = $request->validate(['reason' => 'nullable|string|max:1000']);

        DB::transaction(function () use ($request, $original, $v) {
            $lockedApp = Application::whereKey($original->application_id)->lockForUpdate()->firstOrFail();

            $activeExists = DB::table('tte_documents')
                ->where('activity_id', $lockedApp->activity_id)
                ->where('application_id', $lockedApp->id)
                ->where('doc_type', 'sertifikat')
                ->where('tte_status', '!=', 'revoked')
                ->exists();
            abort_if($activeExists, 409, 'Peserta sudah memiliki sertifikat aktif.');

            $newDoc = $this->documents->createCertificate($lockedApp->activity, $lockedApp, auth()->id(), $original->id);

            DB::table('audit_logs')->insert([
                'user_id' => auth()->id(),
                'event' => 'certificate.reissued',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'metadata' => json_encode([
                    'activity_id' => $lockedApp->activity_id,
                    'application_id' => $lockedApp->id,
                    'original_document_id' => $original->id,
                    'original_document_number' => $original->document_number,
                    'new_document_id' => $newDoc->id,
                    'new_document_number' => $newDoc->document_number,
                    'reason' => $v['reason'] ?? null,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sertifikat baru berhasil dibuat dengan nomor dan kode verifikasi baru.']);

        return back();
    }

    public function download(Request $request, int $document): SymfonyResponse
    {
        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        $user = auth()->user();
        $allowed = $doc->user_id === $user->id
            || $this->canViewCertificates($doc->activity_id)
            || ActivityPolicy::hasActiveLeadershipAuthority($user);
        abort_unless($allowed, 403);

        if ($doc->tte_status !== 'signed') {
            abort_unless(
                $doc->tte_status === 'pending_tte'
                    && $doc->doc_type === 'sertifikat'
                    && ActivityPolicy::hasActiveLeadershipAuthority($user),
                422,
                'Sertifikat belum diterbitkan atau sudah dicabut.',
            );

            DB::table('audit_logs')->insert([
                'user_id' => auth()->id(),
                'event' => 'certificate.downloaded',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'metadata' => json_encode(['document_id' => $document, 'document_number' => $doc->document_number]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response($this->documents->pdf($doc), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.str_replace('/', '-', $doc->document_number).'.pdf"',
            ]);
        }

        if ($doc->doc_type === 'sertifikat' && $doc->user_id === $user->id && ! $this->hasCompletedFinalEvaluation((int) $doc->activity_id, (string) $user->id)) {
            abort(422, 'Selesaikan evaluasi akhir (survei) terlebih dahulu sebelum mengunduh sertifikat.');
        }
        abort_unless($doc->file_path && Storage::disk('private')->exists($doc->file_path), 404);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'certificate.downloaded',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['document_id' => $document, 'document_number' => $doc->document_number]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $filename = str_replace('/', '-', $doc->document_number).'.pdf';

        return Storage::disk('private')->download($doc->file_path, $filename);
    }

    public function hasCompletedFinalEvaluation(int $activityId, string $userId): bool
    {
        $surveyIds = DB::table('assessments')
            ->where('activity_id', $activityId)
            ->where('type', 'survey')
            ->where('status', '!=', 'draft')
            ->pluck('id');

        if ($surveyIds->isEmpty()) {
            return true;
        }

        $completed = DB::table('survey_completions')
            ->where('user_id', $userId)
            ->whereIn('assessment_id', $surveyIds)
            ->distinct()
            ->count('assessment_id');

        return $completed >= $surveyIds->count();
    }
}
