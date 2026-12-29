<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { FileCheck2, FileText, GraduationCap } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
    type DataTableRow,
} from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import { buttonVariants } from '@/components/ui/button';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

type PersetujuanRow = {
    id: number;
    title: string;
    pending_document_reviews?: number | null;
    unsigned_minutes?: number | null;
    graduation_finalized_at?: string | null;
    final_report_status?: string | null;
};

const rowOf = (row: DataTableRow): PersetujuanRow => row as PersetujuanRow;

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'pending', label: 'Persetujuan tertunda', sortable: false },
    { key: 'actions', label: 'Aksi', sortable: false },
];

const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
];
</script>

<template>
    <PanitiaPage
        title="Panitia — PJ · Persetujuan"
        description="Pemeriksaan dokumen, persetujuan internal, dan revisi."
        :icon="FileCheck2"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader title="Antrean persetujuan" :icon="FileCheck2" />
                <DataTable
                    :columns="columns"
                    :rows="props.activities"
                    mobile-table
                    search-placeholder="Cari kegiatan..."
                    empty-title="Belum ada kegiatan yang ditugaskan"
                    empty-description="Penugasan sebagai Penanggung Jawab akan muncul setelah ditetapkan oleh Admin BGTK."
                >
                    <template #cell-title="{ row }">
                        <p class="text-body font-semibold text-ink">
                            {{ row.title }}
                        </p>
                    </template>
                    <template #cell-pending="{ row }">
                        <div class="space-y-1">
                            <p
                                v-if="
                                    (rowOf(row).pending_document_reviews ?? 0) >
                                    0
                                "
                                class="text-small text-ink-secondary"
                            >
                                Dokumen perlu ditinjau / revisi ·
                                <span
                                    class="font-semibold text-ink tabular-nums"
                                    >{{
                                        rowOf(row).pending_document_reviews
                                    }}</span
                                >
                            </p>
                            <p
                                v-if="(rowOf(row).unsigned_minutes ?? 0) > 0"
                                class="text-small text-ink-secondary"
                            >
                                Notula / berita acara belum disahkan ·
                                <span
                                    class="font-semibold text-ink tabular-nums"
                                    >{{ rowOf(row).unsigned_minutes }}</span
                                >
                            </p>
                            <p
                                v-if="!rowOf(row).graduation_finalized_at"
                                class="text-small text-ink-secondary"
                            >
                                Kelulusan menunggu finalisasi / buka kembali
                            </p>
                            <p
                                v-if="
                                    rowOf(row).final_report_status ===
                                    'submitted'
                                "
                                class="text-small text-ink-secondary"
                            >
                                Laporan akhir menunggu persetujuan internal
                            </p>
                            <p
                                v-if="
                                    rowOf(row).final_report_status ===
                                    'revision'
                                "
                                class="text-small text-ink-secondary"
                            >
                                Laporan akhir dalam revisi
                            </p>
                            <p
                                v-if="
                                    (rowOf(row).pending_document_reviews ??
                                        0) === 0 &&
                                    (rowOf(row).unsigned_minutes ?? 0) === 0 &&
                                    rowOf(row).graduation_finalized_at &&
                                    !['submitted', 'revision'].includes(
                                        rowOf(row).final_report_status ?? '',
                                    )
                                "
                                class="text-small text-ink-muted"
                            >
                                Tidak ada persetujuan tertunda
                            </p>
                        </div>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="`/kegiatan/${row.id}/operasional`"
                                :class="linkSecondary"
                            >
                                <FileText
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Periksa Dokumen
                            </Link>
                            <Link
                                :href="`/kegiatan/${row.id}/operasional#dokumen`"
                                :class="linkSecondary"
                            >
                                Validasi KAK
                            </Link>
                            <Link
                                :href="`/kegiatan/${row.id}/kelulusan`"
                                :class="linkSecondary"
                            >
                                <GraduationCap
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Finalisasi Kelulusan
                            </Link>
                            <Link
                                :href="`/kegiatan/${row.id}/kelulusan#laporan-akhir`"
                                :class="linkSecondary"
                            >
                                <FileCheck2
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Persetujuan Laporan Akhir
                            </Link>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>
