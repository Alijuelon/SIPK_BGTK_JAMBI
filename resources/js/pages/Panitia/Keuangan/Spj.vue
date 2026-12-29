<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { FileCheck2 } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { buttonVariants } from '@/components/ui/button';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

const linkSecondary = [buttonVariants({ variant: 'secondary', size: 'sm' }), 'text-primary'];

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'final_report_status', label: 'Status SPJ' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];
</script>

<template>
    <PanitiaPage
        title="Panitia — Keuangan · SPJ"
        description="Bukti transaksi, dokumen pertanggungjawaban, dan verifikasi."
        :icon="FileCheck2"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader title="Daftar SPJ" />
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
                    <template #cell-final_report_status="{ row }">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <StatusPill
                                v-if="row.final_report_status"
                                :status="String(row.final_report_status)"
                            />
                            <span v-else class="text-small text-ink-muted">Belum diajukan</span>
                            <span class="text-small text-ink-secondary">
                                SPJ {{ row.spj_approved_at ? 'sudah disahkan' : 'belum disahkan' }}
                            </span>
                        </div>
                    </template>
                    <template #cell-aksi="{ row }">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <Link :href="`/kegiatan/${row.id}/operasional`" :class="linkSecondary">
                                Dokumen SPJ
                            </Link>
                            <Link :href="`/kegiatan/${row.id}/keuangan#klaim`" :class="linkSecondary">
                                Verifikasi Bukti Klaim
                            </Link>
                            <a
                                :href="`/kegiatan/${row.id}/keuangan/spj/bundel`"
                                :class="linkSecondary"
                            >
                                Unduh Bundel SPJ
                            </a>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>