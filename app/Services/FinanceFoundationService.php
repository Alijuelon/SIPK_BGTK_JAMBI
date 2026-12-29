<?php

namespace App\Services;

use App\Models\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceFoundationService
{
    public function estimate(Activity $activity, int $selectedCount): array
    {
        $days = max(1, $activity->starts_at->diffInDays($activity->ends_at) + 1);
        $online = strtolower((string) $activity->mode) === 'daring';
        $region = $activity->region ?: 'Nasional';
        $date = $activity->starts_at->toDateString();
        $components = [];
        $warnings = [];

        foreach ([
            'uang_harian' => $online ? 0 : $days * $selectedCount,
            'transport' => $online ? 0 : $selectedCount,
            'akomodasi' => $online ? 0 : $selectedCount,
        ] as $type => $quantity) {
            if ($quantity === 0) {
                continue;
            }
            $rate = $this->rate($type, $region, $date);
            if (! $rate) {
                $warnings[] = "Tarif {$type} tidak ditemukan untuk {$region} pada {$date}.";

                continue;
            }
            $components[] = ['component_type' => $type, 'quantity' => $quantity, 'unit' => $rate->unit, 'tariff_rate_id' => $rate->id, 'unit_rate' => (float) $rate->amount, 'subtotal' => round($quantity * $rate->amount, 2), 'warning' => null];
        }

        $jp = (float) $activity->sessions()->sum('total_jp');
        if ($jp > 0) {
            $rate = $this->rate('honor_fasilitator', $region, $date);
            if ($rate) {
                $components[] = ['component_type' => 'honor_fasilitator', 'quantity' => $jp, 'unit' => $rate->unit, 'tariff_rate_id' => $rate->id, 'unit_rate' => (float) $rate->amount, 'subtotal' => round($jp * $rate->amount, 2), 'warning' => null];
            } else {
                $warnings[] = "Tarif honor_fasilitator tidak ditemukan untuk {$region} pada {$date}.";
            }
        }

        return ['days' => $days, 'participant_count' => $selectedCount, 'components' => $components, 'warnings' => $warnings, 'total' => round(collect($components)->sum('subtotal'), 2), 'assumptions' => ['hari_efektif' => 'Tanggal kegiatan inklusif.', 'uang_harian' => 'Hari × tarif × peserta; nol untuk daring.', 'honor_fasilitator' => 'Total JP sesi × tarif.', 'transport_akomodasi' => 'Tarif × peserta bila tersedia.', 'cadangan' => 'Peserta waitlisted tidak dihitung.']];
    }

    public function commit(Activity $activity, int $proposalId, string $actorId): array
    {
        return DB::transaction(function () use ($activity, $proposalId, $actorId) {
            $proposal = DB::table('selection_proposals')->where('id', $proposalId)->where('activity_id', $activity->id)->lockForUpdate()->firstOrFail();
            abort_unless($proposal->commitment_status === 'pending', 409, 'Komitmen proposal sudah diproses.');
            $count = DB::table('selection_items')->where('proposal_id', $proposalId)->where('list_type', 'selected')->count();
            $estimate = $this->estimate($activity, $count);
            $lines = DB::table('budget_lines')->where('activity_id', $activity->id)->lockForUpdate()->get();
            $shortfall = 0;
            $allocations = [];
            $allocatedByLine = [];
            foreach ($estimate['components'] as $component) {
                $line = $lines->first(fn ($line) => $line->component_type === $component['component_type'])
                    ?: $lines->first(fn ($line) => $line->component_type === null || $line->component_type === 'umum');
                if (! $line) {
                    $estimate['warnings'][] = "Akun anggaran untuk {$component['component_type']} tidak ditemukan.";

                    continue;
                }
                $used = $allocatedByLine[$line->id] ?? 0.0;
                $available = (float) $line->ceiling - (float) $line->committed - (float) $line->realized - $used;
                $need = (float) $component['subtotal'];
                if ($available < $need) {
                    $shortfall += $need - $available;
                }
                $allocatedByLine[$line->id] = $used + $need;
                $allocations[] = [$line, $component];
            }
            if ($shortfall > 0) {
                DB::table('selection_proposals')->where('id', $proposalId)->update(['commitment_status' => 'insufficient', 'status' => 'returned', 'estimated_total' => $estimate['total'], 'estimate_snapshot' => json_encode($estimate), 'finance_checked_by' => $actorId, 'finance_checked_at' => now(), 'finance_note' => 'Pagu kurang sebesar Rp '.number_format($shortfall, 2, ',', '.'), 'updated_at' => now()]);
                throw ValidationException::withMessages(['commitment' => 'Pagu tidak cukup. Kekurangan Rp '.number_format($shortfall, 2, ',', '.')]);
            }
            foreach ($allocations as [$line, $component]) {
                DB::table('budget_commitments')->insert(['activity_id' => $activity->id, 'budget_line_id' => $line->id, 'selection_proposal_id' => $proposalId, 'component_type' => $component['component_type'], 'amount' => $component['subtotal'], 'status' => 'committed', 'calculation_breakdown' => json_encode($component), 'committed_by' => $actorId, 'committed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ($allocatedByLine as $lineId => $amount) {
                DB::table('budget_lines')->where('id', $lineId)->increment('committed', (float) $amount, ['updated_at' => now()]);
            }
            DB::table('selection_proposals')->where('id', $proposalId)->update(['commitment_status' => 'committed', 'status' => 'pending_approval', 'estimated_total' => $estimate['total'], 'committed_total' => $estimate['total'], 'estimate_snapshot' => json_encode($estimate), 'finance_checked_by' => $actorId, 'finance_checked_at' => now(), 'updated_at' => now()]);

            return $estimate;
        });
    }

    public function releaseForApplication(int $applicationId, string $reason): void
    {
        DB::transaction(function () use ($applicationId, $reason) {
            $proposalIds = DB::table('selection_items')->where('application_id', $applicationId)->pluck('proposal_id');
            foreach ($proposalIds as $proposalId) {
                $commitments = DB::table('budget_commitments')->where('selection_proposal_id', $proposalId)->where('status', 'committed')->lockForUpdate()->get();
                $count = DB::table('selection_items')->where('proposal_id', $proposalId)->where('list_type', 'selected')->count();
                if ($count <= 0) {
                    continue;
                }
                foreach ($commitments as $c) {
                    DB::table('budget_lines')->where('id', $c->budget_line_id)->lockForUpdate()->decrement('committed', (float) $c->amount / $count);
                }
                foreach ($commitments as $c) {
                    DB::table('budget_commitments')->where('id', $c->id)->update(['status' => 'released', 'released_at' => now(), 'release_reason' => $reason, 'updated_at' => now()]);
                }
                DB::table('selection_proposals')->where('id', $proposalId)->update(['commitment_status' => 'released', 'updated_at' => now()]);
            }
        });
    }

    private function rate(string $type, string $region, string $date): ?object
    {
        return DB::table('tariff_rates')->where('component_type', $type)->where('is_active', true)->where(fn ($q) => $q->where('region_scope', $region)->orWhere('region_scope', 'Nasional'))->whereDate('effective_from', '<=', $date)->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))->orderByRaw('region_scope = ? DESC', [$region])->first();
    }
}
