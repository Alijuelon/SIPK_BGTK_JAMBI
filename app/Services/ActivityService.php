<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\User;
use App\Support\ReferenceOptions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ActivityService
{
    /** @var array<string, string> */
    public const POSITIONS = [
        'pj' => 'PJ',
        'ketua' => 'Ketua',
        'anggota' => 'Anggota',
        'keuangan' => 'Keuangan',
    ];

    /** @var array<int, string> */
    public const TYPES = ['Pelatihan', 'Workshop', 'Seminar', 'Bimtek', 'Diklat'];

    /** @var array<int, string> */
    public const MODES = ['Luring', 'Daring', 'Hybrid'];

    /** @var array<int, string> */
    public const GTK_TYPES = ['Guru Kelas', 'Guru Mapel', 'Kepala Sekolah', 'Guru BK', 'Tenaga Administrasi', 'Pustakawan', 'Laboran', 'Pengawas'];

    /** @var array<int, string> */
    public const STATUSES = ['draft', 'pending_approval', 'approved', 'open', 'ongoing', 'completed', 'archived'];

    /** @var array<string, string> */
    public const REGISTRATION_MODES = ['public' => 'Umum', 'invitation' => 'Undangan'];

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Activity>
     */
    public function paginate(User $actor, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $search = trim((string) ($filters['q'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $type = trim((string) ($filters['type'] ?? ''));
        $mode = trim((string) ($filters['mode'] ?? ''));
        $level = trim((string) ($filters['level'] ?? ''));
        $region = trim((string) ($filters['region'] ?? ''));
        $gtkType = trim((string) ($filters['gtk_type'] ?? ''));
        $registrationMode = trim((string) ($filters['registration_mode'] ?? ''));

        return Activity::query()
            ->with('creator:id,name')
            ->withCount(['committees', 'applications'])
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.mb_strtolower($search).'%';
                $query->where(function ($inner) use ($term) {
                    $inner->whereRaw('LOWER(title) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(COALESCE(code, \'\')) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(COALESCE(location, \'\')) LIKE ?', [$term]);
                });
            })
            ->when($status === 'returned', fn ($query) => $query->where('approval_status', 'returned'))
            ->when(in_array($status, self::STATUSES, true), function ($query) use ($status) {
                $query->where(function ($inner) use ($status) {
                    $inner->where('status', $status)->orWhere('approval_status', $status);
                });
            })
            ->when(in_array($type, self::TYPES, true), fn ($query) => $query->where('type', $type))
            ->when(in_array($mode, self::MODES, true), fn ($query) => $query->where('mode', $mode))
            ->when($level !== '', fn ($query) => $query->where('level', $level))
            ->when($region !== '', fn ($query) => $query->where('region', $region))
            ->when(in_array($gtkType, self::GTK_TYPES, true), fn ($query) => $query->where('gtk_type', $gtkType))
            ->when(array_key_exists($registrationMode, self::REGISTRATION_MODES), fn ($query) => $query->where('registration_mode', $registrationMode))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Opsi filter daftar kegiatan.
     *
     * @return array<string, mixed>
     */
    public function filterOptions(): array
    {
        return [
            'types' => self::TYPES,
            'modes' => self::MODES,
            'levels' => ReferenceOptions::educationLevels(),
            'regions' => ReferenceOptions::regions(),
            'gtk_types' => self::GTK_TYPES,
            'registration_modes' => collect(self::REGISTRATION_MODES)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
        ];
    }

    /**
     * Opsi form kegiatan (panitia, jenjang, wilayah, jenis).
     *
     * @return array<string, mixed>
     */
    public function formOptions(): array
    {
        $levelOptions = ReferenceOptions::educationLevels();
        $levels = array_column($levelOptions, 'value');
        $regions = ReferenceOptions::regions();

        $panitia = User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('role', 'panitia'))
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $user) => [
                'value' => $user->id,
                'label' => $user->name.' ('.$user->email.')',
            ])
            ->all();

        return [
            'levels' => $levels,
            'level_options' => $levelOptions,
            'regions' => $regions,
            'gtk_types' => self::GTK_TYPES,
            'types' => self::TYPES,
            'modes' => self::MODES,
            'registration_modes' => collect(self::REGISTRATION_MODES)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
            'panitia' => $panitia,
            'positions' => collect(self::POSITIONS)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
        ];
    }

    /**
     * Data kegiatan untuk form ubah (hanya draft milik pembuat).
     *
     * @return array<string, mixed>
     */
    public function editPayload(Activity $activity, User $actor): array
    {
        Gate::forUser($actor)->authorize('update', $activity);

        $committee = DB::table('activity_committees')
            ->where('activity_id', $activity->id)
            ->orderBy('id')
            ->get(['user_id', 'position', 'nomor_st', 'tgl_st', 'file_st_url'])
            ->map(fn ($row) => [
                'user_id' => (string) $row->user_id,
                'position' => (string) $row->position,
                'nomor_st' => (string) ($row->nomor_st ?? ''),
                'tgl_st' => $row->tgl_st !== null ? (string) $row->tgl_st : '',
                'file_st_url' => (string) ($row->file_st_url ?? ''),
            ])
            ->all();

        return [
            'id' => $activity->id,
            'code' => $activity->code,
            'fiscal_year' => $activity->fiscal_year,
            'mak_code' => $activity->mak_code,
            'sinde_reference' => $activity->sinde_reference,
            'registration_mode' => $activity->registration_mode ?? 'public',
            'title' => $activity->title,
            'type' => $activity->type,
            'mode' => $activity->mode,
            'description' => $activity->description,
            'location' => $activity->location,
            'work_team' => $activity->work_team,
            'level' => $activity->level,
            'region' => $activity->region,
            'gtk_type' => $activity->gtk_type,
            'starts_at' => optional($activity->starts_at)->toDateString(),
            'ends_at' => optional($activity->ends_at)->toDateString(),
            'rtl_due_date' => optional($activity->rtl_due_date)->toDateString(),
            'registration_opens_at' => optional($activity->registration_opens_at)->toDateString(),
            'registration_closes_at' => optional($activity->registration_closes_at)->toDateString(),
            'claim_opens_at' => optional($activity->claim_opens_at)->toDateTimeString(),
            'claim_closes_at' => optional($activity->claim_closes_at)->toDateTimeString(),
            'quota' => $activity->quota,
            'minimum_attendance' => $activity->minimum_attendance,
            'passing_score' => $activity->passing_score,
            'status' => $activity->status,
            'approval_status' => $activity->approval_status,
            'targets' => $this->targetsOf($activity),
            'requirements' => $this->requirementsOf($activity),
            'committee' => $committee,
        ];
    }

    /**
     * Data halaman detail kegiatan untuk Admin BGTK (semua kegiatan dapat dilihat).
     *
     * @return array<string, mixed>
     */
    public function detailPayload(Activity $activity, User $actor): array
    {
        Gate::forUser($actor)->authorize('view', $activity);

        $activity->loadMissing(['creator:id,name,email']);

        $committee = DB::table('activity_committees')
            ->join('users', 'users.id', '=', 'activity_committees.user_id')
            ->where('activity_committees.activity_id', $activity->id)
            ->orderBy('activity_committees.id')
            ->get(['users.id as user_id', 'users.name', 'users.email', 'activity_committees.position', 'activity_committees.nomor_st', 'activity_committees.tgl_st', 'activity_committees.file_st_url'])
            ->map(fn ($row) => [
                'user_id' => (string) $row->user_id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
                'position' => (string) $row->position,
                'nomor_st' => (string) ($row->nomor_st ?? ''),
                'tgl_st' => $row->tgl_st !== null ? (string) $row->tgl_st : '',
                'file_st_url' => (string) ($row->file_st_url ?? ''),
            ])
            ->all();

        $history = DB::table('activity_approval_histories')
            ->leftJoin('users', 'users.id', '=', 'activity_approval_histories.actor_id')
            ->where('activity_approval_histories.activity_id', $activity->id)
            ->orderByDesc('activity_approval_histories.id')
            ->get([
                'activity_approval_histories.id',
                'activity_approval_histories.action',
                'activity_approval_histories.note',
                'activity_approval_histories.acted_as_plh',
                'activity_approval_histories.created_at',
                'users.name as actor_name',
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'action' => (string) $row->action,
                'note' => $row->note !== null ? (string) $row->note : null,
                'acted_as_plh' => (bool) $row->acted_as_plh,
                'actor_name' => $row->actor_name !== null ? (string) $row->actor_name : '-',
                'created_at' => $row->created_at !== null ? (string) $row->created_at : null,
            ])
            ->all();

        $applications = DB::table('applications')->where('activity_id', $activity->id);

        return [
            'activity' => [
                'id' => $activity->id,
                'code' => $activity->code,
                'title' => $activity->title,
                'description' => $activity->description,
                'type' => $activity->type,
                'mode' => $activity->mode,
                'location' => $activity->location,
                'work_team' => $activity->work_team,
                'level' => $activity->level,
                'region' => $activity->region,
                'gtk_type' => $activity->gtk_type,
                'fiscal_year' => $activity->fiscal_year,
                'mak_code' => $activity->mak_code,
                'sinde_reference' => $activity->sinde_reference,
                'registration_mode' => $activity->registration_mode ?? 'public',
                'starts_at' => optional($activity->starts_at)->toDateString(),
                'ends_at' => optional($activity->ends_at)->toDateString(),
                'rtl_due_date' => optional($activity->rtl_due_date)->toDateString(),
                'registration_opens_at' => optional($activity->registration_opens_at)->toDateString(),
                'registration_closes_at' => optional($activity->registration_closes_at)->toDateString(),
                'claim_opens_at' => optional($activity->claim_opens_at)->toDateTimeString(),
                'claim_closes_at' => optional($activity->claim_closes_at)->toDateTimeString(),
                'quota' => $activity->quota,
                'minimum_attendance' => $activity->minimum_attendance,
                'passing_score' => $activity->passing_score,
                'status' => $activity->status,
                'approval_status' => $activity->approval_status,
                'budget_validated_at' => $activity->budget_validated_at,
                'return_reason' => $activity->return_reason,
                'submitted_at' => optional($activity->submitted_at)->toDateTimeString(),
                'approved_at' => optional($activity->approved_at)->toDateTimeString(),
                'returned_at' => optional($activity->returned_at)->toDateTimeString(),
                'creator' => $activity->creator ? [
                    'name' => (string) $activity->creator->name,
                    'email' => (string) $activity->creator->email,
                ] : null,
                'targets' => $this->targetsOf($activity),
                'requirements' => $this->requirementsOf($activity),
                'committee' => $committee,
            ],
            'history' => $history,
            'counts' => [
                'applications' => (clone $applications)->count(),
                'selected' => (clone $applications)->whereIn('status', ['selected', 'confirmed', 'active_participant', 'passed'])->count(),
                'sessions' => DB::table('class_sessions')->where('activity_id', $activity->id)->count(),
            ],
            'can' => [
                'update' => Gate::forUser($actor)->allows('update', $activity),
                'delete' => Gate::forUser($actor)->allows('delete', $activity),
                'submit' => Gate::forUser($actor)->allows('submit', $activity),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): int
    {
        Gate::forUser($actor)->authorize('create', Activity::class);

        $payload = $this->validated($data, null);

        return DB::transaction(function () use ($payload, $actor) {
            $target = $payload['targets'][0];
            $now = now();
            $id = (int) DB::table('activities')->insertGetId([
                'code' => $this->uniqueCode($payload['code'] ?? null),
                'fiscal_year' => $payload['fiscal_year'],
                'mak_code' => $payload['mak_code'],
                'sinde_reference' => $payload['sinde_reference'],
                'registration_mode' => $payload['registration_mode'],
                'title' => $payload['title'],
                'type' => $payload['type'],
                'mode' => $payload['mode'],
                'description' => $payload['description'],
                'location' => $payload['location'],
                'work_team' => $payload['work_team'],
                'group_link' => $payload['group_link'] ?? null,
                'level' => $target['level'],
                'region' => $target['region'],
                'gtk_type' => $target['gtk_type'],
                'targets' => json_encode($payload['targets']),
                'requirements' => json_encode($payload['requirements']),
                'required_documents' => json_encode($this->documentNames($payload['requirements'])),
                'starts_at' => $payload['starts_at'],
                'ends_at' => $payload['ends_at'],
                'rtl_due_date' => $payload['rtl_due_date'],
                'registration_opens_at' => $payload['registration_opens_at'],
                'registration_closes_at' => $payload['registration_closes_at'],
                'quota' => $payload['quota'],
                'minimum_attendance' => $payload['minimum_attendance'],
                'passing_score' => $payload['passing_score'],
                'status' => 'draft',
                'approval_status' => 'draft',
                'created_by' => $actor->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->syncCommittees($id, $payload['committee']);

            $created = Activity::findOrFail($id);
            $this->audit($actor, 'activity.created', $id, null, $this->snapshot($created));

            return $id;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Activity $activity, array $data, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $activity);

        $payload = $this->validated($data, $activity->id);

        DB::transaction(function () use ($activity, $payload, $actor) {
            $locked = Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'draft' && $locked->approval_status === 'draft', 409, 'Hanya kegiatan draf yang dapat diubah.');

            $before = $this->snapshot($locked);
            $target = $payload['targets'][0];

            DB::table('activities')->where('id', $locked->id)->update([
                'code' => $locked->code ?: $this->uniqueCode($payload['code'] ?? null),
                'fiscal_year' => $payload['fiscal_year'],
                'mak_code' => $payload['mak_code'],
                'sinde_reference' => $payload['sinde_reference'],
                'registration_mode' => $payload['registration_mode'],
                'title' => $payload['title'],
                'type' => $payload['type'],
                'mode' => $payload['mode'],
                'description' => $payload['description'],
                'location' => $payload['location'],
                'work_team' => $payload['work_team'],
                'group_link' => $payload['group_link'] ?? null,
                'level' => $target['level'],
                'region' => $target['region'],
                'gtk_type' => $target['gtk_type'],
                'targets' => json_encode($payload['targets']),
                'requirements' => json_encode($payload['requirements']),
                'required_documents' => json_encode($this->documentNames($payload['requirements'])),
                'starts_at' => $payload['starts_at'],
                'ends_at' => $payload['ends_at'],
                'rtl_due_date' => $payload['rtl_due_date'],
                'registration_opens_at' => $payload['registration_opens_at'],
                'registration_closes_at' => $payload['registration_closes_at'],
                'quota' => $payload['quota'],
                'minimum_attendance' => $payload['minimum_attendance'],
                'passing_score' => $payload['passing_score'],
                'updated_at' => now(),
            ]);

            $this->syncCommittees($locked->id, $payload['committee']);

            $this->audit($actor, 'activity.updated', $locked->id, $before, $this->snapshot(Activity::findOrFail($locked->id)));
        });
    }

    public function submit(Activity $activity, User $actor): void
    {
        Gate::forUser($actor)->authorize('submit', $activity);

        DB::transaction(function () use ($activity, $actor) {
            $locked = Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'draft' && $locked->approval_status === 'draft', 409, 'Kegiatan sudah diajukan atau tidak berstatus draf.');
            $this->assertComplete($locked);
            if ($locked->budget_validated_at === null) {
                throw ValidationException::withMessages([
                    'budget' => 'Validasi keuangan wajib dilakukan sebelum kegiatan diajukan ke Kasubbag.',
                ]);
            }

            $before = $this->snapshot($locked);
            DB::table('activities')->where('id', $locked->id)->update([
                'status' => 'pending_approval',
                'approval_status' => 'pending_approval',
                'submitted_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($actor, 'activity.submitted', $locked->id, $before, $this->snapshot(Activity::findOrFail($locked->id)));
        });
    }

    public function submitAfterBudgetValidation(Activity $activity, User $actor): void
    {
        DB::transaction(function () use ($activity, $actor) {
            $locked = Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft' || $locked->approval_status !== 'draft' || $locked->budget_validated_at === null) {
                return;
            }

            try {
                $this->assertComplete($locked);
            } catch (ValidationException) {
                return;
            }

            $before = $this->snapshot($locked);
            DB::table('activities')->where('id', $locked->id)->update([
                'status' => 'pending_approval',
                'approval_status' => 'pending_approval',
                'submitted_at' => now(),
                'updated_at' => now(),
            ]);
            $this->audit($actor, 'activity.submitted', $locked->id, $before, $this->snapshot(Activity::findOrFail($locked->id)));
        });
    }

    public function delete(Activity $activity, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $activity);

        DB::transaction(function () use ($activity, $actor) {
            $locked = Activity::query()->whereKey($activity->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'draft' && $locked->approval_status === 'draft', 422, 'Hanya kegiatan draf yang dapat dihapus.');
            abort_if(
                DB::table('applications')->where('activity_id', $locked->id)->exists(),
                422,
                'Kegiatan yang sudah memiliki pendaftar tidak dapat dihapus.',
            );

            $before = $this->snapshot($locked);
            DB::table('activity_committees')->where('activity_id', $locked->id)->delete();
            // Tugas kelas ikut terhapus lewat cascade activities, tetapi FK
            // activity_class_id (SET NULL) memicu update yang gagal saat baris
            // induk activities sudah dihapus; hapus lebih dulu.
            DB::table('task_definitions')->where('activity_id', $locked->id)->delete();
            DB::table('activities')->where('id', $locked->id)->delete();

            $this->audit($actor, 'activity.deleted', $locked->id, $before, null);
        });
    }

    /**
     * @return array<int, array{level: string, region: string, gtk_type: string}>
     */
    public function targetsOf(Activity $activity): array
    {
        $targets = is_array($activity->targets) ? $activity->targets : [];

        if ($targets === []) {
            return [[
                'level' => (string) $activity->level,
                'region' => (string) $activity->region,
                'gtk_type' => (string) $activity->gtk_type,
            ]];
        }

        return array_values(array_map(fn ($target) => [
            'level' => (string) ($target['level'] ?? ''),
            'region' => (string) ($target['region'] ?? ''),
            'gtk_type' => (string) ($target['gtk_type'] ?? ''),
        ], $targets));
    }

    /**
     * @return array<int, array{name: string, required: bool, notes: string}>
     */
    public function requirementsOf(Activity $activity): array
    {
        $requirements = is_array($activity->requirements) ? $activity->requirements : [];

        if ($requirements === []) {
            return array_values(array_map(
                fn ($name) => ['name' => (string) $name, 'required' => true, 'notes' => ''],
                (array) ($activity->required_documents ?? []),
            ));
        }

        return array_values(array_map(fn ($requirement) => [
            'name' => (string) ($requirement['name'] ?? ''),
            'required' => (bool) ($requirement['required'] ?? true),
            'notes' => (string) ($requirement['notes'] ?? ''),
        ], $requirements));
    }

    private function assertComplete(Activity $activity): void
    {
        $errors = [];

        if (empty($activity->fiscal_year)) {
            $errors['fiscal_year'] = 'Tahun anggaran wajib diisi.';
        }

        if (empty($activity->mak_code)) {
            $errors['mak_code'] = 'Kode MAK wajib diisi.';
        }

        if ($this->targetsOf($activity) === []) {
            $errors['targets'] = 'Sasaran kegiatan wajib diisi minimal satu.';
        }

        if ($this->requirementsOf($activity) === []) {
            $errors['requirements'] = 'Syarat/berkas wajib minimal satu.';
        }

        $positions = DB::table('activity_committees')
            ->where('activity_id', $activity->id)
            ->pluck('position')
            ->map(fn ($position) => (string) $position)
            ->all();

        $missing = array_diff(array_keys(self::POSITIONS), $positions);
        if ($missing !== []) {
            $labels = array_map(fn ($key) => self::POSITIONS[$key], $missing);
            $errors['committee'] = 'Susunan panitia belum lengkap: posisi '.implode(', ', $labels).' belum ditugaskan.';
        }

        // Tahap perencanaan: KAK, TOR, dan RAB (dokumen atau rincian RAB) wajib
        // diunggah sebelum kegiatan diajukan ke Pimpinan.
        $categories = DB::table('activity_documents')
            ->where('activity_id', $activity->id)
            ->pluck('category')
            ->map(fn ($category) => (string) $category)
            ->unique()
            ->all();
        $rabItems = DB::table('activity_rab_items')->where('activity_id', $activity->id)->count();

        $missingDocs = [];
        if (! in_array('kak', $categories, true)) {
            $missingDocs[] = 'KAK';
        }
        if (! in_array('tor', $categories, true)) {
            $missingDocs[] = 'TOR';
        }
        if (! in_array('rab', $categories, true) && $rabItems === 0) {
            $missingDocs[] = 'RAB (dokumen atau rincian RAB)';
        }
        if ($missingDocs !== []) {
            $errors['documents'] = 'Dokumen perencanaan wajib diunggah sebelum pengajuan: '.implode(', ', $missingDocs).'.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{code: ?string, fiscal_year: ?int, mak_code: ?string, sinde_reference: ?string, registration_mode: string, title: string, type: string, mode: string, description: string, location: string, starts_at: string, ends_at: string, rtl_due_date: ?string, registration_opens_at: string, registration_closes_at: string, quota: int, minimum_attendance: int, passing_score: int, targets: array<int, array{level: string, region: string, gtk_type: string}>, requirements: array<int, array{name: string, required: bool, notes: string}>, committee: array<int, array{user_id: string, position: string, nomor_st: ?string, tgl_st: ?string, file_st_url: ?string}>}
     */
    private function validated(array $data, ?int $ignoreId): array
    {
        // C1: Surat Tugas menjadi syarat default bila daftar syarat tidak dikirim.
        if (! array_key_exists('requirements', $data) || $data['requirements'] === null) {
            $data['requirements'] = [
                ['name' => 'Surat Tugas', 'required' => true, 'notes' => 'Surat tugas dari kepala sekolah/dinas.'],
            ];
        }

        $validator = Validator::make($data, [
            'code' => ['nullable', 'string', 'max:50', Rule::unique('activities', 'code')->ignore($ignoreId)],
            'fiscal_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'mak_code' => ['nullable', 'string', 'max:100'],
            'sinde_reference' => ['nullable', 'string', 'max:255'],
            'registration_mode' => ['nullable', Rule::in(array_keys(self::REGISTRATION_MODES))],
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:100'],
            'mode' => ['required', 'string', 'max:50'],
            'description' => ['required', 'string', 'max:5000'],
            'location' => ['required', 'string', 'max:255'],
            'work_team' => ['nullable', 'string', 'max:120'],
            'group_link' => ['nullable', 'string', 'max:500'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after_or_equal:starts_at'],
            'rtl_due_date' => ['nullable', 'date', 'after_or_equal:ends_at'],
            'registration_opens_at' => ['required', 'date'],
            'registration_closes_at' => ['required', 'date', 'after_or_equal:registration_opens_at', 'before_or_equal:starts_at'],
            'claim_opens_at' => ['nullable', 'date'],
            'claim_closes_at' => ['nullable', 'date', 'after_or_equal:claim_opens_at'],
            'quota' => ['required', 'integer', 'min:1', 'max:100000'],
            'minimum_attendance' => ['required', 'integer', 'min:0', 'max:100'],
            'passing_score' => ['required', 'integer', 'min:0', 'max:100'],
            'targets' => ['required', 'array', 'min:1'],
            'targets.*.level' => ['required', 'string', 'max:100'],
            'targets.*.region' => ['required', 'string', 'max:255'],
            'targets.*.gtk_type' => ['required', 'string', 'max:100'],
            'requirements' => ['required', 'array', 'min:1'],
            'requirements.*.name' => ['required', 'string', 'max:255', 'distinct'],
            'requirements.*.required' => ['nullable', 'boolean'],
            'requirements.*.notes' => ['nullable', 'string', 'max:255'],
            'committee' => ['required', 'array', 'min:1'],
            'committee.*.user_id' => ['required', 'uuid', 'distinct', 'exists:users,id'],
            'committee.*.position' => ['required', Rule::in(array_keys(self::POSITIONS))],
            'committee.*.nomor_st' => ['nullable', 'string', 'max:100'],
            'committee.*.tgl_st' => ['nullable', 'date'],
            'committee.*.file_st_url' => ['nullable', 'string', 'max:500'],
        ], [
            'registration_closes_at.before_or_equal' => 'Pendaftaran harus ditutup paling lambat pada tanggal pelaksanaan.',
            'targets.required' => 'Sasaran kegiatan wajib diisi minimal satu.',
            'requirements.required' => 'Syarat/berkas wajib minimal satu.',
            'committee.required' => 'Susunan panitia wajib diisi minimal satu.',
        ]);

        $validator->after(function ($validator) use ($data, $ignoreId) {
            $title = trim((string) ($data['title'] ?? ''));
            if ($title !== '' && Activity::query()
                ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower($title)])
                ->exists()) {
                $validator->errors()->add('title', 'Judul kegiatan sudah digunakan. Gunakan judul lain.');
            }

            $committee = $data['committee'] ?? [];
            if (! is_array($committee)) {
                return;
            }

            $validPositions = array_keys(self::POSITIONS);
            $userIds = [];
            foreach ($committee as $index => $member) {
                if (! is_array($member)) {
                    continue;
                }
                $position = isset($member['position']) ? (string) $member['position'] : '';
                if ($position !== '' && ! in_array($position, $validPositions, true)) {
                    $validator->errors()->add("committee.$index.position", 'Posisi panitia tidak dikenali.');
                }
                if (isset($member['user_id']) && is_string($member['user_id'])) {
                    $userIds[$index] = $member['user_id'];
                }
            }

            if ($userIds === []) {
                return;
            }

            $eligible = User::query()
                ->whereIn('id', array_values($userIds))
                ->where('is_active', true)
                ->whereHas('roles', fn ($query) => $query->where('role', 'panitia'))
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->all();

            foreach ($userIds as $index => $userId) {
                if (! in_array($userId, $eligible, true)) {
                    $validator->errors()->add("committee.$index.user_id", 'Panitia harus pengguna aktif dengan peran Panitia.');
                }
            }
        });

        $validated = $validator->validate();

        $committee = [];
        foreach ($validated['committee'] as $member) {
            $committee[] = [
                'user_id' => (string) $member['user_id'],
                'position' => (string) $member['position'],
                'nomor_st' => isset($member['nomor_st']) && $member['nomor_st'] !== '' ? (string) $member['nomor_st'] : null,
                'tgl_st' => isset($member['tgl_st']) && $member['tgl_st'] !== '' ? (string) $member['tgl_st'] : null,
                'file_st_url' => isset($member['file_st_url']) && $member['file_st_url'] !== '' ? (string) $member['file_st_url'] : null,
            ];
        }

        $targets = array_map(fn ($target) => [
            'level' => (string) $target['level'],
            'region' => (string) $target['region'],
            'gtk_type' => (string) $target['gtk_type'],
        ], $validated['targets']);

        $requirements = array_map(fn ($requirement) => [
            'name' => (string) $requirement['name'],
            'required' => (bool) ($requirement['required'] ?? true),
            'notes' => isset($requirement['notes']) ? (string) $requirement['notes'] : '',
        ], $validated['requirements']);

        return [
            'code' => isset($validated['code']) && $validated['code'] !== '' ? (string) $validated['code'] : null,
            'fiscal_year' => isset($validated['fiscal_year']) && $validated['fiscal_year'] !== '' ? (int) $validated['fiscal_year'] : null,
            'mak_code' => isset($validated['mak_code']) && $validated['mak_code'] !== '' ? (string) $validated['mak_code'] : null,
            'sinde_reference' => isset($validated['sinde_reference']) && $validated['sinde_reference'] !== '' ? (string) $validated['sinde_reference'] : null,
            'registration_mode' => isset($validated['registration_mode']) && $validated['registration_mode'] !== '' ? (string) $validated['registration_mode'] : 'public',
            'title' => (string) $validated['title'],
            'type' => (string) $validated['type'],
            'mode' => (string) $validated['mode'],
            'description' => (string) $validated['description'],
            'location' => (string) $validated['location'],
            'work_team' => isset($validated['work_team']) && $validated['work_team'] !== '' ? (string) $validated['work_team'] : null,
            'starts_at' => (string) $validated['starts_at'],
            'ends_at' => (string) $validated['ends_at'],
            'rtl_due_date' => isset($validated['rtl_due_date']) && $validated['rtl_due_date'] !== '' ? (string) $validated['rtl_due_date'] : null,
            'registration_opens_at' => (string) $validated['registration_opens_at'],
            'registration_closes_at' => (string) $validated['registration_closes_at'],
            'claim_opens_at' => isset($validated['claim_opens_at']) && $validated['claim_opens_at'] !== '' ? (string) $validated['claim_opens_at'] : null,
            'claim_closes_at' => isset($validated['claim_closes_at']) && $validated['claim_closes_at'] !== '' ? (string) $validated['claim_closes_at'] : null,
            'quota' => (int) $validated['quota'],
            'minimum_attendance' => (int) $validated['minimum_attendance'],
            'passing_score' => (int) $validated['passing_score'],
            'targets' => $targets,
            'requirements' => $requirements,
            'committee' => $committee,
        ];
    }

    private function uniqueCode(?string $requested): string
    {
        if ($requested !== null && $requested !== '' && ! DB::table('activities')->where('code', $requested)->exists()) {
            return $requested;
        }

        do {
            $code = 'KEG-'.now()->format('Ymd').'-'.Str::upper(Str::random(5));
        } while (DB::table('activities')->where('code', $code)->exists());

        return $code;
    }

    /**
     * @param  array<int, array{user_id: string, position: string, nomor_st: ?string, tgl_st: ?string, file_st_url: ?string}>  $committee
     */
    private function syncCommittees(int $activityId, array $committee): void
    {
        DB::table('activity_committees')->where('activity_id', $activityId)->delete();

        $now = now();
        foreach ($committee as $member) {
            DB::table('activity_committees')->insert([
                'activity_id' => $activityId,
                'user_id' => $member['user_id'],
                'position' => $member['position'],
                'nomor_st' => $member['nomor_st'] ?? null,
                'tgl_st' => $member['tgl_st'] ?? null,
                'file_st_url' => $member['file_st_url'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @param  array<int, array{name: string, required: bool, notes: string}>  $requirements
     * @return array<int, string>
     */
    private function documentNames(array $requirements): array
    {
        $required = array_values(array_filter($requirements, fn ($item) => $item['required'] === true));
        $source = $required !== [] ? $required : $requirements;

        return array_values(array_map(fn ($item) => $item['name'], $source));
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Activity $activity): array
    {
        return [
            'code' => $activity->code,
            'title' => $activity->title,
            'work_team' => $activity->work_team,
            'status' => $activity->status,
            'approval_status' => $activity->approval_status,
            'quota' => $activity->quota,
            'starts_at' => optional($activity->starts_at)->toDateString(),
            'ends_at' => optional($activity->ends_at)->toDateString(),
            'registration_opens_at' => optional($activity->registration_opens_at)->toDateString(),
            'registration_closes_at' => optional($activity->registration_closes_at)->toDateString(),
            'targets' => $this->targetsOf($activity),
            'requirements' => $this->requirementsOf($activity),
            'committee' => DB::table('activity_committees')
                ->where('activity_id', $activity->id)
                ->orderBy('id')
                ->get(['user_id', 'position', 'nomor_st', 'tgl_st', 'file_st_url'])
                ->map(fn ($row) => [
                    'user_id' => (string) $row->user_id,
                    'position' => (string) $row->position,
                    'nomor_st' => $row->nomor_st,
                    'tgl_st' => $row->tgl_st,
                    'file_st_url' => $row->file_st_url,
                ])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(User $actor, string $event, int $activityId, ?array $before, ?array $after): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => $event,
            'ip_address' => request()->ip(),
            'metadata' => json_encode(['activity_id' => $activityId]),
            'before_values' => $before === null ? null : json_encode($before),
            'after_values' => $after === null ? null : json_encode($after),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
