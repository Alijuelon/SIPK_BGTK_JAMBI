<script setup lang="ts">
import { FileSpreadsheet } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatRupiah } from '@/lib/status';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

const linkSecondary = [buttonVariants({ variant: 'secondary', size: 'sm' }), 'text-primary'];

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'budget_realized', label: 'Realisasi & serapan' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const rupiah = (value: unknown): string => formatRupiah(Number(value ?? 0));
</script>

<template>
    <PanitiaPage
        title="Panitia — Keuangan · Laporan Keuangan"
        description="Realisasi anggaran dan rekap keuangan."
        :icon="FileSpreadsheet"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader title="Rekap Laporan" />
                <DataTable
                    :columns="columns"
                    :rows="props.activities"
                    search-placeholder="Cari kegiatan..."
                    empty-title="Belum ada kegiatan keuangan"
                    empty-description="Kegiatan dengan penugasan posisi Keuangan akan tampil di sini."
                >
                    <template #cell-title="{ row }">
                        <span class="text-body font-semibold text-ink">{{ row.title }}</span>
                    </template>
                    <template #cell-budget_realized="{ row }">
                        <div class="text-small text-ink-secondary">
                            <p>
                                Realisasi: {{ rupiah(row.budget_realized) }} dari Pagu:
                                {{ rupiah(row.budget_ceiling) }}
                            </p>
                            <p class="mt-0.5">
                                Serapan: {{ row.absorption_pct ?? 0 }}% · Netto klaim:
                                {{ rupiah(row.claims_total) }}
                            </p>
                        </div>
                    </template>
                    <template #cell-aksi="{ row }">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <a
                                :href="`/kegiatan/${row.id}/keuangan/export`"
                                :class="linkSecondary"
                            >
                                Ekspor Rekap Klaim (CSV)
                            </a>
                            <a
                                :href="`/kegiatan/${row.id}/keuangan/nominatif/export-sakti`"
                                :class="linkSecondary"
                            >
                                Ekspor Nominatif SAKTI
                            </a>
                            <a
                                :href="`/kegiatan/${row.id}/keuangan/spj/bundel`"
                                :class="linkSecondary"
                            >
                                Bundel SPJ
                            </a>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>