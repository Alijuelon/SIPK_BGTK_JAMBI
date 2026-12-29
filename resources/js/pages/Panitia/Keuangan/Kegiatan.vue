<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Layers3 } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
    type DataTableRow,
} from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatDate } from '@/lib/date';
import { formatRupiah } from '@/lib/status';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

const linkPrimary = buttonVariants({ variant: 'default', size: 'sm' });
const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary active:scale-[0.98]',
];

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'budget_ceiling', label: 'Pagu & klaim' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const dateRange = (row: DataTableRow): string => {
    const starts = row.starts_at ? String(row.starts_at) : '';
    if (!starts) return '-';
    const ends = row.ends_at ? String(row.ends_at) : '';
    return ends && ends !== starts
        ? `${formatDate(starts)} – ${formatDate(ends)}`
        : formatDate(starts);
};

const rupiah = (value: unknown): string => formatRupiah(Number(value ?? 0));
</script>

<template>
    <PanitiaPage
        title="Panitia — Keuangan · Kegiatan"
        description="Informasi kegiatan dan RAB."
        :icon="Layers3"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader title="Daftar Kegiatan" />
                <DataTable
                    :columns="columns"
                    :rows="props.activities"
                    search-placeholder="Cari kegiatan..."
                    empty-title="Belum ada kegiatan keuangan"
                    empty-description="Kegiatan dengan penugasan posisi Keuangan akan tampil di sini."
                >
                    <template #cell-title="{ row }">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="text-body font-semibold text-ink"
                                    >{{ row.title }}</span
                                >
                                <StatusPill
                                    :status="
                                        String(
                                            row.nominative_status ??
                                                row.status ??
                                                '',
                                        )
                                    "
                                />
                                <TagChip
                                    v-if="row.status === 'draft'"
                                    tone="amber"
                                    >Kegiatan masih draf</TagChip
                                >
                            </div>
                            <p class="text-small mt-0.5 text-ink-muted">
                                {{ dateRange(row) }}
                            </p>
                        </div>
                    </template>
                    <template #cell-budget_ceiling="{ row }">
                        <div class="text-small text-ink-secondary">
                            <p>Pagu: {{ rupiah(row.budget_ceiling) }}</p>
                            <p class="mt-0.5">
                                Klaim: {{ row.claims_count ?? 0 }} · Netto:
                                {{ rupiah(row.claims_total) }}
                            </p>
                        </div>
                    </template>
                    <template #cell-aksi="{ row }">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <Link
                                :href="`/panitia/kegiatan/${row.id}?menu=keuangan`"
                                :class="linkPrimary"
                                class="focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary active:scale-[0.98]"
                                >Kelola</Link
                            >
                            <a
                                :href="`/kegiatan/${row.id}/laporan-akhir`"
                                :class="linkSecondary"
                                class="focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary active:scale-[0.98]"
                            >
                                Laporan akhir
                            </a>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>
