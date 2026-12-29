<?php

namespace App\Http\Controllers;

use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\SystemSettingService;
use App\Support\AuditActionLabel;
use App\Support\OfficeIdentity;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class SuperAdminController extends Controller
{
    /** @var array<int, string> */
    private const INTEGRATION_PROVIDERS = ['dapodik', 'ocr', 'bsre', 'whatsapp', 'email', 'sinde', 'srikandi'];

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function logAudit(User $actor, string $event, array $metadata = [], ?array $before = null, ?array $after = null): void
    {
        DB::table('audit_logs')->insert([
            'user_id' => $actor->id,
            'event' => $event,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'metadata' => json_encode($metadata),
            'before_values' => $before ? json_encode($before) : null,
            'after_values' => $after ? json_encode($after) : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function dashboard(): Response
    {
        return Inertia::render('SuperAdmin/Dashboard', [
            'stats' => [
                'admins' => User::whereHas('roles', fn ($q) => $q->where('role', 'admin_bgtk'))->count(),
                'active_users' => User::where('is_active', true)->count(),
                'integrations' => IntegrationSetting::count(),
                'audit_logs' => DB::table('audit_logs')->count(),
            ],
            'integrations' => IntegrationSetting::all(['id', 'provider', 'manual_mode', 'credentials'])
                ->map(fn (IntegrationSetting $row) => [
                    'id' => $row->id,
                    'provider' => $row->provider,
                    'connected' => ! $row->manual_mode && ! empty($row->credentials),
                ])
                ->values(),
            'recentAudits' => DB::table('audit_logs')
                ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
                ->select('audit_logs.id', 'audit_logs.event', 'audit_logs.ip_address', 'audit_logs.created_at', 'users.name as actor_name')
                ->latest('audit_logs.id')
                ->limit(5)
                ->get()
                ->map(fn ($log) => tap($log, fn ($row) => $row->event_label = AuditActionLabel::label((string) $row->event))),
        ]);
    }

    public function recover(Request $r, User $user): RedirectResponse
    {
        abort_if($user->hasRole('super_admin'), 403, 'Akun Super Admin tidak dapat dipulihkan dari layar ini.');
        $min = max(8, (int) SystemSettingService::get('password_min', 12));
        $v = $r->validate([
            'password' => ['required', 'string', 'min:'.$min, 'confirmed'],
        ]);

        $user->forceFill([
            'password' => Hash::make($v['password']),
            'must_change_password' => true,
            'is_active' => true,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->logAudit($r->user(), 'super_admin.account_recovered', ['user_id' => $user->id, 'email' => $user->email]);

        return back()->with('status', 'Akses akun dipulihkan: 2FA direset dan sandi baru disimpan.');
    }

    public function integrations(): Response
    {
        $rows = IntegrationSetting::all()->keyBy('provider');

        return Inertia::render('SuperAdmin/Integrations', [
            'providers' => self::INTEGRATION_PROVIDERS,
            'integrations' => collect(self::INTEGRATION_PROVIDERS)->map(function ($provider) use ($rows) {
                $row = $rows->get($provider);

                return [
                    'provider' => $provider,
                    'connected' => $row !== null && ! $row->manual_mode && ! empty($row->credentials),
                ];
            })->values(),
        ]);
    }

    public function security(): Response
    {
        $defaults = [
            'enforce_2fa' => (bool) config('sipk.enforce_2fa', true),
            'two_factor_roles' => (array) config('sipk.two_factor_roles', []),
            'password_min' => 12,
            'audit_retention_days' => 365,
            'session_lifetime_minutes' => (int) config('session.lifetime', 120),
        ];

        return Inertia::render('SuperAdmin/Security', [
            'security' => [
                'enforce_2fa' => (bool) SystemSettingService::get('enforce_2fa', $defaults['enforce_2fa']),
                'two_factor_roles' => SystemSettingService::getJson('two_factor_roles', $defaults['two_factor_roles']),
                'password_min' => (int) SystemSettingService::get('password_min', $defaults['password_min']),
                'audit_retention_days' => (int) SystemSettingService::get('audit_retention_days', $defaults['audit_retention_days']),
                'session_lifetime_minutes' => (int) SystemSettingService::get('session_lifetime_minutes', $defaults['session_lifetime_minutes']),
                'audit_count' => DB::table('audit_logs')->count(),
            ],
            'availableRoles' => array_values(array_diff(
                (array) config('sipk.roles', []),
                (array) config('sipk.pending_roles', []),
            )),
        ]);
    }

    public function updateSecurity(Request $r): RedirectResponse
    {
        $v = $r->validate([
            'enforce_2fa' => ['required', 'boolean'],
            'two_factor_roles' => ['required', 'array'],
            'two_factor_roles.*' => ['string', Rule::in((array) config('sipk.roles', []))],
            'password_min' => ['required', 'integer', 'min:8', 'max:64'],
            'audit_retention_days' => ['required', 'integer', 'min:30', 'max:3650'],
            'session_lifetime_minutes' => ['required', 'integer', 'min:15', 'max:480'],
        ]);

        $keys = ['enforce_2fa', 'two_factor_roles', 'password_min', 'audit_retention_days', 'session_lifetime_minutes'];
        $before = [];
        foreach ($keys as $key) {
            $before[$key] = SystemSettingService::get($key);
        }
        SystemSettingService::set('enforce_2fa', (bool) $v['enforce_2fa']);
        SystemSettingService::set('two_factor_roles', array_values(array_unique($v['two_factor_roles'])));
        SystemSettingService::set('password_min', (int) $v['password_min']);
        SystemSettingService::set('audit_retention_days', (int) $v['audit_retention_days']);
        SystemSettingService::set('session_lifetime_minutes', (int) $v['session_lifetime_minutes']);

        $this->logAudit($r->user(), 'super_admin.security_updated', [], $before, [
            'enforce_2fa' => (bool) $v['enforce_2fa'],
            'two_factor_roles' => array_values(array_unique($v['two_factor_roles'])),
            'password_min' => (int) $v['password_min'],
            'audit_retention_days' => (int) $v['audit_retention_days'],
            'session_lifetime_minutes' => (int) $v['session_lifetime_minutes'],
        ]);

        return back()->with('status', 'Kebijakan keamanan disimpan.');
    }

    public function office(): Response
    {
        return Inertia::render('SuperAdmin/Office', [
            'office' => OfficeIdentity::all(),
            'labels' => collect(OfficeIdentity::FIELDS)->map(fn (array $field) => $field[0]),
        ]);
    }

    public function updateOffice(Request $r): RedirectResponse
    {
        $rules = collect(OfficeIdentity::FIELDS)->map(fn (array $field, string $key) => [
            in_array($key, ['province', 'city'], true) ? 'required' : 'nullable',
            'string',
            'max:'.$field[1],
            ...(str_ends_with($key, '_nip') ? ['regex:/^[0-9 ]+$/'] : []),
        ])->all();
        $v = $r->validate($rules, ['*.regex' => 'NIP hanya boleh berisi angka.'], collect(OfficeIdentity::FIELDS)->map(fn (array $field) => $field[0])->all());

        $before = OfficeIdentity::all();
        foreach (array_keys(OfficeIdentity::FIELDS) as $key) {
            SystemSettingService::set('bgtk_'.$key, trim((string) ($v[$key] ?? '')));
        }
        $this->logAudit($r->user(), 'super_admin.office_updated', [], $before, OfficeIdentity::all());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Identitas balai disimpan. Surat dan dokumen baru memakai data ini.']);

        return back();
    }

    public function audit(Request $r): Response
    {
        $filters = $this->auditFilters($r);
        $paginator = $this->auditQuery($filters)->paginate(25)->withQueryString();

        $actors = DB::table('audit_logs')
            ->whereNotNull('user_id')
            ->join('users', 'users.id', '=', 'audit_logs.user_id')
            ->select('users.id', 'users.name')
            ->distinct()
            ->orderBy('users.name')
            ->get();

        return Inertia::render('SuperAdmin/Audit', [
            'logs' => array_map(fn ($log) => $this->mapAuditRow($log), $paginator->items()),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
            ],
            'filters' => $filters,
            'actors' => $actors,
        ]);
    }

    public function exportAudit(Request $r): SymfonyResponse
    {
        $filters = $this->auditFilters($r);
        $rows = $this->auditQuery($filters)->limit(5000)->get();

        $csv = "waktu,aksi,aktor,email,ip,metadata,before,after\r\n";
        foreach ($rows as $row) {
            $csv .= '"'.($row->created_at ?? '').'","'.str_replace('"', '""', (string) $row->event).'","'
                .str_replace('"', '""', (string) ($row->actor_name ?? '')).'","'
                .str_replace('"', '""', (string) ($row->actor_email ?? '')).'","'
                .str_replace('"', '""', (string) ($row->ip_address ?? '')).'","'
                .str_replace('"', '""', (string) ($row->metadata ?? '')).'","'
                .str_replace('"', '""', (string) ($row->before_values ?? '')).'","'
                .str_replace('"', '""', (string) ($row->after_values ?? ''))."\"\r\n";
        }

        $this->logAudit($r->user(), 'audit_logs.exported', ['filters' => $filters]);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="audit-log.csv"',
        ]);
    }

    public function destroyAudit(Request $r, int $id): RedirectResponse
    {
        $row = DB::table('audit_logs')->where('id', $id)->first();
        abort_if($row === null, 404);

        DB::table('audit_logs')->where('id', $id)->delete();

        return back()->with('status', 'Catatan audit dihapus.');
    }

    public function clearAudit(Request $r): RedirectResponse
    {
        $filters = $this->auditFilters($r);
        $ids = $this->auditQuery($filters)->pluck('audit_logs.id');
        $deleted = $ids->isEmpty() ? 0 : DB::table('audit_logs')->whereIn('id', $ids)->delete();

        return back()->with('status', "{$deleted} catatan audit dihapus.");
    }

    /** @return array{actor_id: string, event: string, date_from: string, date_to: string, q: string} */
    private function auditFilters(Request $r): array
    {
        return [
            'actor_id' => trim((string) $r->query('actor_id', '')),
            'event' => trim((string) $r->query('event', '')),
            'date_from' => trim((string) $r->query('date_from', '')),
            'date_to' => trim((string) $r->query('date_to', '')),
            'q' => trim((string) $r->query('q', '')),
        ];
    }

    /**
     * @param  array{actor_id: string, event: string, date_from: string, date_to: string, q: string}  $filters
     * @return Builder
     */
    private function auditQuery(array $filters)
    {
        return DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->select(
                'audit_logs.id',
                'audit_logs.event',
                'audit_logs.user_id',
                'audit_logs.ip_address',
                'audit_logs.metadata',
                'audit_logs.before_values',
                'audit_logs.after_values',
                'audit_logs.created_at',
                'users.name as actor_name',
                'users.email as actor_email',
            )
            ->when($filters['actor_id'] !== '', fn ($q) => $q->where('audit_logs.user_id', $filters['actor_id']))
            ->when($filters['event'] !== '', fn ($q) => $q->where('audit_logs.event', 'like', '%'.$filters['event'].'%'))
            ->when($filters['date_from'] !== '', fn ($q) => $q->whereDate('audit_logs.created_at', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn ($q) => $q->whereDate('audit_logs.created_at', '<=', $filters['date_to']))
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $like = '%'.$filters['q'].'%';
                $q->where(fn ($inner) => $inner->where('audit_logs.event', 'like', $like)
                    ->orWhere('audit_logs.ip_address', 'like', $like)
                    ->orWhere('audit_logs.metadata', 'like', $like)
                    ->orWhere('users.name', 'like', $like)
                    ->orWhere('users.email', 'like', $like));
            })
            ->orderByDesc('audit_logs.id');
    }

    /** @return array<string, mixed> */
    private function mapAuditRow(object $log): array
    {
        $row = (array) $log;
        $metadata = isset($row['metadata']) ? (string) $row['metadata'] : null;
        $before = isset($row['before_values']) ? (string) $row['before_values'] : null;
        $after = isset($row['after_values']) ? (string) $row['after_values'] : null;

        return [
            'id' => $row['id'] ?? null,
            'event' => $row['event'] ?? null,
            'event_label' => AuditActionLabel::label((string) ($row['event'] ?? '')),
            'actor_name' => $row['actor_name'] ?? null,
            'actor_email' => $row['actor_email'] ?? null,
            'ip_address' => $row['ip_address'] ?? null,
            'detail_items' => AuditActionLabel::summarizeDetails($metadata),
            'change_items' => AuditActionLabel::summarizeChanges($before, $after),
            'created_at' => $row['created_at'] ?? null,
        ];
    }
}
