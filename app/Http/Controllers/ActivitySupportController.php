<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use App\Policies\ActivityPolicy;
use App\Support\CommitteeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ActivitySupportController
{
    /** @var list<string> */
    private const DOCUMENT_CATEGORIES = ['kak', 'tor', 'rab', 'dokumentasi', 'spj'];

    /** @var array<int, string> */
    private const LOGISTIC_CATEGORIES = ['ruangan', 'konsumsi'];

    /** @var array<string, string> */
    private const ALLOWED_MIMES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];

    private const MAX_BYTES = 10 * 1024 * 1024;

    private function canManage(Request $request, Activity $activity): bool
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return false;
        }

        return $user->hasRole('admin_bgtk') || CommitteeAccess::canManageOperations($user, $activity->id);
    }

    private function canManageRab(Request $request, Activity $activity): bool
    {
        $user = $request->user();

        return $user instanceof User
            && ($user->hasRole('admin_bgtk') || CommitteeAccess::canManageRab($user, $activity->id));
    }

    private function canManageRecords(Request $request, Activity $activity): bool
    {
        $user = $request->user();

        return $user instanceof User
            && ($user->hasRole('admin_bgtk') || CommitteeAccess::canManageFieldRecords($user, $activity->id));
    }

    /** @return list<string> */
    private function manageableCategories(Request $request, Activity $activity): array
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return [];
        }

        return $user->hasRole('admin_bgtk')
            ? self::DOCUMENT_CATEGORIES
            : CommitteeAccess::manageableDocumentCategories($user, $activity->id);
    }

    /** @return list<string> */
    private function reviewableCategories(Request $request, Activity $activity): array
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return [];
        }

        return $user->hasRole('admin_bgtk') || ActivityPolicy::hasActiveLeadershipAuthority($user)
            ? self::DOCUMENT_CATEGORIES
            : CommitteeAccess::reviewableDocumentCategories($user, $activity->id);
    }

    /** RAB tidak dibuka untuk Anggota panitia maupun fasilitator. */
    private function canViewRab(Request $request, Activity $activity): bool
    {
        $user = $request->user();

        return $user instanceof User
            && ($user->hasRole('admin_bgtk')
                || ActivityPolicy::hasActiveLeadershipAuthority($user)
                || CommitteeAccess::canViewRab($user, $activity->id));
    }

    private function canView(Request $request, Activity $activity): bool
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return false;
        }

        return $this->canManage($request, $activity)
            || CommitteeAccess::canViewOperations($user, $activity->id)
            || CommitteeAccess::isActivityFacilitator($user, $activity->id)
            || ActivityPolicy::hasActiveLeadershipAuthority($user);
    }

    public function index(Request $request, Activity $activity): Response
    {
        return Inertia::render('Panitia/Operations', $this->payload($request, $activity));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Request $request, Activity $activity): array
    {
        abort_unless($this->canView($request, $activity), 403);

        $canViewRab = $this->canViewRab($request, $activity);
        $manageableCategories = $this->manageableCategories($request, $activity);
        $reviewableCategories = $this->reviewableCategories($request, $activity);

        $documents = DB::table('activity_documents')
            ->when(! $canViewRab, fn ($query) => $query->where('activity_documents.category', '!=', 'rab'))
            ->leftJoin('users', 'users.id', '=', 'activity_documents.uploaded_by')
            ->leftJoin('users as reviewers', 'reviewers.id', '=', 'activity_documents.reviewed_by')
            ->where('activity_documents.activity_id', $activity->id)
            ->orderByDesc('activity_documents.id')
            ->get([
                'activity_documents.id',
                'activity_documents.category',
                'activity_documents.title',
                'activity_documents.notes',
                'activity_documents.original_name',
                'activity_documents.mime',
                'activity_documents.size',
                'activity_documents.sha256',
                'activity_documents.review_status',
                'activity_documents.reviewed_at',
                'activity_documents.review_note',
                'activity_documents.created_at',
                'users.name as uploader_name',
                'reviewers.name as reviewer_name',
            ]);

        $logistics = DB::table('activity_logistics')
            ->leftJoin('users', 'users.id', '=', 'activity_logistics.created_by')
            ->where('activity_logistics.activity_id', $activity->id)
            ->orderBy('activity_logistics.category')
            ->orderBy('activity_logistics.id')
            ->get([
                'activity_logistics.id',
                'activity_logistics.category',
                'activity_logistics.item_name',
                'activity_logistics.quantity',
                'activity_logistics.unit',
                'activity_logistics.notes',
                'activity_logistics.is_ready',
                'activity_logistics.created_at',
                'users.name as creator_name',
            ]);

        $rabItems = $canViewRab
            ? DB::table('activity_rab_items')
                ->where('activity_id', $activity->id)
                ->orderBy('id')
                ->get()
            : collect();

        $minutes = DB::table('activity_minutes')
            ->leftJoin('users', 'users.id', '=', 'activity_minutes.signed_by')
            ->leftJoin('class_sessions', 'class_sessions.id', '=', 'activity_minutes.class_session_id')
            ->where('activity_minutes.activity_id', $activity->id)
            ->orderByDesc('activity_minutes.id')
            ->get([
                'activity_minutes.id',
                'activity_minutes.type',
                'activity_minutes.title',
                'activity_minutes.content',
                'activity_minutes.class_session_id',
                'activity_minutes.signed_at',
                'activity_minutes.created_at',
                'users.name as signer_name',
                'class_sessions.title as session_title',
            ]);

        $sessions = DB::table('class_sessions')
            ->where('activity_id', $activity->id)
            ->orderBy('starts_at')
            ->get(['id', 'title', 'starts_at', 'ends_at']);

        $attendees = DB::table('session_attendees')
            ->join('users', 'users.id', '=', 'session_attendees.user_id')
            ->join('class_sessions', 'class_sessions.id', '=', 'session_attendees.class_session_id')
            ->where('class_sessions.activity_id', $activity->id)
            ->orderBy('session_attendees.id')
            ->get([
                'session_attendees.id',
                'session_attendees.class_session_id',
                'session_attendees.user_id',
                'session_attendees.attendee_type',
                'session_attendees.status',
                'session_attendees.note',
                'users.name as user_name',
            ]);

        $staffOptions = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->whereIn('role', ['panitia', 'fasilitator']))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => (string) $user->id, 'name' => (string) $user->name])
            ->all();

        return [
            'activity' => $activity->only(['id', 'title', 'status']),
            'documents' => $documents,
            'logistics' => $logistics,
            'rabItems' => $rabItems,
            'rabTotal' => (float) $rabItems->sum('total'),
            'minutes' => $minutes,
            'sessions' => $sessions,
            'attendees' => $attendees,
            'staffOptions' => $staffOptions,
            'canManage' => $this->canManage($request, $activity),
            'canManageRab' => $this->canManageRab($request, $activity),
            'canViewRab' => $canViewRab,
            'canManageRecords' => $this->canManageRecords($request, $activity),
            'manageableCategories' => $manageableCategories,
            'reviewableCategories' => $reviewableCategories,
            'canReview' => $reviewableCategories !== [],
            'canSignMinute' => $request->user()?->hasRole('admin_bgtk') === true
                || CommitteeAccess::canSignMinute($request->user(), $activity->id),
            'canManageSpj' => in_array('spj', $manageableCategories, true),
            'canViewLetters' => $request->user()?->hasRole('admin_bgtk') === true
                || CommitteeAccess::canManageLetters($request->user(), $activity->id),
        ];
    }

    public function uploadDocument(Request $request, Activity $activity): RedirectResponse
    {
        $manageable = $this->manageableCategories($request, $activity);
        abort_if($manageable === [], 403);

        $validated = $request->validate([
            'category' => 'required|in:'.implode(',', self::DOCUMENT_CATEGORIES),
            'title' => 'required|string|max:255',
            'notes' => 'nullable|string|max:500',
            'file' => 'required|file|max:10240',
        ]);
        abort_unless(
            in_array($validated['category'], $manageable, true),
            403,
            'Kategori dokumen ini dikelola oleh posisi panitia lain.',
        );

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => 'Berkas wajib diunggah.']);
        }

        $mime = (string) $file->getMimeType();
        $extension = self::ALLOWED_MIMES[$mime] ?? null;
        if ($extension === null) {
            throw ValidationException::withMessages(['file' => 'Berkas harus PDF, JPG, PNG, DOCX, atau XLSX.']);
        }

        $realPath = $file->getRealPath();
        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'Ukuran berkas maksimal 10 MB.']);
        }

        $path = 'activity-documents/'.$activity->id.'/'.Str::uuid()->toString().'.'.$extension;
        $contents = $realPath !== false ? (string) file_get_contents($realPath) : '';
        Storage::disk('private')->put($path, $contents);
        $sha256 = hash('sha256', $contents);

        try {
            DB::transaction(function () use ($request, $activity, $validated, $file, $path, $mime, $size, $sha256) {
                $documentId = (int) DB::table('activity_documents')->insertGetId([
                    'activity_id' => $activity->id,
                    'category' => $validated['category'],
                    'title' => $validated['title'],
                    'notes' => $validated['notes'] ?? null,
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName() ?: basename($path),
                    'mime' => $mime,
                    'size' => $size,
                    'sha256' => $sha256,
                    'uploaded_by' => $request->user()?->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('audit_logs')->insert([
                    'user_id' => $request->user()?->id,
                    'event' => 'activity_document.uploaded',
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'metadata' => json_encode([
                        'activity_id' => $activity->id,
                        'document_id' => $documentId,
                        'category' => $validated['category'],
                        'title' => $validated['title'],
                        'sha256' => $sha256,
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (Throwable $e) {
            Storage::disk('private')->delete($path);

            throw $e;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen kegiatan diunggah.']);

        return back();
    }

    public function destroyDocument(Request $request, Activity $activity, int $document): RedirectResponse
    {
        $row = DB::table('activity_documents')
            ->where('id', $document)
            ->where('activity_id', $activity->id)
            ->firstOrFail();

        abort_unless(in_array((string) $row->category, $this->manageableCategories($request, $activity), true), 403);

        DB::transaction(function () use ($request, $activity, $row) {
            DB::table('activity_documents')->where('id', $row->id)->delete();

            DB::table('audit_logs')->insert([
                'user_id' => $request->user()?->id,
                'event' => 'activity_document.deleted',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'metadata' => json_encode([
                    'activity_id' => $activity->id,
                    'document_id' => $row->id,
                    'category' => $row->category,
                    'title' => $row->title,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Storage::disk('private')->delete((string) $row->path);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dokumen kegiatan dihapus.']);

        return back();
    }

    public function downloadDocument(Request $request, Activity $activity, int $document): StreamedResponse
    {
        abort_unless($this->canView($request, $activity), 403);

        $row = DB::table('activity_documents')
            ->where('id', $document)
            ->where('activity_id', $activity->id)
            ->firstOrFail();

        abort_if((string) $row->category === 'rab' && ! $this->canViewRab($request, $activity), 403);
        abort_unless(Storage::disk('private')->exists((string) $row->path), 404);

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()?->id,
            'event' => 'activity_document.downloaded',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode([
                'activity_id' => $activity->id,
                'document_id' => $row->id,
                'category' => $row->category,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $filename = str_replace(['/', '\\'], '-', (string) $row->original_name);

        return Storage::disk('private')->download((string) $row->path, $filename !== '' ? $filename : 'dokumen-kegiatan');
    }

    public function storeLogistic(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless($this->canManage($request, $activity), 403);

        $validated = $request->validate([
            'category' => 'required|in:'.implode(',', self::LOGISTIC_CATEGORIES),
            'item_name' => 'required|string|max:255',
            'quantity' => 'required|integer|min:1|max:100000',
            'unit' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($request, $activity, $validated) {
            $itemId = (int) DB::table('activity_logistics')->insertGetId([
                'activity_id' => $activity->id,
                'category' => $validated['category'],
                'item_name' => $validated['item_name'],
                'quantity' => (int) $validated['quantity'],
                'unit' => $validated['unit'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()?->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => $request->user()?->id,
                'event' => 'activity_logistic.created',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'metadata' => json_encode([
                    'activity_id' => $activity->id,
                    'logistic_id' => $itemId,
                    'category' => $validated['category'],
                    'item_name' => $validated['item_name'],
                    'quantity' => (int) $validated['quantity'],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kebutuhan logistik ditambahkan.']);

        return back();
    }

    public function destroyLogistic(Request $request, Activity $activity, int $item): RedirectResponse
    {
        abort_unless($this->canManage($request, $activity), 403);

        $row = DB::table('activity_logistics')
            ->where('id', $item)
            ->where('activity_id', $activity->id)
            ->firstOrFail();

        DB::transaction(function () use ($request, $activity, $row) {
            DB::table('activity_logistics')->where('id', $row->id)->delete();

            DB::table('audit_logs')->insert([
                'user_id' => $request->user()?->id,
                'event' => 'activity_logistic.deleted',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'metadata' => json_encode([
                    'activity_id' => $activity->id,
                    'logistic_id' => $row->id,
                    'category' => $row->category,
                    'item_name' => $row->item_name,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kebutuhan logistik dihapus.']);

        return back();
    }

    public function reviewDocument(Request $request, Activity $activity, int $document): RedirectResponse
    {
        $reviewable = $this->reviewableCategories($request, $activity);
        abort_if($reviewable === [], 403);

        $validated = $request->validate([
            'review_status' => 'required|in:pending,approved,needs_revision',
            'review_note' => 'nullable|required_if:review_status,needs_revision|string|max:500',
        ]);

        $row = DB::table('activity_documents')
            ->where('id', $document)
            ->where('activity_id', $activity->id)
            ->firstOrFail();
        if (! in_array((string) $row->category, $reviewable, true)) {
            abort(403, 'Dokumen ini ditinjau oleh posisi panitia lain.');
        }

        DB::transaction(function () use ($request, $activity, $row, $validated) {
            DB::table('activity_documents')->where('id', $row->id)->update([
                'review_status' => $validated['review_status'],
                'reviewed_by' => $request->user()?->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => $request->user()?->id,
                'event' => 'activity_document.reviewed',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'metadata' => json_encode([
                    'activity_id' => $activity->id,
                    'document_id' => $row->id,
                    'review_status' => $validated['review_status'],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Hasil tinjauan dokumen disimpan.']);

        return back();
    }

    public function storeRab(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless($this->canManageRab($request, $activity), 403, 'RAB hanya dapat disusun oleh Ketua panitia.');

        $validated = $request->validate([
            'description' => 'required|string|max:255',
            'volume' => 'required|numeric|min:0.01|max:1000000',
            'unit' => 'nullable|string|max:50',
            'unit_price' => 'required|numeric|min:0|max:999999999999',
            'notes' => 'nullable|string|max:500',
        ]);

        $volume = (float) $validated['volume'];
        $unitPrice = (float) $validated['unit_price'];
        $total = round($volume * $unitPrice, 2);

        DB::transaction(function () use ($request, $activity, $validated, $volume, $unitPrice, $total) {
            $itemId = (int) DB::table('activity_rab_items')->insertGetId([
                'activity_id' => $activity->id,
                'description' => $validated['description'],
                'volume' => $volume,
                'unit' => $validated['unit'] ?? 'paket',
                'unit_price' => $unitPrice,
                'total' => $total,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()?->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => $request->user()?->id,
                'event' => 'activity_rab_item.created',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'metadata' => json_encode([
                    'activity_id' => $activity->id,
                    'rab_item_id' => $itemId,
                    'description' => $validated['description'],
                    'total' => $total,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rincian RAB ditambahkan.']);

        return back();
    }

    public function destroyRab(Request $request, Activity $activity, int $item): RedirectResponse
    {
        abort_unless($this->canManageRab($request, $activity), 403, 'RAB hanya dapat disusun oleh Ketua panitia.');

        $row = DB::table('activity_rab_items')
            ->where('id', $item)
            ->where('activity_id', $activity->id)
            ->firstOrFail();

        DB::table('activity_rab_items')->where('id', $row->id)->delete();

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()?->id,
            'event' => 'activity_rab_item.deleted',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['activity_id' => $activity->id, 'rab_item_id' => $row->id]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rincian RAB dihapus.']);

        return back();
    }

    public function toggleLogisticReady(Request $request, Activity $activity, int $item): RedirectResponse
    {
        abort_unless($this->canManage($request, $activity), 403);

        $row = DB::table('activity_logistics')
            ->where('id', $item)
            ->where('activity_id', $activity->id)
            ->firstOrFail();

        $ready = ! (bool) $row->is_ready;
        DB::table('activity_logistics')->where('id', $row->id)->update([
            'is_ready' => $ready,
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()?->id,
            'event' => 'activity_logistic.readiness_toggled',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['activity_id' => $activity->id, 'logistic_id' => $row->id, 'is_ready' => $ready]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $ready ? 'Logistik ditandai siap.' : 'Tanda siap logistik dibatalkan.']);

        return back();
    }

    public function storeMinute(Request $request, Activity $activity): RedirectResponse
    {
        abort_unless($this->canManageRecords($request, $activity), 403, 'Berita acara dan daftar hadir dikelola oleh Anggota panitia.');

        $validated = $request->validate([
            'type' => 'required|in:notula,berita_acara',
            'title' => 'required|string|max:255',
            'content' => 'nullable|string|max:20000',
            'class_session_id' => 'nullable|integer|exists:class_sessions,id',
        ]);

        if (! empty($validated['class_session_id'])) {
            $belongs = DB::table('class_sessions')
                ->where('id', $validated['class_session_id'])
                ->where('activity_id', $activity->id)
                ->exists();
            abort_unless($belongs, 422, 'Sesi tidak sesuai dengan kegiatan.');
        }

        DB::transaction(function () use ($request, $activity, $validated) {
            $minuteId = (int) DB::table('activity_minutes')->insertGetId([
                'activity_id' => $activity->id,
                'class_session_id' => $validated['class_session_id'] ?? null,
                'type' => $validated['type'],
                'title' => $validated['title'],
                'content' => $validated['content'] ?? null,
                'created_by' => $request->user()?->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => $request->user()?->id,
                'event' => 'activity_minute.created',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'metadata' => json_encode([
                    'activity_id' => $activity->id,
                    'minute_id' => $minuteId,
                    'type' => $validated['type'],
                    'title' => $validated['title'],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $validated['type'] === 'notula' ? 'Notula disimpan.' : 'Berita acara disimpan.']);

        return back();
    }

    public function destroyMinute(Request $request, Activity $activity, int $minute): RedirectResponse
    {
        abort_unless($this->canManageRecords($request, $activity), 403, 'Berita acara dan daftar hadir dikelola oleh Anggota panitia.');

        $row = DB::table('activity_minutes')
            ->where('id', $minute)
            ->where('activity_id', $activity->id)
            ->firstOrFail();

        DB::table('activity_minutes')->where('id', $row->id)->delete();

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()?->id,
            'event' => 'activity_minute.deleted',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['activity_id' => $activity->id, 'minute_id' => $row->id]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Catatan rapat dihapus.']);

        return back();
    }

    public function signMinute(Request $request, Activity $activity, int $minute): RedirectResponse
    {
        abort_unless(
            $request->user()?->hasRole('admin_bgtk') === true
                || CommitteeAccess::canSignMinute($request->user(), $activity->id),
            403,
            'Pengesahan notula/berita acara hanya dapat dilakukan oleh PJ panitia.',
        );

        $row = DB::table('activity_minutes')
            ->where('id', $minute)
            ->where('activity_id', $activity->id)
            ->firstOrFail();

        DB::table('activity_minutes')->where('id', $row->id)->update([
            'signed_by' => $request->user()?->id,
            'signed_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()?->id,
            'event' => 'activity_minute.signed',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['activity_id' => $activity->id, 'minute_id' => $row->id]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Catatan rapat disahkan.']);

        return back();
    }

    public function storeAttendee(Request $request, Activity $activity, int $session): RedirectResponse
    {
        abort_unless($this->canManageRecords($request, $activity), 403, 'Berita acara dan daftar hadir dikelola oleh Anggota panitia.');

        $sessionRow = DB::table('class_sessions')
            ->where('id', $session)
            ->where('activity_id', $activity->id)
            ->firstOrFail();

        $validated = $request->validate([
            'user_id' => 'required|uuid|exists:users,id',
            'attendee_type' => 'required|in:panitia,narasumber',
            'status' => 'nullable|in:present,absent',
            'note' => 'nullable|string|max:500',
        ]);

        DB::table('session_attendees')->updateOrInsert(
            [
                'class_session_id' => $sessionRow->id,
                'user_id' => $validated['user_id'],
                'attendee_type' => $validated['attendee_type'],
            ],
            [
                'status' => $validated['status'] ?? 'present',
                'note' => $validated['note'] ?? null,
                'recorded_by' => $request->user()?->id,
                'recorded_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()?->id,
            'event' => 'session_attendee.recorded',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode([
                'activity_id' => $activity->id,
                'class_session_id' => $sessionRow->id,
                'user_id' => $validated['user_id'],
                'attendee_type' => $validated['attendee_type'],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Daftar hadir panitia/narasumber dicatat.']);

        return back();
    }

    public function destroyAttendee(Request $request, Activity $activity, int $attendee): RedirectResponse
    {
        abort_unless($this->canManageRecords($request, $activity), 403, 'Berita acara dan daftar hadir dikelola oleh Anggota panitia.');

        $row = DB::table('session_attendees')
            ->join('class_sessions', 'class_sessions.id', '=', 'session_attendees.class_session_id')
            ->where('session_attendees.id', $attendee)
            ->where('class_sessions.activity_id', $activity->id)
            ->select('session_attendees.id')
            ->firstOrFail();

        DB::table('session_attendees')->where('id', $row->id)->delete();

        DB::table('audit_logs')->insert([
            'user_id' => $request->user()?->id,
            'event' => 'session_attendee.deleted',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'metadata' => json_encode(['activity_id' => $activity->id, 'attendee_id' => $row->id]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Catatan kehadiran dihapus.']);

        return back();
    }
}
