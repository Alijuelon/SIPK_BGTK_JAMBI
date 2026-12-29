<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ChartColumn,
    ClipboardCheck,
    FileText,
    WalletCards,
} from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
    type DataTableRow,
} from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatRupiah } from '@/lib/status';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

type MonitoringRow = {
    id: number;
    title: string;
    budget_ceiling?: number | null;
    budget_committed?: number | null;
    budget_realized?: number | null;
    claims_count?: number | null;
    pending_claims_count?: number | null;
    final_report_status?: string | null;
    graduation_finalized_at?: string | null;
    committees?: { name: string; email: string }[];
};

const rowOf = (row: DataTableRow): MonitoringRow => row as MonitoringRow;

const committeeCount = (row: DataTableRow): number =>
    rowOf(row).committees?.length ?? 0;

const absorptionOf = (row: DataTableRow) => {
    const item = rowOf(row);
    return {
        used:
            Number(item.budget_committed ?? 0) +
            Number(item.budget_realized ?? 0),
        max: Math.max(1, Number(item.budget_ceiling ?? 1)),
        ceiling: item.budget_ceiling,
    };
};

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'budget_ceiling', label: 'Anggaran', align: 'right' },
    { key: 'absorption_pct', label: 'Serapan', align: 'left', sortable: false },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'actions', label: 'Aksi', sortable: false },
];

const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
];
</script>

<template>
    <PanitiaPage
        title="Panitia — PJ · Monitoring"
        description="Progres panitia, anggaran, dan penyelesaian SPJ."
        :icon="ClipboardCheck"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Monitoring kegiatan"
                    :icon="ClipboardCheck"
                />
                <DataTable
                    :columns="columns"
                    :rows="props.activities"
                    mobile-table
                    search-placeholder="Cari kegiatan..."
                    empty-title="Belum ada kegiatan yang ditugaskan"
                    empty-description="Penugasan sebagai Penanggung Jawab akan muncul setelah ditetapkan oleh Admin BGTK."
                >
                    <template #cell-title="{ row }">
                        <div class="min-w-0">
                            <p class="text-body font-semibold text-ink">
                                {{ row.title }}
                            </p>
                            <p
                                v-if="committeeCount(row) > 0"
                                class="text-small mt-0.5 text-ink-muted"
                            >
                                {{ committeeCount(row) }} anggota panitia
                            </p>
                            <p v-else class="text-small mt-0.5 text-ink-muted">
                                Belum ada anggota panitia
                            </p>
                        </div>
                    </template>
                    <template #cell-budget_ceiling="{ row }">
                        <p class="text-ink tabular-nums">
                            Pagu {{ formatRupiah(rowOf(row).budget_ceiling) }}
                        </p>
                        <p class="text-small mt-0.5 text-ink-muted">
                            Komitmen
                            {{ formatRupiah(rowOf(row).budget_committed) }} ·
                            Realisasi
                            {{ formatRupiah(rowOf(row).budget_realized) }} ·
                            Klaim {{ rowOf(row).claims_count ?? 0 }} ({{
                                rowOf(row).pending_claims_count ?? 0
                            }}
                            berjalan)
                        </p>
                    </template>
                    <template #cell-absorption_pct="{ row }">
                        <ProgressBar
                            label="Serapan anggaran"
                            :value="absorptionOf(row).used"
                            :max="absorptionOf(row).max"
                            :caption="`${formatRupiah(absorptionOf(row).used)} / ${formatRupiah(absorptionOf(row).ceiling)}`"
                        />
                    </template>
                    <template #cell-status="{ row }">
                        <p class="text-small text-ink-secondary">
                            SPJ: laporan akhir
                            {{
                                rowOf(row).final_report_status ??
                                'belum diajukan'
                            }}
                            · Kelulusan:
                            {{
                                rowOf(row).graduation_finalized_at
                                    ? 'Final'
                                    : 'Belum final'
                            }}
                        </p>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="`/kegiatan/${row.id}/keuangan`"
                                :class="linkSecondary"
                            >
                                <WalletCards
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Keuangan (Pantau)
                            </Link>
                            <Link
                                :href="`/kegiatan/${row.id}/operasional`"
                                :class="linkSecondary"
                            >
                                <FileText
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Dokumen & Operasional
                            </Link>
                            <Link
                                :href="`/panitia/kegiatan/${row.id}/rekap-nilai`"
                                :class="linkSecondary"
                            >
                                <ChartColumn
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Rekap Nilai
                            </Link>
                            <Link
                                :href="`/kegiatan/${row.id}/presensi/rekap`"
                                :class="linkSecondary"
                            >
                                <ClipboardCheck
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Rekap Presensi
                            </Link>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>
