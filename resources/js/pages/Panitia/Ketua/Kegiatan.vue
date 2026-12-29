<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarDays, Layers3 } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, { type DataTableColumn } from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatDate } from '@/lib/date';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

const stageLabels: Record<string, string> = {
    ongoing: 'Sedang Berjalan',
    upcoming: 'Belum Berjalan',
    done: 'Selesai',
};

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'selected_count', label: 'Peserta', align: 'right' },
    { key: 'stage', label: 'Status' },
    { key: 'actions', label: 'Aksi', sortable: false },
];

const linkPrimary = buttonVariants({ size: 'sm' });
const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
];
</script>

<template>
    <PanitiaPage
        title="Panitia - Ketua · Kegiatan"
        description="Pilih kegiatan untuk mengelola pengaturan kegiatan & RAB, kelas, presensi, kelulusan, dan laporan akhir."
        :icon="Layers3"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader title="Kegiatan Ditugaskan" :icon="CalendarDays" />
                <DataTable
                    :columns="columns"
                    :rows="props.activities"
                    mobile-table
                    search-placeholder="Cari kegiatan..."
                    empty-title="Belum ada kegiatan yang ditugaskan"
                    empty-description="Penugasan sebagai Ketua akan muncul setelah ditetapkan oleh Admin BGTK."
                >
                    <template #cell-title="{ row }">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold text-ink">{{
                                    row.title
                                }}</span>
                                <StatusPill :status="String(row.status)" />
                            </div>
                            <p class="text-small mt-0.5 text-ink-muted">
                                {{ formatDate(String(row.starts_at ?? '')) }} -
                                {{ formatDate(String(row.ends_at ?? '')) }} ·
                                MAK: {{ row.mak_code ?? '-' }}
                            </p>
                        </div>
                    </template>
                    <template #cell-selected_count="{ row }">
                        {{ row.selected_count ?? 0 }} / {{ row.quota ?? '-' }}
                        <span class="text-small block text-ink-muted"
                            >terpilih ·
                            {{ row.applicants_count ?? 0 }} pendaftar</span
                        >
                    </template>
                    <template #cell-stage="{ row }">
                        <span
                            class="text-small font-medium text-ink-secondary"
                            >{{ stageLabels[String(row.stage)] ?? '-' }}</span
                        >
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="`/panitia/kegiatan/${row.id}?menu=pengaturan`"
                                :class="linkPrimary"
                                >Kelola</Link
                            >
                            <Link
                                :href="`/panitia/kegiatan/${row.id}?menu=tim`"
                                :class="linkSecondary"
                                >Detail kegiatan</Link
                            >
                            <a
                                :href="`/panitia/kegiatan/${row.id}?menu=laporan-akhir`"
                                :class="linkSecondary"
                                >Laporan akhir</a
                            >
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>
