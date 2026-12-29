<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    ChartColumn,
    FileCheck2,
    FileText,
    ListChecks,
    NotebookPen,
} from '@lucide/vue';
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

const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
];
const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'tasks_count', label: 'Tugas' },
    { key: 'claims_count', label: 'Klaim' },
    { key: 'final_report_status', label: 'Laporan akhir' },
    { key: 'actions', label: 'Aksi', sortable: false },
];
const rows = computed<DataTableRow[]>(() =>
    props.activities.map((activity) => ({
        ...activity,
        final_report_status: activity.final_report_status ?? 'draf',
    })),
);
</script>

<template>
    <PanitiaPage
        title="Panitia — Anggota · Tugas Saya"
        description="Daftar tugas, unggah dokumen, dokumentasi, dan notula."
        :icon="NotebookPen"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Kegiatan yang ditugaskan"
                    :icon="NotebookPen"
                />
                <DataTable
                    :columns="columns"
                    :rows="rows"
                    mobile-table
                    search-placeholder="Cari kegiatan..."
                    empty-title="Belum ada kegiatan yang ditugaskan"
                    empty-description="Kegiatan yang menugaskan Anda akan muncul di sini."
                >
                    <template #cell-actions="{ row }">
                        <div class="flex flex-wrap justify-end gap-2">
                            <Link
                                :href="`/panitia/kegiatan/${row.id}/tugas`"
                                :class="linkSecondary"
                            >
                                <NotebookPen
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Daftar Tugas
                            </Link>
                            <Link
                                :href="`/panitia/kegiatan/${row.id}/bank-soal`"
                                :class="linkSecondary"
                            >
                                <ListChecks
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Bank Soal
                            </Link>
                            <Link
                                :href="`/panitia/kegiatan/${row.id}/penilaian`"
                                :class="linkSecondary"
                            >
                                <ChartColumn
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Penilaian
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
                                Dokumen &amp; Notula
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
                                Bantu Unggah Laporan Akhir
                            </Link>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>
