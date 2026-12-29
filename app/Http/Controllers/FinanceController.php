<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\FinancialProfile;
use App\Models\NominativeItem;
use App\Models\NominativeList;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\FinanceDocumentService;
use App\Services\FinanceFoundationService;
use App\Services\NotificationDispatchService;
use App\Support\CommitteeAccess;
use App\Support\OfficeIdentity;
use App\Support\ReferenceOptions;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

class FinanceController
{
    private function isAssignedKeuangan(int $activity, User $user): bool
    {
        return $user->hasRole('panitia') && DB::table('activity_committees')
            ->where('activity_id', $activity)
            ->where('position', 'keuangan')
            ->where('user_id', $user->id)
            ->exists();
    }

    private function isAssignedFinanceViewer(int $activity, User $user): bool
    {
        return $user->hasRole('panitia') && CommitteeAccess::canViewFinance($user, $activity);
    }

    private function allowed(int $activity): void
    {
        $user = auth()->user();
        abort_unless(
            $user->hasRole('admin_bgtk')
                || $this->isAssignedKeuangan($activity, $user)
                || $this->isAssignedFinanceViewer($activity, $user),
            403,
        );
    }

    /**
     * Aksi pengelolaan keuangan: admin_bgtk hanya baca (D25).
     * Panitia posisi keuangan mengelola seluruh tahap keuangan (D16).
     */
    private function canManageFoundation(int $activity): bool
    {
        $user = auth()->user();

        return $user !== null && $this->isAssignedKeuangan($activity, $user);
    }

    private function manageAllowed(int $activity): void
    {
        $user = auth()->user();
        abort_if($user->hasRole('admin_bgtk'), 403, 'Admin BGTK hanya dapat membaca data keuangan.');
        abort_unless($user->hasRole('panitia'), 403);
        abort_unless($this->isAssignedKeuangan($activity, $user), 403);
    }

    /**
     * Batas klaim diturunkan dari tarif aktif (tariff_rates, D22) untuk wilayah
     * kegiatan; bila ada beberapa rute, batas dikalikan jumlah rute.
     */
    private function claimCapFor(Activity $activity, int $routes): ?float
    {
        $today = today()->toDateString();
        $region = $activity->region ?: 'Nasional';
        $rates = DB::table('tariff_rates')
            ->where('is_active', true)
            ->whereIn('component_type', ['uang_harian', 'transport', 'akomodasi'])
            ->where(fn ($q) => $q->where('region_scope', $region)->orWhere('region_scope', 'Nasional'))
            ->whereDate('effective_from', '<=', $today)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today))
            ->get(['component_type', 'amount', 'region_scope']);

        if ($rates->isEmpty()) {
            return null;
        }

        $byComponent = $rates->groupBy('component_type')->map(function ($rows) use ($region) {
            $regional = $rows->firstWhere('region_scope', $region);

            return (float) ($regional->amount ?? $rows->max('amount'));
        });

        return (float) $byComponent->sum() * max(1, $routes);
    }

    private function activeRuleNumber(string $table, ?float $default = null): ?float
    {
        $today = today()->toDateString();
        $row = DB::table($table)
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today))
            ->latest('id')
            ->first();

        if (! $row || $row->data === null || $row->data === '') {
            return $default;
        }

        if (is_numeric($row->data)) {
            return (float) $row->data;
        }

        $decoded = json_decode((string) $row->data, true);
        if (is_array($decoded)) {
            $val = $decoded['rate'] ?? $decoded['max_amount'] ?? $decoded['amount'] ?? null;

            return is_numeric($val) ? (float) $val : $default;
        }

        return $default;
    }

    /**
     * Tarif pajak klaim dari tax_rules bertanggal berlaku (D22/D42):
     * cocokkan status penerima pada financial_profiles lebih dulu, lalu
     * aturan generik aktif, terakhir fallback legacy.
     */
    private function claimTaxPct(?string $recipientStatus): float
    {
        $date = today()->toDateString();
        $base = fn () => DB::table('tax_rules')
            ->where('is_active', true)
            ->whereNotNull('rate_pct')
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date));

        if ($recipientStatus) {
            $rule = $base()->where('recipient_status', $recipientStatus)->latest('id')->first();
            if ($rule) {
                return (float) $rule->rate_pct;
            }
        }

        $rule = $base()->whereNull('recipient_status')->latest('id')->first()
            ?? $base()->latest('id')->first();

        if ($rule) {
            return (float) $rule->rate_pct;
        }

        return $this->activeRuleNumber('tax_rules', 2.0) ?? 2.0;
    }

    public function index(int $activity, FinanceFoundationService $finance): Response
    {
        return Inertia::render('Finance/Index', $this->payload($activity, $finance));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(int $activity, ?FinanceFoundationService $finance = null): array
    {
        $finance ??= app(FinanceFoundationService::class);
        $this->allowed($activity);
        $activityModel = Activity::findOrFail($activity);
        $selectedCount = DB::table('selection_items')->join('selection_proposals', 'selection_proposals.id', '=', 'selection_items.proposal_id')->where('selection_proposals.activity_id', $activity)->where('selection_items.list_type', 'selected')->whereIn('selection_proposals.status', ['approved', 'pending_approval'])->count();
        $budget = DB::table('budget_lines')->where('activity_id', $activity)->get()->map(function ($line) {
            $line->remaining = (float) $line->ceiling - (float) $line->committed - (float) $line->realized;
            $line->absorption_pct = $line->ceiling > 0 ? round(((float) $line->committed + (float) $line->realized) / (float) $line->ceiling * 100, 2) : 0;

            return $line;
        });
        $profiles = DB::table('financial_profiles')->join('users', 'users.id', '=', 'financial_profiles.user_id')->select('financial_profiles.id', 'financial_profiles.user_id', 'financial_profiles.recipient_type', 'financial_profiles.account_holder', 'financial_profiles.account_number_masked', 'financial_profiles.npwp_masked', 'financial_profiles.verification_status', 'users.name')->latest('financial_profiles.id')->get();
        $proposals = DB::table('selection_proposals')->where('activity_id', $activity)->whereIn('status', ['pending_finance_check', 'returned', 'pending_approval', 'approved'])->latest()->get();
        $rabItems = DB::table('activity_rab_items')->where('activity_id', $activity)->orderBy('id')->get(['id', 'description', 'volume', 'unit', 'unit_price', 'total', 'notes']);

        return [
            'activity' => $activityModel,
            'estimate' => $finance->estimate($activityModel, $selectedCount),
            'selectedCount' => $selectedCount,
            'budget' => $budget,
            'rabItems' => $rabItems,
            'rabTotal' => (float) $rabItems->sum('total'),
            'profiles' => $profiles,
            'participantDocuments' => DB::table('application_documents')
                ->join('applications', 'applications.id', '=', 'application_documents.application_id')
                ->join('users', 'users.id', '=', 'applications.user_id')
                ->where('applications.activity_id', $activity)
                ->orderBy('application_documents.id')
                ->get([
                    'application_documents.id',
                    'application_documents.application_id',
                    'application_documents.type',
                    'application_documents.path',
                    'application_documents.status',
                    'application_documents.verification_status',
                    'application_documents.review_note',
                    'users.name as participant_name',
                ]),
            'proposals' => $proposals,
            'budgetSummary' => ['ceiling' => $budget->sum('ceiling'), 'committed' => $budget->sum('committed'), 'realized' => $budget->sum('realized'), 'remaining' => $budget->sum('remaining')],
            'claims' => DB::table('financial_claims')
                ->leftJoin('users', 'users.id', '=', 'financial_claims.user_id')
                ->where('financial_claims.activity_id', $activity)
                ->select('financial_claims.*', 'users.name as claimant_name')
                ->latest('financial_claims.id')
                ->get()
                ->map(function ($claim) {
                    $claim->histories = DB::table('financial_claim_histories')
                        ->leftJoin('users', 'users.id', '=', 'financial_claim_histories.actor_id')
                        ->where('financial_claim_histories.claim_id', $claim->id)
                        ->orderBy('financial_claim_histories.id')
                        ->get(['financial_claim_histories.*', 'users.name as actor_name']);
                    $claim->receipt_rows = DB::table('financial_claim_receipts')->where('claim_id', $claim->id)->orderBy('route_index')->orderBy('id')->get();

                    return $claim;
                }),
            'commitments' => DB::table('budget_commitments')
                ->leftJoin('budget_lines', 'budget_lines.id', '=', 'budget_commitments.budget_line_id')
                ->where('budget_commitments.activity_id', $activity)
                ->latest('budget_commitments.id')
                ->limit(50)
                ->get(['budget_commitments.*', 'budget_lines.account_code']),
            'claimWindow' => [
                'opens_at' => $activityModel->claim_opens_at?->toDateTimeString(),
                'closes_at' => $activityModel->claim_closes_at?->toDateTimeString(),
            ],
            'attendees' => DB::table('session_attendees')
                ->join('users', 'users.id', '=', 'session_attendees.user_id')
                ->join('class_sessions', 'class_sessions.id', '=', 'session_attendees.class_session_id')
                ->where('class_sessions.activity_id', $activity)
                ->whereIn('session_attendees.attendee_type', ['panitia', 'narasumber'])
                ->orderBy('class_sessions.starts_at')
                ->orderBy('session_attendees.id')
                ->get([
                    'session_attendees.id',
                    'session_attendees.attendee_type',
                    'session_attendees.status',
                    'session_attendees.note',
                    'users.name as user_name',
                    'class_sessions.title as session_title',
                ]),
            'canManageFoundation' => $this->canManageFoundation($activity),
            'isReadOnly' => ! $this->canManageFoundation($activity),
            'taxStatuses' => ReferenceOptions::recipientTaxStatusOptions(),
        ];
    }

    public function budget(Request $r, int $activity): RedirectResponse
    {
        $this->manageAllowed($activity);
        $v = $r->validate([
            'account_code' => 'required|string|max:50',
            'description' => 'required|string|max:255',
            'ceiling' => 'required|numeric|min:0',
            'component_type' => 'nullable|in:uang_harian,transport,honor_fasilitator,akomodasi,umum',
        ]);
        DB::transaction(function () use ($v, $activity) {
            $line = DB::table('budget_lines')->where('activity_id', $activity)->where('account_code', $v['account_code'])->lockForUpdate()->first();
            $before = $line ? (array) $line : null;
            if ($line) {
                abort_if((float) $v['ceiling'] < (float) $line->committed + (float) $line->realized, 422, 'Pagu tidak boleh di bawah komitmen dan realisasi.');
                DB::table('budget_lines')->where('id', $line->id)->update(['description' => $v['description'], 'account_name' => $v['description'], 'component_type' => $v['component_type'] ?? null, 'ceiling' => $v['ceiling'], 'updated_by' => auth()->id(), 'updated_at' => now()]);
                $after = (array) DB::table('budget_lines')->where('id', $line->id)->first();
            } else {
                $id = DB::table('budget_lines')->insertGetId($v + ['activity_id' => $activity, 'account_name' => $v['description'], 'created_by' => auth()->id(), 'updated_by' => auth()->id(), 'committed' => 0, 'realized' => 0, 'created_at' => now(), 'updated_at' => now()]);
                $after = (array) DB::table('budget_lines')->where('id', $id)->first();
            }
            DB::table('audit_logs')->insert(['user_id' => auth()->id(), 'event' => 'budget_line.updated', 'metadata' => json_encode(['activity_id' => $activity]), 'before_values' => $before ? json_encode($before) : null, 'after_values' => json_encode($after), 'created_at' => now(), 'updated_at' => now()]);
        });

        return back();
    }

    public function claim(Request $r, int $activity): RedirectResponse
    {
        abort_unless(auth()->user()->hasRole('peserta'), 403);
        $this->assertParticipantMayClaim($activity);

        $stored = $this->storeClaim($r, $activity, null);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'financial_claim.submitted',
            'ip_address' => $r->ip(),
            'metadata' => json_encode(['activity_id' => $activity, 'claim_id' => $stored['claim_id'], 'amount' => $stored['amount']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back();
    }

    public function reviseClaim(Request $r, int $activity, int $claim): RedirectResponse
    {
        abort_unless(auth()->user()->hasRole('peserta'), 403);
        $row = DB::table('financial_claims')->where('id', $claim)->where('activity_id', $activity)->where('user_id', auth()->id())->firstOrFail();
        abort_unless(in_array($row->status, ['draft', 'returned'], true), 422, 'Klaim yang sudah diverifikasi tidak dapat direvisi.');
        $this->assertParticipantMayClaim($activity);

        $stored = $this->storeClaim($r, $activity, $claim);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'financial_claim.revised',
            'ip_address' => $r->ip(),
            'metadata' => json_encode(['activity_id' => $activity, 'claim_id' => $stored['claim_id'], 'amount' => $stored['amount']]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back();
    }

    public function claimsPage(Request $r, int $activity): Response
    {
        abort_unless(auth()->user()->hasRole('peserta'), 403);
        $enrolled = DB::table('applications')->where('activity_id', $activity)->where('user_id', auth()->id())->exists();
        abort_unless($enrolled, 403);
        $activityModel = Activity::findOrFail($activity);

        $claims = DB::table('financial_claims')
            ->where('activity_id', $activity)
            ->where('user_id', auth()->id())
            ->latest('id')
            ->get()
            ->map(function ($claim) {
                $claim->histories = DB::table('financial_claim_histories')
                    ->leftJoin('users', 'users.id', '=', 'financial_claim_histories.actor_id')
                    ->where('financial_claim_histories.claim_id', $claim->id)
                    ->orderBy('financial_claim_histories.id')
                    ->get(['financial_claim_histories.*', 'users.name as actor_name']);
                $claim->receipt_rows = DB::table('financial_claim_receipts')->where('claim_id', $claim->id)->orderBy('id')->get();

                return $claim;
            });

        return Inertia::render('Applications/Claims', [
            'activity' => $activityModel,
            'claims' => $claims,
            'claimWindow' => [
                'opens_at' => $activityModel->claim_opens_at?->toDateTimeString(),
                'closes_at' => $activityModel->claim_closes_at?->toDateTimeString(),
                'is_open' => $this->claimWindowOpen($activityModel),
            ],
        ]);
    }

    private function claimWindowOpen(Activity $activity): bool
    {
        $now = now();
        if ($activity->claim_opens_at && $now->lt($activity->claim_opens_at)) {
            return false;
        }
        if ($activity->claim_closes_at && $now->gt($activity->claim_closes_at)) {
            return false;
        }

        return true;
    }

    private function assertParticipantMayClaim(int $activity): void
    {
        $userId = auth()->id();
        $application = DB::table('applications')->where('activity_id', $activity)->where('user_id', $userId)->first();
        abort_if($application === null, 403);
        abort_unless(in_array($application->status, ['selected', 'confirmed', 'active_participant', 'passed'], true), 422, 'Status pendaftaran Anda belum memenuhi syarat klaim.');

        $activityModel = Activity::findOrFail($activity);
        abort_unless($this->claimWindowOpen($activityModel), 422, 'Jendela pengajuan klaim belum dibuka atau sudah ditutup.');

        if (in_array(strtolower((string) $activityModel->mode), ['luring', 'hybrid'], true)) {
            $sessionIds = DB::table('class_sessions')->where('activity_id', $activity)->pluck('id');
            if ($sessionIds->isNotEmpty()) {
                $validated = DB::table('attendance_records')
                    ->where('user_id', $userId)
                    ->whereIn('class_session_id', $sessionIds)
                    ->where(function ($q) {
                        $q->where('validation_status', 'validated')->orWhere('status', 'present');
                    })
                    ->exists();
                abort_unless($validated, 422, 'Klaim memerlukan minimal satu presensi tervalidasi.');
            }
        }
    }

    /**
     * @return array{claim_id: int, amount: float}
     */
    private function storeClaim(Request $r, int $activity, ?int $claimId): array
    {
        $v = $r->validate([
            'amount' => 'required|numeric|min:1',
            'note' => 'nullable|string|max:2000',
            'routes' => 'nullable|array|max:5',
            'routes.*.from' => 'required_with:routes|string|max:200',
            'routes.*.to' => 'required_with:routes|string|max:200',
            'routes.*.amount' => 'nullable|numeric|min:0',
            'receipts' => 'nullable|array|max:5',
            'receipts.*' => 'file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $routesInput = is_array($v['routes'] ?? null) ? $v['routes'] : [];
        $routeSum = 0.0;
        $hasRouteAmount = false;
        foreach ($routesInput as $route) {
            if (is_array($route) && isset($route['amount']) && is_numeric($route['amount'])) {
                $hasRouteAmount = true;
                $routeSum += (float) $route['amount'];
            }
        }
        if ($hasRouteAmount && $routeSum < (float) $v['amount']) {
            throw ValidationException::withMessages(['amount' => 'Nominal klaim melebihi total nominal bukti/rute.']);
        }

        $activityModel = Activity::findOrFail($activity);
        $tariffCap = $this->claimCapFor($activityModel, count($v['routes'] ?? []));
        abort_if($tariffCap !== null && (float) $v['amount'] > $tariffCap, 422, 'Nominal melebihi batas tarif berlaku pada tariff_rates.');

        $profileStatus = DB::table('financial_profiles')->where('user_id', auth()->id())->value('recipient_tax_status');
        $taxPct = $this->claimTaxPct(is_string($profileStatus) ? $profileStatus : null);
        $tax = round((float) $v['amount'] * ($taxPct / 100), 2);

        $storedReceipts = [];
        foreach ($r->file('receipts', []) as $file) {
            $path = $file->store('finance-receipts/'.$activity.'/'.auth()->id(), 'private');
            $storedReceipts[] = [
                'path' => $path,
                'name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize(),
            ];
        }

        $payload = [
            'activity_id' => $activity,
            'user_id' => auth()->id(),
            'amount' => $v['amount'],
            'gross_amount' => $v['amount'],
            'tax_amount' => $tax,
            'net_amount' => (float) $v['amount'] - $tax,
            'routes' => json_encode($v['routes'] ?? []),
            'receipts' => json_encode($storedReceipts),
            'note' => $v['note'] ?? null,
            'status' => 'draft',
            'locked_at' => null,
            'revision_note' => null,
            'reviewed_by' => null,
            'updated_at' => now(),
        ];

        return DB::transaction(function () use ($payload, $claimId, $v, $storedReceipts) {
            if ($claimId) {
                DB::table('financial_claims')->where('id', $claimId)->update($payload);
                DB::table('financial_claim_receipts')->where('claim_id', $claimId)->delete();
                $id = $claimId;
            } else {
                $payload['created_at'] = now();
                $id = DB::table('financial_claims')->insertGetId($payload);
            }

            $routes = $v['routes'] ?? [];
            $primary = $storedReceipts[0] ?? null;
            $routeIndex = 0;
            foreach ($routes as $index => $route) {
                $receipt = $storedReceipts[$index] ?? $primary;
                if (! $receipt) {
                    continue;
                }
                DB::table('financial_claim_receipts')->insert([
                    'claim_id' => $id,
                    'route_index' => $routeIndex++,
                    'route_from' => $route['from'] ?? null,
                    'route_to' => $route['to'] ?? null,
                    'amount' => (float) ($route['amount'] ?? $v['amount']),
                    'path' => $receipt['path'],
                    'original_name' => $receipt['name'],
                    'mime' => $receipt['mime'] ?? null,
                    'size' => (int) $receipt['size'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            if ($routes === []) {
                foreach ($storedReceipts as $receipt) {
                    DB::table('financial_claim_receipts')->insert([
                        'claim_id' => $id,
                        'route_index' => $routeIndex++,
                        'amount' => (float) $v['amount'],
                        'path' => $receipt['path'],
                        'original_name' => $receipt['name'],
                        'mime' => $receipt['mime'] ?? null,
                        'size' => (int) $receipt['size'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            return ['claim_id' => $id, 'amount' => (float) $v['amount']];
        });
    }

    public function receipt(Request $r, int $activity, int $claim, int $index): StreamedResponse
    {
        $row = DB::table('financial_claims')
            ->where('id', $claim)
            ->where('activity_id', $activity)
            ->firstOrFail();

        if ($row->user_id !== auth()->id()) {
            $this->allowed($activity);
        }

        $claimReceipt = DB::table('financial_claim_receipts')->where('claim_id', $claim)->orderBy('id')->skip($index)->first();
        $receipts = json_decode((string) $row->receipts, true) ?: [];
        $path = $claimReceipt->path ?? ($receipts[$index]['path'] ?? null);
        abort_unless($path, 404);
        abort_unless(Storage::disk('private')->exists($path), 404);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'finance_receipt.downloaded',
            'ip_address' => $r->ip(),
            'metadata' => json_encode(['activity_id' => $activity, 'claim_id' => $claim, 'index' => $index]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Storage::disk('private')->download($path, $claimReceipt->original_name ?? ($receipts[$index]['name'] ?? 'bukti-klaim'));
    }

    public function transition(Request $r, int $activity, int $claim): RedirectResponse
    {
        $v = $r->validate([
            'status' => 'required|in:verified,paid,returned',
            'note' => 'nullable|string|max:2000',
            'budget_line_id' => 'nullable|integer|exists:budget_lines,id',
        ]);

        $this->manageAllowed($activity);

        $allowedTransitions = [
            'draft' => ['verified', 'returned'],
            'returned' => ['verified'],
            'verified' => ['paid', 'returned'],
        ];

        DB::transaction(function () use ($activity, $claim, $v, $allowedTransitions) {
            $c = DB::table('financial_claims')->where('id', $claim)->where('activity_id', $activity)->lockForUpdate()->firstOrFail();
            abort_if($c->locked_at !== null && $v['status'] !== 'returned', 422, 'Klaim sudah dikunci dan tidak dapat diubah.');
            $validNext = $allowedTransitions[$c->status] ?? [];
            abort_unless(in_array($v['status'], $validNext, true), 422, 'Transisi status klaim tidak valid.');

            if ($v['status'] === 'paid') {
                abort_if(
                    empty($c->payment_proof_path) && empty($c->payment_reference),
                    422,
                    'Bukti pembayaran (bukti transfer/SP2D atau referensi pembayaran) wajib diunggah sebelum menandai klaim lunas.',
                );
            }

            if ($v['status'] === 'verified') {
                $invalidReceipts = DB::table('financial_claim_receipts')
                    ->where('claim_id', $claim)
                    ->whereIn('verification_status', ['kurang_bukti', 'ditolak'])
                    ->count();
                abort_if(
                    $invalidReceipts > 0,
                    422,
                    'Masih ada bukti klaim berstatus Kurang Bukti/Ditolak. Perbaiki verifikasi bukti sebelum memverifikasi klaim.',
                );
            }

            $budget = DB::table('budget_lines')
                ->where('activity_id', $activity)
                ->when(! empty($v['budget_line_id']), fn ($q) => $q->where('id', $v['budget_line_id']))
                ->lockForUpdate()
                ->first();

            $claimAmount = (float) ($c->net_amount ?? $c->amount);

            if ($budget) {
                if (in_array($c->status, ['draft', 'returned'], true) && $v['status'] === 'verified') {
                    $remaining = (float) $budget->ceiling - (float) $budget->committed - (float) $budget->realized;
                    abort_if($remaining < $claimAmount, 422, 'Pagu anggaran tersisa tidak mencukupi.');
                    DB::table('budget_lines')->where('id', $budget->id)->update([
                        'committed' => (float) $budget->committed + $claimAmount,
                        'updated_at' => now(),
                    ]);
                } elseif ($c->status === 'verified' && $v['status'] === 'returned') {
                    DB::table('budget_lines')->where('id', $budget->id)->update([
                        'committed' => max(0, (float) $budget->committed - $claimAmount),
                        'updated_at' => now(),
                    ]);
                } elseif ($c->status === 'verified' && $v['status'] === 'paid') {
                    DB::table('budget_lines')->where('id', $budget->id)->update([
                        'committed' => max(0, (float) $budget->committed - $claimAmount),
                        'realized' => (float) $budget->realized + $claimAmount,
                        'updated_at' => now(),
                    ]);
                }
            }

            $before = (array) $c;
            DB::table('financial_claims')->where('id', $claim)->update([
                'status' => $v['status'],
                'note' => $v['status'] === 'returned' ? ($v['note'] ?? null) : $c->note,
                'revision_note' => $v['status'] === 'returned' ? ($v['note'] ?? null) : $c->revision_note,
                'reviewed_by' => auth()->id(),
                'locked_at' => $v['status'] === 'paid' ? now() : $c->locked_at,
                'updated_at' => now(),
            ]);

            DB::table('financial_claim_histories')->insert([
                'claim_id' => $claim,
                'actor_id' => auth()->id(),
                'from_status' => $c->status,
                'to_status' => $v['status'],
                'note' => $v['note'] ?? null,
                'before_values' => json_encode($before),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back();
    }

    /**
     * Unggah bukti transfer/SP2D dan referensi pembayaran klaim transport.
     */
    public function uploadClaimPaymentProof(Request $r, int $activity, int $claim): RedirectResponse
    {
        $this->manageAllowed($activity);

        $v = $r->validate([
            'payment_reference' => 'nullable|string|max:255',
            'payment_proof' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $row = DB::table('financial_claims')->where('id', $claim)->where('activity_id', $activity)->firstOrFail();
        abort_if($row->status === 'paid', 409, 'Klaim sudah dibayar dan dikunci.');

        $hasFile = $r->hasFile('payment_proof');
        abort_if(! $hasFile && empty($v['payment_reference'] ?? null), 422, 'Unggah bukti pembayaran atau isi referensi pembayaran.');

        $path = $row->payment_proof_path;
        $name = $row->payment_proof_name;
        if ($hasFile) {
            $file = $r->file('payment_proof');
            $path = $file->store('finance/claim-payment-proofs/'.$activity, 'private');
            $name = $file->getClientOriginalName();
        }

        DB::table('financial_claims')->where('id', $claim)->update([
            'payment_proof_path' => $path,
            'payment_proof_name' => $name,
            'payment_reference' => $v['payment_reference'] ?? $row->payment_reference,
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $r->user()?->id,
            'event' => 'claim.payment_proof_uploaded',
            'ip_address' => $r->ip(),
            'metadata' => json_encode([
                'activity_id' => $activity,
                'claim_id' => $claim,
                'payment_reference' => $v['payment_reference'] ?? $row->payment_reference,
                'file_name' => $name,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bukti pembayaran klaim disimpan.']);

        return back();
    }

    /**
     * Verifikasi per item bukti klaim (Valid / Kurang Bukti / Ditolak).
     */
    public function verifyClaimReceipt(Request $r, int $activity, int $claim, int $receipt): RedirectResponse
    {
        $this->manageAllowed($activity);

        $v = $r->validate([
            'status' => ['required', 'in:valid,kurang_bukti,ditolak'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $claimRow = DB::table('financial_claims')->where('id', $claim)->where('activity_id', $activity)->firstOrFail();
        $row = DB::table('financial_claim_receipts')->where('id', $receipt)->where('claim_id', $claimRow->id)->firstOrFail();

        DB::table('financial_claim_receipts')->where('id', $row->id)->update([
            'verification_status' => $v['status'],
            'verification_note' => $v['note'] ?? null,
            'verified_by' => $r->user()?->id,
            'verified_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $r->user()?->id,
            'event' => 'claim.receipt_verified',
            'ip_address' => $r->ip(),
            'metadata' => json_encode([
                'activity_id' => $activity,
                'claim_id' => $claim,
                'receipt_id' => $row->id,
                'status' => $v['status'],
                'note' => $v['note'] ?? null,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Status verifikasi bukti klaim disimpan.']);

        return back();
    }

    public function verifyApplicationDocument(Request $request, int $activity, int $document): RedirectResponse
    {
        $this->manageAllowed($activity);

        $data = $request->validate([
            'status' => ['required', Rule::in(['valid', 'needs_revision'])],
            'note' => ['nullable', 'required_if:status,needs_revision', 'string', 'max:1000'],
        ]);
        $row = DB::table('application_documents')
            ->join('applications', 'applications.id', '=', 'application_documents.application_id')
            ->where('applications.activity_id', $activity)
            ->where('application_documents.id', $document)
            ->select('application_documents.*')
            ->first();
        abort_if($row === null, 404);

        DB::table('application_documents')->where('id', $document)->update([
            'status' => $data['status'],
            'verification_status' => $data['status'],
            'review_note' => $data['note'] ?? null,
            'verified_by' => $request->user()?->id,
            'verified_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('audit_logs')->insert([
            'user_id' => $request->user()?->id,
            'event' => 'application_document.finance_reviewed',
            'ip_address' => $request->ip(),
            'metadata' => json_encode(['activity_id' => $activity, 'document_id' => $document]),
            'before_values' => json_encode(['status' => $row->status]),
            'after_values' => json_encode(['status' => $data['status'], 'note' => $data['note'] ?? null]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back();
    }

    /**
     * SPD per peserta/fasilitator berdasarkan daftar nominatif kegiatan.
     */
    public function mySpd(Request $r, int $activity, FinanceDocumentService $documents): SymfonyResponse
    {
        $list = DB::table('nominative_lists')->where('activity_id', $activity)->orderByDesc('id')->first();
        abort_unless($list !== null, 404, 'Daftar nominatif kegiatan belum tersedia.');

        $item = DB::table('nominative_items')
            ->where('list_id', $list->id)
            ->where('user_id', $r->user()?->id)
            ->first();
        abort_unless($item !== null, 403, 'Anda tidak terdaftar pada daftar nominatif kegiatan ini.');

        $activityModel = Activity::findOrFail($activity);
        $html = $documents->render('spd', $activityModel, $list, collect([$item]));

        DB::table('audit_logs')->insert([
            'user_id' => $r->user()?->id,
            'event' => 'nominative.spd_downloaded',
            'ip_address' => $r->ip(),
            'metadata' => json_encode(['activity_id' => $activity, 'list_id' => $list->id]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response(Pdf::loadHTML($html)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="spd-saya-'.$activity.'.pdf"',
        ]);
    }

    public function export(int $activity): SymfonyResponse
    {
        $this->allowed($activity);
        $act = Activity::findOrFail($activity);
        $accountCode = DB::table('budget_lines')->where('activity_id', $activity)->value('account_code') ?? '-';
        $rows = DB::table('financial_claims')
            ->leftJoin('users', 'users.id', '=', 'financial_claims.user_id')
            ->where('financial_claims.activity_id', $activity)
            ->select('financial_claims.*', 'users.name as participant_name')
            ->get();

        $csv = "claim_id,activity_id,activity_title,participant_name,account_code,routes,gross_amount,tax_amount,net_amount,status,updated_at\n";
        foreach ($rows as $r) {
            $title = str_replace('"', '""', (string) $act->title);
            $name = str_replace('"', '""', (string) ($r->participant_name ?? $r->user_id));
            $routes = str_replace('"', '""', (string) ($r->routes ?? '[]'));
            $csv .= "{$r->id},{$activity},\"{$title}\",\"{$name}\",\"{$accountCode}\",\"{$routes}\",{$r->gross_amount},{$r->tax_amount},{$r->net_amount},{$r->status},{$r->updated_at}\n";
        }

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'spj.exported',
            'ip_address' => request()->ip(),
            'metadata' => json_encode(['activity_id' => $activity, 'row_count' => $rows->count()]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response($csv, 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="spj-sakti-'.$activity.'.csv"']);
    }

    public function checkCommitment(Request $request, int $activity, int $proposal, FinanceFoundationService $finance): RedirectResponse
    {
        $this->manageAllowed($activity);
        $estimate = $finance->commit(Activity::findOrFail($activity), $proposal, (string) auth()->id());
        $recipients = DB::table('activity_committees')->where('activity_id', $activity)->whereIn('position', ['ketua', 'pj'])->pluck('user_id')->merge(User::whereHas('roles', fn ($q) => $q->whereIn('role', ['pimpinan']))->pluck('id'))->unique();
        app(NotificationDispatchService::class)->send($recipients, $activity, 'selection.commitment_checked', 'Komitmen penetapan tercatat', 'Pagu telah diperiksa. Usulan penetapan menunggu persetujuan pimpinan.');

        return back();
    }

    public function profile(Request $request, int $activity, string $user): RedirectResponse
    {
        $this->manageAllowed($activity);
        $v = $request->validate(['recipient_type' => 'required|in:peserta,fasilitator,panitia', 'recipient_tax_status' => ['nullable', Rule::in(array_keys(ReferenceOptions::RECIPIENT_TAX_STATUSES))], 'bank_name' => 'required|string|max:100', 'account_number' => 'required|string|max:50', 'account_holder' => 'required|string|max:150', 'npwp' => 'nullable|string|max:30']);
        $profile = FinancialProfile::updateOrCreate(['user_id' => $user], ['recipient_type' => $v['recipient_type'], 'recipient_tax_status' => $v['recipient_tax_status'] ?? null, 'bank_name' => $v['bank_name'], 'account_number_encrypted' => Crypt::encryptString($v['account_number']), 'account_number_masked' => FinancialProfile::mask($v['account_number']), 'account_holder' => $v['account_holder'], 'npwp_encrypted' => $v['npwp'] ? Crypt::encryptString($v['npwp']) : null, 'npwp_masked' => FinancialProfile::mask($v['npwp']), 'verification_status' => 'unverified', 'updated_by' => auth()->id()]);

        return back();
    }

    public function verifyProfile(Request $request, int $activity, int $profile): RedirectResponse
    {
        $this->manageAllowed($activity);
        $v = $request->validate(['status' => 'required|in:valid,needs_revision', 'note' => 'nullable|string|max:1000']);
        $before = (array) DB::table('financial_profiles')->where('id', $profile)->firstOrFail();
        DB::table('financial_profiles')->where('id', $profile)->update(['verification_status' => $v['status'], 'verification_note' => $v['note'] ?? null, 'verified_by' => auth()->id(), 'verified_at' => now(), 'updated_at' => now()]);
        $after = (array) DB::table('financial_profiles')->where('id', $profile)->first();
        DB::table('audit_logs')->insert(['user_id' => auth()->id(), 'event' => 'financial_profile.verified', 'metadata' => json_encode(['activity_id' => $activity, 'profile_id' => $profile]), 'before_values' => json_encode($before), 'after_values' => json_encode($after), 'created_at' => now(), 'updated_at' => now()]);

        return back();
    }

    public function revealProfile(Request $request, int $activity, int $profile): SymfonyResponse
    {
        $this->manageAllowed($activity);
        $v = $request->validate(['reason' => 'nullable|string|max:500']);
        $row = FinancialProfile::findOrFail($profile);

        $decrypt = function (?string $value): ?string {
            if ($value === null || $value === '') {
                return null;
            }
            try {
                return Crypt::decryptString($value);
            } catch (Throwable) {
                return null;
            }
        };

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'financial_profile.revealed',
            'ip_address' => $request->ip(),
            'metadata' => json_encode(['activity_id' => $activity, 'profile_id' => $profile, 'reason' => $v['reason'] ?? null]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'account_number' => $decrypt($row->account_number_encrypted),
            'npwp' => $decrypt($row->npwp_encrypted),
            'account_holder' => $row->account_holder,
        ]);
    }

    public function lockBudget(int $activity, int $budget): RedirectResponse
    {
        $this->manageAllowed($activity);
        DB::table('budget_lines')->where('id', $budget)->where('activity_id', $activity)->update(['locked' => true, 'updated_at' => now()]);

        return back();
    }

    public function validateActivityBudget(Request $r, int $activity, FinanceFoundationService $finance, ActivityService $activities): RedirectResponse
    {
        $this->manageAllowed($activity);

        $activityModel = Activity::findOrFail($activity);
        $kakApproved = DB::table('activity_documents')
            ->join('activity_committees', function ($join) {
                $join->on('activity_committees.activity_id', '=', 'activity_documents.activity_id')
                    ->on('activity_committees.user_id', '=', 'activity_documents.reviewed_by')
                    ->where('activity_committees.position', 'pj');
            })
            ->where('activity_documents.activity_id', $activity)
            ->where('activity_documents.category', 'kak')
            ->where('activity_documents.review_status', 'approved')
            ->where('activity_documents.id', DB::table('activity_documents')
                ->selectRaw('MAX(id)')
                ->where('activity_id', $activity)
                ->where('category', 'kak'))
            ->exists();
        $lines = DB::table('budget_lines')->where('activity_id', $activity)->get();
        $ceiling = (float) $lines->sum('ceiling');
        $estimate = $finance->estimate($activityModel, max(1, (int) $activityModel->quota));
        $total = (float) ($estimate['total'] ?? 0);

        // Semua penyebab dikumpulkan agar tampil sekaligus dalam satu pop up.
        $problems = $estimate['warnings'] ?? [];
        if ($lines->isEmpty() || $ceiling <= 0) {
            array_unshift($problems, 'Belum ada pagu anggaran yang diinput untuk kegiatan ini.');
        } elseif ($total > $ceiling) {
            $problems[] = 'Estimasi kebutuhan Rp '.number_format($total, 2, ',', '.').' melebihi total pagu Rp '.number_format($ceiling, 2, ',', '.').'.';
        }
        if (! $kakApproved) {
            array_unshift($problems, 'KAK harus disetujui PJ sebelum pagu dapat diproses.');
        }
        if ($problems !== []) {
            throw ValidationException::withMessages(['budget' => implode("\n", $problems)]);
        }

        DB::transaction(function () use ($r, $activity, $estimate, $ceiling, $total) {
            DB::table('activities')->where('id', $activity)->update([
                'budget_validated_at' => now(),
                'budget_validated_by' => $r->user()?->id,
                'updated_at' => now(),
            ]);

            DB::table('audit_logs')->insert([
                'user_id' => $r->user()?->id,
                'event' => 'activity.budget_validated',
                'ip_address' => $r->ip(),
                'metadata' => json_encode([
                    'activity_id' => $activity,
                    'ceiling' => $ceiling,
                    'estimated_total' => $total,
                    'warnings' => $estimate['warnings'] ?? [],
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $activities->submitAfterBudgetValidation($activityModel->fresh(), $r->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pagu anggaran kegiatan tervalidasi.']);

        return back();
    }

    public function nominativeIndex(Request $r): Response
    {
        $user = auth()->user();
        $isAdmin = $user->hasRole('admin_bgtk');
        $assignedIds = DB::table('activity_committees')
            ->where('user_id', $user->id)
            ->whereIn('position', ['keuangan', 'pj', 'ketua'])
            ->pluck('activity_id');
        abort_unless($isAdmin || ($user->hasRole('panitia') && $assignedIds->isNotEmpty()), 403);

        $activities = Activity::query()
            ->withCount('applications')
            ->when(! $isAdmin, fn ($q) => $q->whereIn('id', $assignedIds))
            ->latest('id')
            ->get(['id', 'code', 'title', 'status', 'fiscal_year', 'mak_code', 'sinde_reference', 'starts_at', 'ends_at', 'quota']);

        $lists = DB::table('nominative_lists')->pluck('status', 'activity_id');

        return Inertia::render('Finance/NominativeIndex', [
            'activities' => $activities->map(fn (Activity $a) => [
                'id' => $a->id,
                'code' => $a->code,
                'title' => $a->title,
                'status' => $a->status,
                'fiscal_year' => $a->fiscal_year,
                'mak_code' => $a->mak_code,
                'sinde_reference' => $a->sinde_reference,
                'starts_at' => $a->starts_at->toDateString(),
                'ends_at' => $a->ends_at->toDateString(),
                'applications_count' => $a->applications_count,
                'nominative_status' => $lists[$a->id] ?? null,
            ])->values(),
        ]);
    }

    public function nominative(int $activity, FinanceFoundationService $finance): Response
    {
        return Inertia::render('Finance/Nominative', $this->nominativePayload($activity, $finance));
    }

    /**
     * @return array<string, mixed>
     */
    public function nominativePayload(int $activity, ?FinanceFoundationService $finance = null): array
    {
        $finance ??= app(FinanceFoundationService::class);
        $this->allowed($activity);
        $activityModel = Activity::findOrFail($activity);
        $list = NominativeList::with('items')->where('activity_id', $activity)->first();

        return [
            'activity' => $activityModel,
            'list' => $list,
            'items' => $list ? $list->items->values() : [],
            'documentNotices' => $this->documentNotices($activityModel, $list, $list->items ?? new EloquentCollection),
            'estimate' => $finance->estimate($activityModel, max(1, (int) $activityModel->quota)),
            'taxRules' => DB::table('tax_rules')->where('is_active', true)->get(),
            'canManage' => $this->canManageFoundation($activity),
            'isReadOnly' => ! $this->canManageFoundation($activity),
        ];
    }

    /**
     * Hal yang membuat dokumen keuangan belum sah atau tidak lagi sesuai data
     * terbaru (peserta, JP, tarif, pajak, rekening, pejabat).
     *
     * @param  EloquentCollection<int, NominativeItem>  $items
     * @return list<string>
     */
    private function documentNotices(Activity $activity, ?NominativeList $list, EloquentCollection $items): array
    {
        if (! $list) {
            return [];
        }

        $notices = [];
        if ($list->status !== 'paid') {
            [$fresh] = $this->calculateNominative($activity);
            $key = fn ($item) => $item['user_id'].'|'.$item['recipient_type'];
            $now = collect($fresh)->keyBy($key);
            $saved = $items->keyBy($key);
            $changed = $now->intersectByKeys($saved)->filter(fn ($item, $id) => abs((float) $item['net_amount'] - (float) $saved[$id]->net_amount) >= 0.01)->count();
            $parts = array_filter([
                $now->diffKeys($saved)->count() ? $now->diffKeys($saved)->count().' penerima baru' : null,
                $saved->diffKeys($now)->count() ? $saved->diffKeys($now)->count().' penerima tidak lagi berhak' : null,
                $changed ? $changed.' penerima berubah nilainya' : null,
            ]);
            if ($parts !== []) {
                $notices[] = 'Daftar nominatif tidak sesuai data terbaru: '.implode(', ', $parts).'. '.($list->status === 'verified' ? 'Kembalikan lalu buat ulang' : 'Buat ulang').' sebelum dicairkan.';
            }
        }

        $withAccount = DB::table('financial_profiles')->whereIn('user_id', $items->pluck('user_id'))->whereNotNull('account_number_masked')->pluck('user_id');
        $noAccount = $items->whereNotIn('user_id', $withAccount)->pluck('name');
        if ($noAccount->isNotEmpty()) {
            $notices[] = 'Rekening belum diisi: '.$noAccount->implode(', ').'.';
        }

        $officials = OfficeIdentity::missingOfficials(['ppk', 'ppspm', 'treasurer']);
        if ($officials !== []) {
            $notices[] = 'Nama pejabat belum diisi: '.implode(', ', $officials).'. Pada dokumen tampil sebagai garis kosong'.(in_array('Bendahara Pengeluaran', $officials, true) ? ' (Bendahara memakai nama Panitia Keuangan)' : '').'. Super Admin dapat mengisinya di menu Identitas Balai.';
        }

        if (OfficeIdentity::get('unit_code') === '') {
            $notices[] = 'Kode satker belum diisi, sehingga nomor SPD belum lengkap.';
        }

        return $notices;
    }

    public function generateNominative(Request $r, int $activity): RedirectResponse
    {
        $this->manageAllowed($activity);

        $list = $this->buildNominative($r, $activity);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Daftar nominatif dibuat ('.$list->items()->count().' baris).']);

        return redirect('/kegiatan/'.$activity.'/keuangan/nominatif');
    }

    /** Hitung dan simpan daftar nominatif; pemanggil wajib memeriksa kewenangan. */
    public function buildNominative(Request $r, int $activity): NominativeList
    {
        $activityModel = Activity::findOrFail($activity);

        $existing = DB::table('nominative_lists')->where('activity_id', $activity)->first();
        abort_if($existing && $existing->status === 'paid', 409, 'Daftar nominatif yang sudah dibayar tidak dapat dibuat ulang.');

        [$items, $warnings] = $this->calculateNominative($activityModel);
        abort_unless(collect($items)->contains('recipient_type', 'peserta'), 422, 'Belum ada peserta final untuk dibuatkan daftar nominatif.');

        $totalGross = round(collect($items)->sum('gross_amount'), 2);
        $totalTax = round(collect($items)->sum('tax_amount'), 2);
        $totalNet = round(collect($items)->sum('net_amount'), 2);

        return DB::transaction(function () use ($r, $activity, $activityModel, $items, $totalGross, $totalTax, $totalNet, $warnings) {
            $list = NominativeList::updateOrCreate(
                ['activity_id' => $activity],
                [
                    'budget_line_id' => DB::table('budget_lines')->where('activity_id', $activity)->value('id'),
                    'status' => 'draft',
                    'total_gross' => $totalGross,
                    'total_tax' => $totalTax,
                    'total_net' => $totalNet,
                    'warnings' => $warnings,
                    'calculation_snapshot' => [
                        'generated_at' => now()->toIso8601String(),
                        'fiscal_year' => $activityModel->fiscal_year,
                        'mak_code' => $activityModel->mak_code,
                        'participant_count' => collect($items)->where('recipient_type', 'peserta')->count(),
                        'tax_note' => 'Tarif pajak diambil dari tax_rules aktif; default 2% bila aturan tidak tersedia.',
                        'warnings' => $warnings,
                    ],
                    'created_by' => $r->user()?->id,
                ],
            );
            $list->items()->delete();
            foreach ($items as $item) {
                $list->items()->create($item);
            }

            DB::table('audit_logs')->insert([
                'user_id' => $r->user()?->id,
                'event' => 'nominative.generated',
                'ip_address' => $r->ip(),
                'metadata' => json_encode([
                    'activity_id' => $activity,
                    'list_id' => $list->id,
                    'items' => count($items),
                    'total_net' => $totalNet,
                    'warnings' => $warnings,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $list;
        });
    }

    /**
     * Hitungan nominatif dari data terbaru, tanpa menyimpan.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private function calculateNominative(Activity $activityModel): array
    {
        $activity = (int) $activityModel->id;
        $participants = DB::table('applications')
            ->join('users', 'users.id', '=', 'applications.user_id')
            ->leftJoin('financial_profiles', 'financial_profiles.user_id', '=', 'users.id')
            ->where('applications.activity_id', $activity)
            ->whereIn('applications.status', ['selected', 'confirmed', 'active_participant', 'passed'])
            ->select('applications.id as application_id', 'applications.user_id', 'users.name', 'financial_profiles.recipient_tax_status')
            ->orderBy('users.name')
            ->get();

        $days = max(1, $activityModel->starts_at->diffInDays($activityModel->ends_at) + 1);
        $online = strtolower((string) $activityModel->mode) === 'daring';
        $region = $activityModel->region ?: 'Nasional';
        $date = $activityModel->starts_at->toDateString();
        $warnings = [];
        $items = [];

        $rateFor = function (string $type) use ($region, $date, &$warnings): ?object {
            $rate = DB::table('tariff_rates')
                ->where('component_type', $type)
                ->where('is_active', true)
                ->where(fn ($q) => $q->where('region_scope', $region)->orWhere('region_scope', 'Nasional'))
                ->whereDate('effective_from', '<=', $date)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
                ->orderByRaw('region_scope = ? DESC', [$region])
                ->first();
            if (! $rate) {
                $warnings[] = "Tarif {$type} tidak ditemukan untuk {$region} pada {$date}.";
            }

            return $rate;
        };

        $taxPctFor = function (?string $status) use ($date): float {
            $status = $status ?: 'non_asn_npwp';
            $rule = DB::table('tax_rules')
                ->where('is_active', true)
                ->where('recipient_status', $status)
                ->where(fn ($q) => $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date))
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
                ->latest('id')
                ->first();
            if ($rule && $rule->rate_pct !== null) {
                return (float) $rule->rate_pct;
            }
            $fallback = DB::table('tax_rules')->where('is_active', true)->whereNotNull('rate_pct')->latest('id')->first();

            return $fallback ? (float) $fallback->rate_pct : 2.0;
        };

        $rates = [];
        foreach (['uang_harian', 'transport', 'akomodasi'] as $type) {
            if (! $online) {
                $rates[$type] = $rateFor($type);
            }
        }

        foreach ($participants as $participant) {
            $components = [];
            $gross = 0.0;
            $qtyMap = ['uang_harian' => $days, 'transport' => 1, 'akomodasi' => 1];
            foreach ($rates as $type => $rate) {
                if (! $rate) {
                    continue;
                }
                $qty = $qtyMap[$type];
                $subtotal = round($qty * (float) $rate->amount, 2);
                $gross += $subtotal;
                $components[] = [
                    'component_type' => $type,
                    'quantity' => $qty,
                    'unit' => $rate->unit,
                    'tariff_rate_id' => $rate->id,
                    'unit_rate' => (float) $rate->amount,
                    'subtotal' => $subtotal,
                ];
            }
            $taxPct = $taxPctFor($participant->recipient_tax_status);
            $tax = round($gross * ($taxPct / 100), 2);
            $items[] = [
                'user_id' => $participant->user_id,
                'application_id' => $participant->application_id,
                'recipient_type' => 'peserta',
                'name' => $participant->name,
                'components' => $components,
                'tax_pct' => $taxPct,
                'gross_amount' => $gross,
                'tax_amount' => $tax,
                'net_amount' => round($gross - $tax, 2),
                'status' => 'unpaid',
            ];
        }

        // Honor fasilitator: JP tiap sesi dibagi rata ke fasilitator yang ditugaskan
        // pada sesi tersebut (facilitator_id + session_facilitators), lalu diagregasi
        // per fasilitator agar setiap penerima punya baris nominatif sendiri.
        $facilitatorJp = [];
        $sessionRows = DB::table('class_sessions')->where('activity_id', $activity)->get(['id', 'facilitator_id', 'total_jp']);
        foreach ($sessionRows as $sessionRow) {
            $ids = DB::table('session_facilitators')->where('class_session_id', $sessionRow->id)->pluck('user_id')->all();
            if ($sessionRow->facilitator_id) {
                $ids[] = $sessionRow->facilitator_id;
            }
            $ids = array_values(array_unique(array_filter($ids)));
            if ($ids === [] || (float) $sessionRow->total_jp <= 0) {
                continue;
            }
            $share = (float) $sessionRow->total_jp / count($ids);
            foreach ($ids as $uid) {
                $facilitatorJp[$uid] = ($facilitatorJp[$uid] ?? 0) + $share;
            }
        }
        if ($facilitatorJp !== []) {
            $honorRate = $rateFor('honor_fasilitator');
            if ($honorRate) {
                $facilitatorNames = DB::table('users')->whereIn('id', array_keys($facilitatorJp))->pluck('name', 'id');
                $facilitatorTax = DB::table('financial_profiles')->whereIn('user_id', array_keys($facilitatorJp))->pluck('recipient_tax_status', 'user_id');
                foreach ($facilitatorJp as $uid => $jp) {
                    if (! isset($facilitatorNames[$uid]) || $jp <= 0) {
                        continue;
                    }
                    $gross = round($jp * (float) $honorRate->amount, 2);
                    $taxPct = $taxPctFor($facilitatorTax[$uid] ?? null);
                    $tax = round($gross * ($taxPct / 100), 2);
                    $items[] = [
                        'user_id' => $uid,
                        'application_id' => null,
                        'recipient_type' => 'fasilitator',
                        'name' => $facilitatorNames[$uid],
                        'components' => [[
                            'component_type' => 'honor_fasilitator',
                            'quantity' => $jp,
                            'unit' => $honorRate->unit,
                            'tariff_rate_id' => $honorRate->id,
                            'unit_rate' => (float) $honorRate->amount,
                            'subtotal' => $gross,
                        ]],
                        'tax_pct' => $taxPct,
                        'gross_amount' => $gross,
                        'tax_amount' => $tax,
                        'net_amount' => round($gross - $tax, 2),
                        'status' => 'unpaid',
                    ];
                }
            }
        }

        return [$items, $warnings];
    }

    public function transitionNominative(Request $r, int $activity, int $list): RedirectResponse
    {
        $v = $r->validate([
            'status' => 'required|in:verified,paid,returned',
            'note' => 'nullable|string|max:2000',
        ]);
        $this->manageAllowed($activity);

        $allowed = [
            'draft' => ['verified', 'returned'],
            'returned' => ['verified'],
            'verified' => ['paid', 'returned'],
        ];

        DB::transaction(function () use ($r, $activity, $list, $v, $allowed) {
            $row = DB::table('nominative_lists')->where('id', $list)->where('activity_id', $activity)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($v['status'], $allowed[$row->status] ?? [], true), 422, 'Transisi status nominatif tidak valid.');

            $before = (array) $row;
            $update = ['status' => $v['status'], 'note' => $v['note'] ?? $row->note, 'updated_at' => now()];
            $columnMap = [
                'verified' => ['verified_by', 'verified_at'],
                'paid' => ['paid_by', 'paid_at'],
            ];
            if (isset($columnMap[$v['status']])) {
                [$byCol, $atCol] = $columnMap[$v['status']];
                $update[$byCol] = $r->user()?->id;
                $update[$atCol] = now();
            }
            if ($v['status'] === 'paid') {
                abort_if(
                    empty($row->payment_proof_path) && empty($row->payment_reference),
                    422,
                    'Bukti pembayaran (bukti transfer/SP2D atau referensi pembayaran) wajib diunggah sebelum menandai lunas.',
                );
                $update['locked_at'] = now();
                DB::table('nominative_items')->where('list_id', $list)->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);

                // Lepaskan komitmen yang masih terbuka untuk kegiatan ini agar
                // realisasi tidak dihitung ganda bersama komitmen (sisa pagu akurat).
                $openCommitments = DB::table('budget_commitments')
                    ->where('activity_id', $activity)
                    ->where('status', 'committed')
                    ->lockForUpdate()
                    ->get();
                foreach ($openCommitments as $commitment) {
                    $commitLine = DB::table('budget_lines')
                        ->where('id', $commitment->budget_line_id)
                        ->where('activity_id', $activity)
                        ->lockForUpdate()
                        ->first();
                    if ($commitLine) {
                        DB::table('budget_lines')->where('id', $commitLine->id)->update([
                            'committed' => max(0, (float) $commitLine->committed - (float) $commitment->amount),
                            'updated_at' => now(),
                        ]);
                    }
                    DB::table('budget_commitments')->where('id', $commitment->id)->update([
                        'status' => 'realized',
                        'released_by' => $r->user()?->id,
                        'released_at' => now(),
                        'release_reason' => 'Pembayaran nominatif #'.$list,
                        'updated_at' => now(),
                    ]);
                }

                $lineId = $row->budget_line_id ?: DB::table('budget_lines')->where('activity_id', $activity)->value('id');
                if ($lineId) {
                    $line = DB::table('budget_lines')->where('id', $lineId)->where('activity_id', $activity)->lockForUpdate()->first();
                    if ($line) {
                        DB::table('budget_lines')->where('id', $lineId)->update([
                            'realized' => (float) $line->realized + (float) $row->total_net,
                            'updated_at' => now(),
                        ]);
                    }
                }
            } elseif ($v['status'] === 'returned') {
                DB::table('nominative_items')->where('list_id', $list)->update(['status' => 'unpaid', 'updated_at' => now()]);
            }

            DB::table('nominative_lists')->where('id', $list)->update($update);
            $after = (array) DB::table('nominative_lists')->where('id', $list)->first();

            DB::table('audit_logs')->insert([
                'user_id' => $r->user()?->id,
                'event' => 'nominative.transitioned',
                'ip_address' => $r->ip(),
                'metadata' => json_encode(['activity_id' => $activity, 'list_id' => $list, 'to_status' => $v['status'], 'note' => $v['note'] ?? null]),
                'before_values' => json_encode($before),
                'after_values' => json_encode($after),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Status daftar nominatif diperbarui.']);

        return back();
    }

    /**
     * E2: unggah bukti transfer/SP2D dan referensi pembayaran nominatif.
     */
    public function uploadPaymentProof(Request $r, int $activity, int $list): RedirectResponse
    {
        $this->manageAllowed($activity);

        $v = $r->validate([
            'payment_reference' => 'nullable|string|max:255',
            'payment_proof' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'note' => 'nullable|string|max:500',
            'transfer_date' => 'required|date',
        ]);

        $row = DB::table('nominative_lists')->where('id', $list)->where('activity_id', $activity)->firstOrFail();
        abort_if($row->status === 'paid', 409, 'Daftar nominatif sudah dibayar dan dikunci.');

        $hasFile = $r->hasFile('payment_proof');
        abort_if(! $hasFile && empty($v['payment_reference'] ?? null), 422, 'Unggah bukti pembayaran atau isi referensi pembayaran.');

        $path = $row->payment_proof_path;
        $name = $row->payment_proof_name;
        if ($hasFile) {
            $file = $r->file('payment_proof');
            $path = $file->store('finance/payment-proofs/'.$activity, 'private');
            $name = $file->getClientOriginalName();
        }

        DB::table('nominative_lists')->where('id', $list)->update([
            'payment_proof_path' => $path,
            'payment_proof_name' => $name,
            'payment_reference' => $v['payment_reference'] ?? $row->payment_reference,
            'transfer_date' => $v['transfer_date'],
            'note' => $v['note'] ?? $row->note,
            'updated_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'user_id' => $r->user()?->id,
            'event' => 'nominative.payment_proof_uploaded',
            'ip_address' => $r->ip(),
            'metadata' => json_encode([
                'activity_id' => $activity,
                'list_id' => $list,
                'payment_reference' => $v['payment_reference'] ?? $row->payment_reference,
                'file_name' => $name,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bukti pembayaran disimpan.']);

        return back();
    }

    public function nominativeDocument(Request $r, int $activity, int $list, string $format, FinanceDocumentService $documents): SymfonyResponse
    {
        $this->allowed($activity);
        abort_unless(in_array($format, ['spd', 'kuitansi', 'daftar_hadir', 'nominatif', 'spp', 'spm'], true), 404);

        $activityModel = Activity::findOrFail($activity);
        $listRow = DB::table('nominative_lists')->where('id', $list)->where('activity_id', $activity)->firstOrFail();
        $items = DB::table('nominative_items')->where('list_id', $list)->get();

        $html = $documents->render($format, $activityModel, $listRow, $items);

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'nominative.document_downloaded',
            'ip_address' => $r->ip(),
            'metadata' => json_encode(['activity_id' => $activity, 'list_id' => $list, 'format' => $format]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response(Pdf::loadHTML($html)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$format.'-'.$activity.'.pdf"',
        ]);
    }

    public function nominativeSaktiExport(int $activity): SymfonyResponse
    {
        $this->allowed($activity);
        $activityModel = Activity::findOrFail($activity);
        $listRow = DB::table('nominative_lists')->where('activity_id', $activity)->first();
        $items = $listRow ? DB::table('nominative_items')->where('list_id', $listRow->id)->get() : collect();
        $profiles = DB::table('financial_profiles')->pluck('npwp_masked', 'user_id');
        $accountCode = DB::table('budget_lines')->where('activity_id', $activity)->value('account_code') ?? '-';

        $csv = "kode_mak,tahun_anggaran,kode_akun,nama_penerima,npwp_masked,recipient_type,gross_amount,tax_amount,net_amount,status\n";
        foreach ($items as $item) {
            $name = str_replace('"', '""', (string) ($item->name ?? ''));
            $npwp = str_replace('"', '""', (string) ($profiles[$item->user_id] ?? ''));
            $csv .= '"'.($activityModel->mak_code ?? '-').'",'.($activityModel->fiscal_year ?? '-').',"'.$accountCode.'","'.$name.'","'.$npwp.'","'.$item->recipient_type.'",'.$item->gross_amount.','.$item->tax_amount.','.$item->net_amount.','.$item->status."\n";
        }

        DB::table('audit_logs')->insert([
            'user_id' => auth()->id(),
            'event' => 'nominative.sakti_exported',
            'ip_address' => request()->ip(),
            'metadata' => json_encode(['activity_id' => $activity, 'row_count' => $items->count()]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="sakti-nominatif-'.$activity.'.csv"',
        ]);
    }

    public function spjBundle(Request $r, int $activity, FinanceDocumentService $documents): StreamedResponse
    {
        $this->allowed($activity);
        $activityModel = Activity::findOrFail($activity);

        $listRow = DB::table('nominative_lists')->where('activity_id', $activity)->first();
        $items = $listRow ? DB::table('nominative_items')->where('list_id', $listRow->id)->get() : collect();
        $claims = DB::table('financial_claims')->where('activity_id', $activity)->get();

        $nominativeCsv = "name,recipient_type,gross,tax,net,status\n";
        foreach ($items as $item) {
            $name = str_replace('"', '""', (string) ($item->name ?? ''));
            $nominativeCsv .= '"'.$name.'","'.$item->recipient_type.'",'.$item->gross_amount.','.$item->tax_amount.','.$item->net_amount.','.$item->status."\n";
        }
        $claimsCsv = "claim_id,user_id,gross,tax,net,status\n";
        foreach ($claims as $claim) {
            $claimsCsv .= $claim->id.','.$claim->user_id.','.$claim->gross_amount.','.$claim->tax_amount.','.$claim->net_amount.','.$claim->status."\n";
        }
        // Render dokumen resmi SPJ (PDF) dari template Keuangan (D55) bila nominatif ada.
        $documentFiles = [];
        $documentWarnings = [];
        if ($listRow) {
            foreach (['spd', 'kuitansi', 'daftar_hadir', 'nominatif'] as $format) {
                try {
                    $html = $documents->render($format, $activityModel, $listRow, $items);
                    $documentFiles[$format.'.pdf'] = Pdf::loadHTML($html)->output();
                } catch (Throwable $e) {
                    $documentWarnings[] = "Dokumen {$format} gagal dibuat: ".$e->getMessage();
                }
            }
        }

        $manifest = [
            'activity_id' => $activityModel->id,
            'title' => $activityModel->title,
            'fiscal_year' => $activityModel->fiscal_year,
            'mak_code' => $activityModel->mak_code,
            'sinde_reference' => $activityModel->sinde_reference,
            'generated_at' => now()->toIso8601String(),
            'nominative_rows' => $items->count(),
            'claim_rows' => $claims->count(),
            'files' => array_merge(
                ['manifest.json', 'nominatif.csv', 'klaim.csv', 'README.txt'],
                array_keys($documentFiles),
            ),
            'warnings' => $documentWarnings,
            'assumptions' => [
                'Tarif menggunakan tariff_rates aktif; pajak menggunakan tax_rules aktif, fallback 2%.',
                'Template SPD/Lembar II, kuitansi/rincian, daftar hadir, dan daftar nominatif mengikuti template resmi Keuangan (2026-12-24); kolom master yang belum terisi ditandai "-".',
                'Kolom ekspor SAKTI mengikuti struktur umum; sesuaikan dengan format resmi versi SAKTI yang berlaku.',
            ],
        ];
        $readme = "Bundel SPJ kegiatan {$activityModel->title}\n"
            .'Kode MAK: '.($activityModel->mak_code ?: '-').' | Tahun: '.($activityModel->fiscal_year ?: '-').' | Ref SINDE: '.($activityModel->sinde_reference ?: '-')."\n"
            .'Isi: '.implode(', ', $manifest['files']).".\n";

        $tmp = tempnam(sys_get_temp_dir(), 'spj-');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $zip->addFromString('nominatif.csv', $nominativeCsv);
        $zip->addFromString('klaim.csv', $claimsCsv);
        $zip->addFromString('README.txt', $readme);
        foreach ($documentFiles as $fileName => $pdfBytes) {
            $zip->addFromString($fileName, $pdfBytes);
        }
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        $path = 'spj/'.$activity.'/spj-'.$activity.'.zip';
        Storage::disk('private')->put($path, $bytes);

        DB::table('audit_logs')->insert([
            'user_id' => $r->user()?->id,
            'event' => 'spj.bundle_downloaded',
            'ip_address' => $r->ip(),
            'metadata' => json_encode(['activity_id' => $activity, 'checksum' => hash('sha256', $bytes)]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Storage::disk('private')->download($path, 'spj-kegiatan-'.$activity.'.zip');
    }
}
