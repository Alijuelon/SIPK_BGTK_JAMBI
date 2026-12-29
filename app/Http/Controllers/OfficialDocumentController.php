<?php

namespace App\Http\Controllers;

use App\Jobs\RenderDocumentPdf;
use App\Models\Activity;
use App\Policies\ActivityPolicy;
use App\Services\ManualSigner;
use App\Services\OfficialDocumentService;
use App\Services\TteSigningService;
use App\Support\CommitteeAccess;
use App\Support\ParticipantStatus;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class OfficialDocumentController extends Controller
{
    private function committee(Activity $activity): void
    {
        $user = auth()->user();
        abort_unless(
            $user->hasRole('admin_bgtk')
            || CommitteeAccess::hasAnyPosition($user, $activity->id, ['pj', 'ketua']),
            403,
            'Surat resmi hanya dapat dikelola oleh PJ atau Ketua panitia.',
        );
    }

    private function canViewDocument(object $doc): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        if ($doc->user_id === $user->id && $doc->tte_status === 'signed') {
            return true;
        }
        if ($user->hasRole('admin_bgtk')) {
            return true;
        }
        if (ActivityPolicy::hasActiveLeadershipAuthority($user)) {
            return true;
        }

        return in_array(CommitteeAccess::position($user, (int) $doc->activity_id), ['ketua', 'pj'], true);
    }

    public function index(Request $request, Activity $activity): Response|JsonResponse
    {
        $this->committee($activity);

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            $documents = DB::table('tte_documents')
                ->leftJoin('users', 'users.id', '=', 'tte_documents.user_id')
                ->where('tte_documents.activity_id', $activity->id)
                ->latest('tte_documents.id')
                ->select('tte_documents.*', 'users.name as recipient_name')
                ->get();

            return response()->json([
                'documents' => $documents->map(fn ($doc) => [
                    'id' => $doc->id,
                    'document_number' => $doc->document_number,
                    'doc_type' => $doc->doc_type,
                    'tte_status' => $doc->tte_status,
                    'review_status' => $doc->review_status,
                    'sinde_number' => $doc->sinde_number,
                    'created_at' => $doc->created_at,
                    'recipient_name' => $doc->recipient_name,
                ])->values(),
            ]);
        }

        return Inertia::render('OfficialDocuments/Index', $this->payload($activity));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Activity $activity): array
    {
        $this->committee($activity);

        $documents = DB::table('tte_documents')
            ->leftJoin('users', 'users.id', '=', 'tte_documents.user_id')
            ->where('tte_documents.activity_id', $activity->id)
            ->latest('tte_documents.id')
            ->select('tte_documents.*', 'users.name as recipient_name')
            ->get();

        $recipients = $this->recipients($activity);

        $applications = DB::table('applications')
            ->join('users', 'users.id', '=', 'applications.user_id')
            ->where('applications.activity_id', $activity->id)
            ->whereIn('applications.status', ['selected', 'confirmed', 'active_participant', 'passed'])
            ->orderBy('users.name')
            ->get(['applications.id', 'applications.status', 'users.name'])
            ->map(fn ($row) => [
                'value' => (string) $row->id,
                'label' => $row->name.' — '.(ParticipantStatus::LABELS[$row->status] ?? $row->status),
            ])
            ->values()
            ->all();

        return [
            'activity' => $activity,
            'documents' => $documents,
            'canReview' => auth()->user()?->hasRole('admin_bgtk') ?? false,
            'recipients' => $recipients,
            'applications' => $applications,
        ];
    }

    /**
     * Calon penerima surat beserta kelompoknya, agar pilihan sesuai jenis surat.
     *
     * @return list<array{value: string, label: string, groups: list<string>}>
     */
    private function recipients(Activity $activity): array
    {
        $groups = [
            'panitia' => DB::table('activity_committees')->where('activity_id', $activity->id)->pluck('user_id'),
            'peserta' => DB::table('applications')->where('activity_id', $activity->id)->whereNotIn('status', ['draft', 'rejected', 'withdrawn'])->pluck('user_id'),
            'fasilitator' => DB::table('user_roles')->where('role', 'fasilitator')->pluck('user_id')
                ->merge(DB::table('class_sessions')->where('activity_id', $activity->id)->whereNotNull('facilitator_id')->pluck('facilitator_id')),
            'pimpinan' => DB::table('user_roles')->whereIn('role', ['pimpinan', 'admin_bgtk'])->pluck('user_id'),
        ];

        return DB::table('users')
            ->whereIn('id', collect($groups)->flatten()->unique()->values())
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn ($user) => [
                'value' => (string) $user->id,
                'label' => $user->name.' ('.$user->email.')',
                'groups' => array_keys(array_filter($groups, fn ($ids) => $ids->contains($user->id))),
            ])
            ->all();
    }

    public function create(Request $request, Activity $activity, OfficialDocumentService $service): RedirectResponse
    {
        $this->committee($activity);
        $v = $request->validate([
            'type' => 'required|in:surat_pemanggilan,surat_tugas,surat_undangan,sk_panitia,surat_permohonan_narasumber',
            'user_id' => 'required_unless:type,surat_pemanggilan|nullable|exists:users,id',
            'application_id' => 'required_if:type,surat_pemanggilan|nullable|exists:applications,id',
            'values' => 'nullable|array',
            'sinde_number' => 'nullable|string|max:255',
        ]);
        $values = $v['values'] ?? [];
        if (! empty($v['sinde_number'])) {
            $values['sinde_number'] = $v['sinde_number'];
        }

        $applicationId = isset($v['application_id']) ? (int) $v['application_id'] : null;
        $userId = (string) ($v['user_id'] ?? '');
        if ($v['type'] !== 'surat_pemanggilan') {
            $recipient = collect($this->recipients($activity))->firstWhere('value', $userId);
            if ($recipient === null || ($v['type'] === 'surat_permohonan_narasumber' && ! in_array('fasilitator', $recipient['groups'], true))) {
                throw ValidationException::withMessages(['user_id' => $v['type'] === 'surat_permohonan_narasumber'
                    ? 'Surat permohonan narasumber hanya dapat ditujukan kepada fasilitator.'
                    : 'Penerima harus terkait dengan kegiatan ini.']);
            }
        }

        $document = $service->create($activity, $v['type'], $userId, $values, $applicationId);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draf surat dibuat dengan nomor '.data_get($document, 'document_number').'.']);

        return back()->with('document', $document);
    }

    public function submit(Request $request, int $document): RedirectResponse
    {
        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        $this->committee(Activity::findOrFail($doc->activity_id));
        abort_unless($doc->tte_status === 'draft', 409, 'Dokumen sudah diajukan.');
        abort_unless($doc->review_status === 'approved', 422, 'Dokumen harus ditinjau dan disetujui Operator Persuratan sebelum diajukan TTE.');
        abort_unless($doc->paraf_at !== null, 422, 'Dokumen harus diparaf terlebih dahulu sebelum diajukan TTE.');

        DB::table('tte_documents')->where('id', $document)->update([
            'tte_status' => 'pending_tte',
            'submitted_at' => now(),
            'submitted_by' => auth()->id(),
            'locked_at' => now(),
            'render_status' => 'queued',
            'updated_at' => now(),
        ]);
        RenderDocumentPdf::dispatch($document);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'official_document.submitted_for_tte',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['document_id' => $document, 'document_number' => $doc->document_number, 'doc_type' => $doc->doc_type]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen diajukan ke antrean tanda tangan (TTE).']);

        return back();
    }

    /**
     * B2: tinjauan kelengkapan dokumen oleh Admin BGTK.
     */
    public function review(Request $request, int $document): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($user->hasRole('admin_bgtk'), 403);

        $v = $request->validate([
            'review_status' => 'required|in:approved,needs_revision',
            'review_note' => 'nullable|required_if:review_status,needs_revision|string|max:500',
        ]);

        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        abort_unless(in_array($doc->tte_status, ['draft'], true), 409, 'Dokumen sudah diajukan atau ditandatangani.');

        $update = [
            'review_status' => $v['review_status'],
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'review_note' => $v['review_note'] ?? null,
            'updated_at' => now(),
        ];
        if ($v['review_status'] === 'needs_revision') {
            $update['paraf_by'] = null;
            $update['paraf_at'] = null;
            $update['paraf_note'] = null;
        }

        DB::table('tte_documents')->where('id', $document)->update($update);

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'official_document.reviewed',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['document_id' => $document, 'review_status' => $v['review_status']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tinjauan dokumen disimpan.']);

        return back();
    }

    /**
     * B2: paraf berjenjang sebelum dokumen diajukan ke antrean TTE Pimpinan.
     */
    public function paraf(Request $request, int $document): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($user->hasRole('admin_bgtk'), 403);

        $v = $request->validate([
            'paraf_note' => 'nullable|string|max:500',
        ]);

        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        abort_unless($doc->tte_status === 'draft', 409, 'Dokumen sudah diajukan atau ditandatangani.');
        abort_unless($doc->review_status === 'approved', 422, 'Dokumen harus disetujui pada tahap tinjauan sebelum diparaf.');

        DB::table('tte_documents')->where('id', $document)->update([
            'paraf_by' => $user->id,
            'paraf_at' => now(),
            'paraf_note' => $v['paraf_note'] ?? null,
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'official_document.parafed',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['document_id' => $document, 'document_number' => $doc->document_number]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen diparaf dan siap diajukan TTE.']);

        return back();
    }

    /**
     * Distribusi dokumen resmi yang sudah ditandatangani secara elektronik.
     */
    public function distribute(Request $request, int $document): RedirectResponse
    {
        $user = auth()->user();
        abort_unless($user->hasRole('admin_bgtk'), 403);

        $v = $request->validate([
            'distribution_note' => 'nullable|string|max:500',
            'classification_code' => 'nullable|string|max:30',
        ]);

        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        abort_unless($doc->tte_status === 'signed', 422, 'Dokumen harus ditandatangani (TTE) sebelum didistribusikan.');

        DB::table('tte_documents')->where('id', $document)->update([
            'distributed_at' => now(),
            'distribution_note' => $v['distribution_note'] ?? null,
            'classification_code' => $v['classification_code'] ?? $doc->classification_code,
            'updated_at' => now(),
        ]);

        DB::table('outgoing_mail_registers')
            ->where('tte_document_id', $document)
            ->update([
                'classification_code' => $v['classification_code'] ?? $doc->classification_code,
                'updated_at' => now(),
            ]);

        DB::table('audit_logs')->insert([
            'user_id' => $user->id,
            'event' => 'official_document.distributed',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode([
                'document_id' => $document,
                'document_number' => $doc->document_number,
                'classification_code' => $v['classification_code'] ?? $doc->classification_code,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen resmi ditandai terdistribusi.']);

        return back();
    }

    public function preview(int $document, OfficialDocumentService $service): SymfonyResponse
    {
        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        abort_unless($this->canViewDocument($doc), 403);

        if ($doc->tte_status === 'signed' && $doc->file_path && Storage::disk('private')->exists($doc->file_path)) {
            $pdf = Storage::disk('private')->get($doc->file_path);
        } else {
            $pdf = $service->pdf($doc);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="pratinjau-'.$doc->id.'.pdf"',
        ]);
    }

    public function batch(Request $request, TteSigningService $signing): JsonResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);
        $v = $request->validate([
            'documents' => 'required|array|min:1|max:10',
            'documents.*' => 'integer|exists:tte_documents,id',
            'passphrase' => 'required|string|min:6',
            'mode' => 'nullable|in:fake,bsre',
        ]);
        $mode = $v['mode'] ?? $signing->defaultMode();
        $result = $signing->batchSign($v['documents'], $v['passphrase'], $mode, (string) auth()->id());

        return response()->json($result);
    }

    public function queue(Request $request): Response
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);
        $filters = $request->validate([
            'doc_type' => 'nullable|in:sertifikat,surat_pemanggilan,surat_tugas,surat_undangan,sk_panitia,surat_permohonan_narasumber',
            'activity_id' => 'nullable|integer',
        ]);

        $query = DB::table('tte_documents')
            ->join('activities', 'activities.id', '=', 'tte_documents.activity_id')
            ->leftJoin('users', 'users.id', '=', 'tte_documents.user_id')
            ->where('tte_documents.tte_status', 'pending_tte')
            ->when(! empty($filters['doc_type']), fn ($q) => $q->where('tte_documents.doc_type', $filters['doc_type']))
            ->when(! empty($filters['activity_id']), fn ($q) => $q->where('tte_documents.activity_id', $filters['activity_id']))
            ->select(
                'tte_documents.*',
                'activities.title as activity_title',
                'users.name as recipient_name',
            )
            ->latest('tte_documents.id');

        $documents = $query->get();
        $activities = DB::table('activities')
            ->whereIn('id', DB::table('tte_documents')->where('tte_status', 'pending_tte')->select('activity_id'))
            ->orderBy('title')
            ->get(['id', 'title']);

        $batches = DB::table('document_signing_batches')->latest('id')->limit(10)->get();

        $issuedDocuments = DB::table('tte_documents')
            ->join('activities', 'activities.id', '=', 'tte_documents.activity_id')
            ->leftJoin('users', 'users.id', '=', 'tte_documents.user_id')
            ->where('tte_documents.doc_type', 'sertifikat')
            ->whereIn('tte_documents.tte_status', ['signed', 'revoked'])
            ->select(
                'tte_documents.id',
                'tte_documents.activity_id',
                'tte_documents.doc_type',
                'tte_documents.document_number',
                'tte_documents.tte_status',
                'tte_documents.revocation_reason',
                'activities.title as activity_title',
                'users.name as recipient_name',
            )
            ->latest('tte_documents.id')
            ->limit(25)
            ->get();

        return Inertia::render('OfficialDocuments/Signer', [
            'documents' => $documents,
            'activities' => $activities,
            'batches' => $batches,
            'issuedDocuments' => $issuedDocuments,
            'filters' => [
                'doc_type' => $filters['doc_type'] ?? '',
                'activity_id' => $filters['activity_id'] ?? '',
            ],
            'modes' => app()->environment(['local', 'testing']) ? ['fake', 'bsre'] : ['bsre'],
        ]);
    }

    public function sign(Request $request, OfficialDocumentService $service, TteSigningService $signing, int $document): JsonResponse|RedirectResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);
        $v = $request->validate([
            'passphrase' => 'required|string|min:6',
            'mode' => 'nullable|in:fake,bsre',
        ]);
        $mode = $v['mode'] ?? $signing->defaultMode();

        $result = $signing->signDocument($document, $v['passphrase'], $mode);
        if ($request->expectsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }
        if (! $result['success']) {
            return back()->withErrors(['passphrase' => (string) $result['error']]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen berhasil ditandatangani.']);

        return back();
    }

    public function manualZip(Request $request, ManualSigner $signer, TteSigningService $signing): JsonResponse
    {
        abort_unless(ActivityPolicy::hasActiveLeadershipAuthority(auth()->user()), 403);
        $v = $request->validate(['zip' => 'required|file|mimes:zip|max:51200']);
        $documents = DB::table('tte_documents')->where('tte_status', 'pending_tte')->get();
        $byNumber = [];
        foreach ($documents as $candidate) {
            $byNumber[str_replace(['/', '\\'], '-', (string) $candidate->document_number)] = $candidate;
        }
        $result = $signer->inspectZip($v['zip']->getRealPath(), $documents->pluck('document_number')->all());
        $signed = 0;
        foreach ($result['matched'] as $name) {
            $number = pathinfo($name, PATHINFO_FILENAME);
            $doc = $byNumber[str_replace(['/', '\\'], '-', $number)] ?? null;
            if (! $doc) {
                continue;
            }
            $content = $signer->contentFromZip($v['zip']->getRealPath(), $name);
            $signedResult = $signing->signManual($doc->id, $content);
            if ($signedResult['success']) {
                $signed++;
            }
        }

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'official_document.manual_batch_signed',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode([
                'mode' => 'manual',
                'matched_count' => count($result['matched']),
                'signed_count' => $signed,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(array_merge($result, ['signed_count' => $signed]));
    }

    /**
     * Surat & SPD milik pengguna yang sudah bertanda tangan elektronik.
     */
    public function mine(): Response
    {
        $user = auth()->user();

        $documents = DB::table('tte_documents')
            ->join('activities', 'activities.id', '=', 'tte_documents.activity_id')
            ->where('tte_documents.user_id', $user->id)
            ->where('tte_documents.tte_status', 'signed')
            ->orderByDesc('tte_documents.id')
            ->get([
                'tte_documents.id',
                'tte_documents.doc_type',
                'tte_documents.document_number',
                'tte_documents.sinde_number',
                'tte_documents.distributed_at',
                'tte_documents.signed_at',
                'tte_documents.tte_status',
                'activities.id as activity_id',
                'activities.title as activity_title',
            ]);

        $spdItems = DB::table('nominative_items')
            ->join('nominative_lists', 'nominative_lists.id', '=', 'nominative_items.list_id')
            ->join('activities', 'activities.id', '=', 'nominative_lists.activity_id')
            ->where('nominative_items.user_id', $user->id)
            ->orderByDesc('nominative_lists.id')
            ->get([
                'nominative_items.id',
                'nominative_items.recipient_type',
                'nominative_items.gross_amount',
                'nominative_items.net_amount',
                'nominative_lists.status as list_status',
                'activities.id as activity_id',
                'activities.title as activity_title',
            ]);

        return Inertia::render('OfficialDocuments/Mine', [
            'documents' => $documents,
            'spdItems' => $spdItems,
        ]);
    }

    /**
     * Registrasi balik nomor SINDE/SRIKANDI dan unggah PDF sah hasil TTE.
     */
    public function registerSinde(Request $request, int $document): RedirectResponse
    {
        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        abort_unless($request->user()?->hasRole('admin_bgtk') ?? false, 403);
        abort_unless($doc->tte_status === 'signed', 422, 'Hanya dokumen yang sudah ditandatangani (TTE) yang dapat diregistrasikan ke SINDE.');

        $validated = $request->validate([
            'sinde_number' => ['required', 'string', 'max:255'],
            'file' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $path = $doc->sinde_file_path;
        if ($request->hasFile('file')) {
            $newPath = $request->file('file')->store('sinde/'.$doc->activity_id, 'private');
            if ($path && $path !== $newPath && Storage::disk('private')->exists($path)) {
                Storage::disk('private')->delete($path);
            }
            $path = $newPath;
        }

        DB::table('tte_documents')->where('id', $document)->update([
            'sinde_number' => $validated['sinde_number'],
            'sinde_registered_at' => now(),
            'sinde_file_path' => $path,
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()?->id,
            'event' => 'official_document.sinde_registered',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode([
                'document_id' => $document,
                'document_number' => $doc->document_number,
                'sinde_number' => $validated['sinde_number'],
                'has_file' => $path !== null,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Nomor dan berkas SINDE disimpan; surat siap diunduh peserta/panitia.']);

        return back();
    }

    public function download(Request $request, int $document, OfficialDocumentService $service): SymfonyResponse
    {
        $doc = DB::table('tte_documents')->where('id', $document)->firstOrFail();
        abort_unless($this->canViewDocument($doc), 403);

        $isSigned = $doc->tte_status === 'signed';
        abort_unless(
            $isSigned || ($doc->tte_status === 'pending_tte' && ActivityPolicy::hasActiveLeadershipAuthority($request->user())),
            422,
            'Menunggu tanda tangan.',
        );

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'official_document.downloaded',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['document_id' => $document, 'document_number' => $doc->document_number]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $filename = str_replace('/', '-', $doc->document_number).'.pdf';

        if (! $isSigned) {
            return response($service->pdf($doc), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        }

        $path = $doc->sinde_file_path && Storage::disk('private')->exists((string) $doc->sinde_file_path)
            ? (string) $doc->sinde_file_path
            : $doc->file_path;
        abort_unless($path && Storage::disk('private')->exists($path), 404);

        return Storage::disk('private')->download($path, $filename);
    }

    public function format(Request $request, Activity $activity, string $type): SymfonyResponse
    {
        abort_unless(in_array($type, ['biodata_peserta', 'rubrik_penilaian'], true), 404);
        $this->committee($activity);

        if ($type === 'biodata_peserta') {
            $applicationId = $request->integer('application');
            $profile = null;
            $user = null;
            $financial = null;
            if ($applicationId) {
                $app = DB::table('applications')->where('id', $applicationId)->where('activity_id', $activity->id)->first();
                abort_if(! $app, 404);
                $profile = DB::table('application_profiles')->where('application_id', $app->id)->first();
                $user = DB::table('users')->where('id', $app->user_id)->first();
                $financial = DB::table('financial_profiles')->where('user_id', $app->user_id)->first();
            }
            $gtk = $user ? DB::table('gtk_profiles')->leftJoin('schools', 'schools.id', '=', 'gtk_profiles.school_id')->where('gtk_profiles.user_id', $user->id)->select('gtk_profiles.*', 'schools.name as school_name')->first() : null;
            $rows = [
                'Nama Lengkap' => $user?->name ?? $profile?->name ?? '',
                'NIP' => $gtk?->nip ?: '-',
                'NIK (masked)' => $this->maskedNik(data_get($profile, 'nik_encrypted') ?? data_get($gtk, 'nik_encrypted')),
                'Status Kepegawaian' => $profile?->asn_status ?: ($gtk?->employment_status ?: '-'),
                'Pangkat/Golongan' => $profile?->grade ?: ($gtk?->rank_grade ?: '-'),
                'Jabatan' => $gtk?->position ?: '-',
                'Instansi/Sekolah' => $profile?->school ?: ($gtk?->school_name ?: '-'),
                'Jenjang' => $profile?->level ?: '-',
                'Wilayah' => $profile?->region ?: '-',
                'Rekening (masked)' => $financial?->account_number_masked ?? $profile?->account_masked ?? '-',
                'NPWP (masked)' => $financial?->npwp_masked ?? $profile?->tax_id_masked ?? '-',
                'Status Verifikasi Profil' => ['valid' => 'Valid', 'unverified' => 'Belum diverifikasi', 'needs_revision' => 'Perlu revisi'][$financial?->verification_status ?? 'unverified'] ?? $financial->verification_status,
            ];
            $body = '';
            foreach ($rows as $label => $value) {
                $body .= '<tr><td style="width:35%">'.e($label).'</td><td>'.e((string) $value).'</td></tr>';
            }
            $title = 'FORMAT BIODATA PESERTA (SPJ)';
            $note = 'Format baku biodata peserta SPJ. Data sensitif ditampilkan dalam bentuk masked; verifikasi berkas asli dilakukan oleh Panitia Keuangan.';
            $table = '<table><tr><th colspan="2">Identitas Peserta</th></tr>'.$body.'</table>';
        } else {
            $pre = (int) (DB::table('activity_score_settings')->where('activity_id', $activity->id)->value('pre_test_weight') ?? 20);
            $post = (int) (DB::table('activity_score_settings')->where('activity_id', $activity->id)->value('post_test_weight') ?? 40);
            $task = (int) (DB::table('activity_score_settings')->where('activity_id', $activity->id)->value('task_weight') ?? 40);
            $title = 'RUBRIK PENILAIAN BAKU';
            $note = 'Rubrik mengikuti bobot pengaturan nilai kegiatan. Ambang kelulusan dan kehadiran mengikuti konfigurasi kegiatan.';
            $table = '<table><tr><th>Komponen</th><th>Bobot</th><th>Keterangan</th></tr>'
                .'<tr><td>Pre-test</td><td>'.$pre.'%</td><td>Nilai pre-test peserta</td></tr>'
                .'<tr><td>Post-test</td><td>'.$post.'%</td><td>Nilai post-test peserta</td></tr>'
                .'<tr><td>Tugas/Evaluasi</td><td>'.$task.'%</td><td>Rata-rata tugas</td></tr>'
                .'<tr><td>Kehadiran minimum</td><td>'.$activity->minimum_attendance.'%</td><td>Syarat kelulusan</td></tr>'
                .'<tr><td>Nilai kelulusan</td><td>'.$activity->passing_score.'</td><td>Ambang lulus</td></tr>'
                .'<tr><td>Predikat A</td><td>90-100</td><td>Sangat Baik</td></tr>'
                .'<tr><td>Predikat B</td><td>80-89</td><td>Baik</td></tr>'
                .'<tr><td>Predikat C</td><td>70-79</td><td>Cukup</td></tr>'
                .'<tr><td>Predikat D</td><td>&lt; 70</td><td>Perlu Peningkatan</td></tr>'
                .'</table>';
        }

        $activityTitle = e((string) $activity->title);
        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17233C}h1{font-size:15px;text-align:center}table{width:100%;border-collapse:collapse;margin-top:10px}th,td{border:1px solid #CBD5E1;padding:5px 7px;text-align:left}th{background:#EFF6FF}.note{margin-top:14px;font-size:10px;color:#475569}</style></head><body>'
            .'<h1>'.$title.'</h1><p style="text-align:center">'.$activityTitle.'</p>'.$table.'<p class="note">'.e($note).'</p></body></html>';

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'official_document.format_downloaded',
            'ip_address' => $request->ip(),
            'metadata' => json_encode(['activity_id' => $activity->id, 'type' => $type]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response(Pdf::loadHTML($html)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$type.'-'.$activity->id.'.pdf"',
        ]);
    }

    private function maskedNik(?string $encrypted): string
    {
        if (! $encrypted) {
            return '-';
        }
        try {
            $nik = Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return '-';
        }

        return str_repeat('*', max(0, strlen($nik) - 4)).substr($nik, -4);
    }
}
