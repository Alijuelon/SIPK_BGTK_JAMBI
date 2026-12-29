<?php

namespace App\Services;

use App\Models\User;
use App\Support\ReferenceOptions;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MasterDataService
{
    public const TABLES = [
        'regions', 'education_levels', 'schools', 'gtk_profiles',
        'sbm_rates', 'tax_rules', 'document_templates',
    ];

    public function __construct(private DocumentTemplateService $templates) {}

    public function assertTable(string $table): void
    {
        abort_unless(in_array($table, self::TABLES, true), 404);
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(string $table): array
    {
        return match ($table) {
            'regions' => [
                'label' => 'Wilayah',
                'description' => 'Provinsi, kabupaten, dan kota. Wilayah dapat memiliki induk provinsi.',
                'columns' => [
                    ['key' => 'name', 'label' => 'Nama'],
                    ['key' => 'code', 'label' => 'Kode'],
                    ['key' => 'type', 'label' => 'Jenis'],
                    ['key' => 'parent_id', 'label' => 'Induk', 'option' => 'regions'],
                    ['key' => 'status', 'label' => 'Status'],
                ],
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama wilayah', 'type' => 'text', 'required' => true],
                    ['name' => 'code', 'label' => 'Kode wilayah', 'type' => 'text', 'required' => true],
                    ['name' => 'type', 'label' => 'Jenis', 'type' => 'select', 'options' => 'region_types', 'required' => true],
                    ['name' => 'parent_id', 'label' => 'Wilayah induk (opsional)', 'type' => 'select', 'options' => 'regions', 'nullable' => true],
                ],
            ],
            'education_levels' => [
                'label' => 'Jenjang Pendidikan',
                'description' => 'Jenjang pendidikan acuan program.',
                'columns' => [
                    ['key' => 'name', 'label' => 'Nama'],
                    ['key' => 'code', 'label' => 'Kode'],
                    ['key' => 'status', 'label' => 'Status'],
                ],
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama jenjang', 'type' => 'text', 'required' => true],
                    ['name' => 'code', 'label' => 'Kode jenjang', 'type' => 'text', 'required' => true],
                ],
            ],
            'schools' => [
                'label' => 'Sekolah',
                'description' => 'Data sekolah dengan NPSN unik serta relasi wilayah dan jenjang.',
                'columns' => [
                    ['key' => 'name', 'label' => 'Nama'],
                    ['key' => 'npsn', 'label' => 'NPSN'],
                    ['key' => 'region_id', 'label' => 'Wilayah', 'option' => 'regions'],
                    ['key' => 'education_level_id', 'label' => 'Jenjang', 'option' => 'education_levels'],
                    ['key' => 'is_active', 'label' => 'Aktif'],
                ],
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama sekolah', 'type' => 'text', 'required' => true],
                    ['name' => 'npsn', 'label' => 'NPSN (8 digit)', 'type' => 'text', 'required' => true],
                    ['name' => 'region_id', 'label' => 'Wilayah', 'type' => 'select', 'options' => 'regions', 'required' => true],
                    ['name' => 'education_level_id', 'label' => 'Jenjang', 'type' => 'select', 'options' => 'education_levels', 'required' => true],
                    ['name' => 'address', 'label' => 'Alamat', 'type' => 'text', 'nullable' => true],
                    ['name' => 'is_active', 'label' => 'Aktif', 'type' => 'checkbox'],
                ],
            ],
            'gtk_profiles' => [
                'label' => 'Profil GTK',
                'description' => 'Data induk GTK, terhubung ke akun pengguna dan sekolah.',
                'columns' => [
                    ['key' => 'name', 'label' => 'Nama'],
                    ['key' => 'nuptk', 'label' => 'NUPTK'],
                    ['key' => 'nip', 'label' => 'NIP'],
                    ['key' => 'school_id', 'label' => 'Sekolah', 'option' => 'schools'],
                    ['key' => 'status', 'label' => 'Status'],
                ],
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama lengkap', 'type' => 'text', 'required' => true],
                    ['name' => 'nuptk', 'label' => 'NUPTK (16 digit)', 'type' => 'text', 'nullable' => true],
                    ['name' => 'nip', 'label' => 'NIP', 'type' => 'text', 'nullable' => true],
                    ['name' => 'user_id', 'label' => 'Akun pengguna', 'type' => 'select', 'options' => 'users', 'nullable' => true],
                    ['name' => 'school_id', 'label' => 'Sekolah', 'type' => 'select', 'options' => 'schools', 'nullable' => true],
                    ['name' => 'employment_status', 'label' => 'Status kepegawaian', 'type' => 'select', 'options' => 'employment_statuses', 'nullable' => true],
                    ['name' => 'rank_grade', 'label' => 'Pangkat/Golongan', 'type' => 'select', 'options' => 'rank_grades', 'nullable' => true],
                ],
            ],
            'sbm_rates' => [
                'label' => 'Tarif SBM',
                'description' => 'Batas tarif dengan masa berlaku; tidak boleh bertumpang tindih.',
                'columns' => [
                    ['key' => 'name', 'label' => 'Nama'],
                    ['key' => 'code', 'label' => 'Kode'],
                    ['key' => 'valid_from', 'label' => 'Berlaku dari'],
                    ['key' => 'valid_until', 'label' => 'Berlaku sampai'],
                    ['key' => 'status', 'label' => 'Status'],
                ],
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama tarif', 'type' => 'text', 'required' => true],
                    ['name' => 'code', 'label' => 'Kode', 'type' => 'text', 'required' => true],
                    ['name' => 'valid_from', 'label' => 'Berlaku dari', 'type' => 'date', 'required' => true],
                    ['name' => 'valid_until', 'label' => 'Berlaku sampai', 'type' => 'date', 'required' => true],
                    ['name' => 'data', 'label' => 'Nilai/Keterangan', 'type' => 'textarea', 'nullable' => true],
                ],
            ],
            'tax_rules' => [
                'label' => 'Aturan Pajak',
                'description' => 'Aturan potongan pajak dengan masa berlaku; tidak boleh bertumpang tindih.',
                'columns' => [
                    ['key' => 'name', 'label' => 'Nama'],
                    ['key' => 'code', 'label' => 'Kode'],
                    ['key' => 'valid_from', 'label' => 'Berlaku dari'],
                    ['key' => 'valid_until', 'label' => 'Berlaku sampai'],
                    ['key' => 'status', 'label' => 'Status'],
                ],
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama aturan', 'type' => 'text', 'required' => true],
                    ['name' => 'code', 'label' => 'Kode', 'type' => 'text', 'required' => true],
                    ['name' => 'valid_from', 'label' => 'Berlaku dari', 'type' => 'date', 'required' => true],
                    ['name' => 'valid_until', 'label' => 'Berlaku sampai', 'type' => 'date', 'required' => true],
                    ['name' => 'data', 'label' => 'Nilai/Keterangan', 'type' => 'textarea', 'nullable' => true],
                ],
            ],
            'document_templates' => [
                'label' => 'Template Dokumen',
                'description' => 'Template aktif per jenis dokumen; versi lama otomatis nonaktif saat versi baru diaktifkan.',
                'columns' => [
                    ['key' => 'name', 'label' => 'Nama'],
                    ['key' => 'type', 'label' => 'Jenis'],
                    ['key' => 'version', 'label' => 'Versi'],
                    ['key' => 'is_active', 'label' => 'Aktif'],
                    ['key' => 'status', 'label' => 'Status'],
                ],
                'fields' => [
                    ['name' => 'name', 'label' => 'Nama template', 'type' => 'text', 'required' => true],
                    ['name' => 'type', 'label' => 'Jenis dokumen', 'type' => 'select', 'options' => 'template_types', 'required' => true],
                    ['name' => 'code', 'label' => 'Kode unik', 'type' => 'text', 'nullable' => true],
                    ['name' => 'version', 'label' => 'Versi (kosongkan untuk otomatis)', 'type' => 'number', 'nullable' => true],
                    ['name' => 'html_body', 'label' => 'Isi HTML', 'type' => 'textarea', 'nullable' => true],
                    ['name' => 'file', 'label' => 'Berkas template (html/pdf, maks 5 MB)', 'type' => 'file', 'nullable' => true],
                    ['name' => 'is_active', 'label' => 'Jadikan template aktif', 'type' => 'checkbox'],
                ],
            ],
            default => abort(404),
        };
    }

    /**
     * @return array<string, array<int, array{value: string|int, label: string}>>
     */
    public function options(): array
    {
        return [
            'regions' => DB::table('regions')->where('status', 'active')->orderBy('name')
                ->get(['id', 'name'])->map(fn ($row) => ['value' => $row->id, 'label' => $row->name])->all(),
            'education_levels' => DB::table('education_levels')->where('status', 'active')->orderBy('name')
                ->get(['id', 'name'])->map(fn ($row) => ['value' => $row->id, 'label' => $row->name])->all(),
            'schools' => DB::table('schools')->where('status', 'active')->orderBy('name')
                ->get(['id', 'name'])->map(fn ($row) => ['value' => $row->id, 'label' => $row->name])->all(),
            'users' => DB::table('users')->where('is_active', true)->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn ($row) => ['value' => $row->id, 'label' => $row->name.' ('.$row->email.')'])->all(),
            'region_types' => [
                ['value' => 'province', 'label' => 'Provinsi'],
                ['value' => 'regency', 'label' => 'Kabupaten'],
                ['value' => 'city', 'label' => 'Kota'],
            ],
            'template_types' => collect(DocumentTemplateService::TYPES)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'employment_statuses' => ReferenceOptions::simpleOptions(ReferenceOptions::EMPLOYMENT_STATUSES),
            'rank_grades' => ReferenceOptions::simpleOptions(ReferenceOptions::GRADES),
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function tableOptions(): array
    {
        return [
            ['value' => 'regions', 'label' => 'Wilayah'],
            ['value' => 'education_levels', 'label' => 'Jenjang Pendidikan'],
            ['value' => 'schools', 'label' => 'Sekolah'],
            ['value' => 'gtk_profiles', 'label' => 'Profil GTK'],
            ['value' => 'sbm_rates', 'label' => 'Tarif SBM'],
            ['value' => 'tax_rules', 'label' => 'Aturan Pajak'],
            ['value' => 'document_templates', 'label' => 'Template Dokumen'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, object>
     */
    public function paginate(string $table, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $this->assertTable($table);
        $search = trim((string) ($filters['q'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $type = trim((string) ($filters['type'] ?? ''));
        $parentId = trim((string) ($filters['parent_id'] ?? ''));
        $regionId = trim((string) ($filters['region_id'] ?? ''));
        $educationLevelId = trim((string) ($filters['education_level_id'] ?? ''));
        $schoolId = trim((string) ($filters['school_id'] ?? ''));
        $employmentStatus = trim((string) ($filters['employment_status'] ?? ''));
        $rankGrade = trim((string) ($filters['rank_grade'] ?? ''));
        $isActive = trim((string) ($filters['is_active'] ?? ''));
        $validOn = trim((string) ($filters['valid_on'] ?? ''));

        $query = DB::table($table)
            ->when($search !== '', function ($builder) use ($table, $search) {
                $columns = match ($table) {
                    'schools' => ['name', 'npsn', 'code'],
                    'gtk_profiles' => ['name', 'nuptk', 'nip', 'code'],
                    'document_templates' => ['name', 'code', 'type'],
                    default => ['name', 'code'],
                };

                $term = '%'.mb_strtolower($search).'%';
                $builder->where(function ($inner) use ($columns, $term) {
                    foreach ($columns as $column) {
                        $inner->orWhereRaw('LOWER('.$column.') LIKE ?', [$term]);
                    }
                });
            })
            ->when(in_array($status, ['active', 'inactive'], true), function ($builder) use ($table, $status) {
                if ($table === 'schools') {
                    if ($status === 'active') {
                        $builder->where('status', 'active')->where('is_active', true);
                    } else {
                        $builder->where(fn ($inner) => $inner->where('status', 'inactive')->orWhere('is_active', false));
                    }

                    return;
                }

                $builder->where('status', $status);
            })
            ->when($table === 'regions' && in_array($type, ['province', 'regency', 'city'], true), fn ($builder) => $builder->where('type', $type))
            ->when($table === 'regions' && ctype_digit($parentId), fn ($builder) => $builder->where('parent_id', (int) $parentId))
            ->when($table === 'schools' && ctype_digit($regionId), fn ($builder) => $builder->where('region_id', (int) $regionId))
            ->when($table === 'schools' && ctype_digit($educationLevelId), fn ($builder) => $builder->where('education_level_id', (int) $educationLevelId))
            ->when($table === 'gtk_profiles' && ctype_digit($schoolId), fn ($builder) => $builder->where('school_id', (int) $schoolId))
            ->when($table === 'gtk_profiles' && in_array($employmentStatus, ReferenceOptions::EMPLOYMENT_STATUSES, true), fn ($builder) => $builder->where('employment_status', $employmentStatus))
            ->when($table === 'gtk_profiles' && in_array($rankGrade, ReferenceOptions::GRADES, true), fn ($builder) => $builder->where('rank_grade', $rankGrade))
            ->when(in_array($table, ['sbm_rates', 'tax_rules'], true) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $validOn) === 1, fn ($builder) => $builder->whereDate('valid_from', '<=', $validOn)->whereDate('valid_until', '>=', $validOn))
            ->when($table === 'document_templates' && array_key_exists($type, DocumentTemplateService::TYPES), fn ($builder) => $builder->where('type', $type))
            ->when($table === 'document_templates' && in_array($isActive, ['0', '1'], true), fn ($builder) => $builder->where('is_active', $isActive === '1'))
            ->orderByDesc('id');

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(string $table, array $data, User $actor, ?UploadedFile $file = null): int
    {
        $this->assertTable($table);
        $payload = $this->validated($table, $data, null, $file);

        if ($table === 'document_templates') {
            $id = $this->templates->create($payload, $actor, $file);
        } else {
            if ($table === 'schools' && ! array_key_exists('is_active', $payload)) {
                $payload['is_active'] = true;
            }
            $id = (int) DB::table($table)->insertGetId($payload + [
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->audit($actor, 'master.created', $table, $id, null, $this->row($table, $id));

        return $id;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(string $table, int $id, array $data, User $actor, ?UploadedFile $file = null): void
    {
        $this->assertTable($table);
        $current = $this->row($table, $id);
        abort_if($current === null, 404);

        $payload = $this->validated($table, $data, $id, $file);

        if ($table === 'document_templates') {
            $this->templates->update($id, $payload, $actor, $file);
        } else {
            DB::table($table)->where('id', $id)->update($payload + ['updated_at' => now()]);
        }

        $this->audit($actor, 'master.updated', $table, $id, $current, $this->row($table, $id));
    }

    public function disable(string $table, int $id, User $actor): void
    {
        $this->assertTable($table);
        $current = $this->row($table, $id);
        abort_if($current === null, 404);

        if ($table === 'document_templates') {
            $this->templates->disable($id);
        } else {
            $update = ['status' => 'inactive', 'updated_at' => now()];
            if ($table === 'schools') {
                $update['is_active'] = false;
            }
            DB::table($table)->where('id', $id)->update($update);
        }

        $this->audit($actor, 'master.disabled', $table, $id, $current, $this->row($table, $id));
    }

    public function delete(string $table, int $id, User $actor): void
    {
        $this->assertTable($table);
        $current = $this->row($table, $id);
        abort_if($current === null, 404);

        $inUse = match ($table) {
            'regions' => DB::table('regions')->where('parent_id', $id)->exists()
                || DB::table('schools')->where('region_id', $id)->exists(),
            'education_levels' => DB::table('schools')->where('education_level_id', $id)->exists(),
            'schools' => DB::table('gtk_profiles')->where('school_id', $id)->exists(),
            'document_templates' => DB::table('tte_documents')->where('template_id', $id)->exists(),
            default => false,
        };

        abort_if(
            $inUse,
            422,
            'Data master tidak dapat dihapus karena masih direferensikan oleh data lain. Nonaktifkan sebagai gantinya.',
        );

        DB::table($table)->where('id', $id)->delete();

        if ($table === 'document_templates' && isset($current->file_path) && is_string($current->file_path) && $current->file_path !== '') {
            Storage::disk('private')->delete($current->file_path);
        }

        $this->audit($actor, 'master.deleted', $table, $id, $current, null);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(string $table, array $data, ?int $ignoreId, ?UploadedFile $file): array
    {
        $unique = fn (string $column) => Rule::unique($table, $column)->ignore($ignoreId);

        $rules = match ($table) {
            'regions' => [
                'name' => ['required', 'string', 'max:255'],
                'code' => ['required', 'string', 'max:50', $unique('code')],
                'type' => ['required', Rule::in(['province', 'regency', 'city'])],
                'parent_id' => array_filter([
                    'nullable', 'integer', 'exists:regions,id',
                    $ignoreId !== null ? Rule::notIn([$ignoreId]) : null,
                ]),
            ],
            'education_levels' => [
                'name' => ['required', 'string', 'max:255'],
                'code' => ['required', 'string', 'max:50', $unique('code')],
            ],
            'schools' => [
                'name' => ['required', 'string', 'max:255'],
                'npsn' => ['required', 'digits:8', $unique('npsn')],
                'region_id' => ['required', 'integer', 'exists:regions,id'],
                'education_level_id' => ['required', 'integer', 'exists:education_levels,id'],
                'address' => ['nullable', 'string', 'max:255'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'gtk_profiles' => [
                'name' => ['required', 'string', 'max:255'],
                'nuptk' => ['nullable', 'digits:16', $unique('nuptk')],
                'nip' => ['nullable', 'string', 'max:30', $unique('nip')],
                'user_id' => ['nullable', 'uuid', 'exists:users,id', $unique('user_id')],
                'school_id' => ['nullable', 'integer', 'exists:schools,id'],
                'employment_status' => ['nullable', Rule::in(ReferenceOptions::EMPLOYMENT_STATUSES)],
                'rank_grade' => ['nullable', Rule::in(ReferenceOptions::GRADES)],
            ],
            'sbm_rates', 'tax_rules' => [
                'name' => ['required', 'string', 'max:255'],
                'code' => ['required', 'string', 'max:100'],
                'valid_from' => ['required', 'date'],
                'valid_until' => ['required', 'date', 'after_or_equal:valid_from'],
                'data' => ['nullable', 'string'],
            ],
            'document_templates' => [
                'name' => ['required', 'string', 'max:255'],
                'code' => ['nullable', 'string', 'max:100'],
                'type' => ['required', Rule::in(array_keys(DocumentTemplateService::TYPES))],
                'html_body' => ['nullable', 'string'],
                'version' => ['nullable', 'integer', 'min:1'],
                'is_active' => ['sometimes', 'boolean'],
                'file' => ['nullable', 'file', 'mimes:html,htm,pdf', 'max:5120'],
            ],
            default => [],
        };

        validator($data + ['file' => $file], $rules)->validate();

        if (in_array($table, ['sbm_rates', 'tax_rules'], true) && $this->overlap($table, $data, $ignoreId)) {
            throw ValidationException::withMessages([
                'valid_from' => 'Masa berlaku bertumpang tindih dengan data aktif lain.',
            ]);
        }

        $payload = collect($data)->only(match ($table) {
            'regions' => ['name', 'code', 'type', 'parent_id'],
            'education_levels' => ['name', 'code'],
            'schools' => ['name', 'npsn', 'region_id', 'education_level_id', 'address', 'is_active'],
            'gtk_profiles' => ['name', 'nuptk', 'nip', 'user_id', 'school_id', 'employment_status', 'rank_grade'],
            'sbm_rates', 'tax_rules' => ['name', 'code', 'valid_from', 'valid_until', 'data'],
            'document_templates' => ['name', 'code', 'type', 'html_body', 'version', 'is_active'],
            default => [],
        })->all();

        foreach (['parent_id', 'nuptk', 'nip', 'user_id', 'school_id', 'version', 'address', 'employment_status', 'rank_grade'] as $nullable) {
            if (array_key_exists($nullable, $payload) && ($payload[$nullable] === '' || $payload[$nullable] === null)) {
                $payload[$nullable] = null;
            }
        }

        if (array_key_exists('is_active', $payload)) {
            $payload['is_active'] = (bool) $payload['is_active'];
        }

        if ($table === 'document_templates' && ! array_key_exists('is_active', $payload)) {
            $payload['is_active'] = false;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function overlap(string $table, array $data, ?int $ignoreId): bool
    {
        $from = (string) ($data['valid_from'] ?? '');
        $until = (string) ($data['valid_until'] ?? '');

        return DB::table($table)
            ->where('status', 'active')
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->where(function ($query) use ($from, $until) {
                $query->whereBetween('valid_from', [$from, $until])
                    ->orWhereBetween('valid_until', [$from, $until])
                    ->orWhere(fn ($inner) => $inner->where('valid_from', '<=', $from)->where('valid_until', '>=', $until));
            })
            ->exists();
    }

    private function row(string $table, int $id): ?object
    {
        return DB::table($table)->where('id', $id)->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function sanitizeForAudit(string $table, ?object $row): array
    {
        if ($row === null) {
            return [];
        }

        $values = (array) $row;

        if ($table === 'gtk_profiles') {
            unset($values['nik_encrypted'], $values['data']);
        }

        if ($table === 'document_templates') {
            unset($values['html_body']);
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>|object|null  $before
     * @param  array<string, mixed>|object|null  $after
     */
    private function audit(User $actor, string $event, string $table, int $id, array|object|null $before, array|object|null $after): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => $event,
            'ip_address' => request()->ip(),
            'metadata' => json_encode(['table' => $table, 'id' => $id]),
            'before_values' => $before === null ? null : json_encode($this->sanitizeForAudit($table, is_object($before) ? $before : (object) $before)),
            'after_values' => $after === null ? null : json_encode($this->sanitizeForAudit($table, is_object($after) ? $after : (object) $after)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
