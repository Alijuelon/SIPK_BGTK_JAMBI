<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarDays, Layers3 } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
    type DataTableRow,
} from '@/components/DataTable.vue';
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

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'stats', label: 'Statistik', sortable: false },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const rows: DataTableRow[] = props.activities;

const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
];

const scheduleText = (activity: DataTableRow): string => {
    const parts = [
        formatDate(activity.starts_at as string | null),
        formatDate(activity.ends_at as string | null),
    ].filter((part) => part !== '-');

    return parts.length > 0 ? parts.join(' · ') : 'Jadwal belum ditetapkan';
};
</script>

<template>
    <PanitiaPage
        title="Panitia — Anggota · Kegiatan"
        description="Informasi, jadwal, dan pelaksanaan kegiatan."
        :icon="Layers3"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader title="Kegiatan Ditugaskan" :icon="CalendarDays" />
                <DataTable
                    :columns="columns"
                    :rows="rows"
                    mobile-table
                    search-placeholder="Cari kegiatan..."
                    empty-title="Belum ada kegiatan yang ditugaskan"
                    empty-description="Penugasan sebagai Anggota akan muncul setelah ditetapkan oleh Admin BGTK."
                >
                    <template #cell-title="{ row }">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-body font-semibold text-ink">
                                    {{ row.title }}
                                </span>
                                <StatusPill
                                    :status="String(row.status ?? '')"
                                />
                            </div>
                            <p class="text-small mt-1 text-ink-muted">
                                {{ scheduleText(row) }}
                            </p>
                        </div>
                    </template>
                    <template #cell-stats="{ row }">
                        <p class="text-small text-ink-secondary">
                            Pendaftar {{ row.applicants_count }} / Terpilih
                            {{ row.selected_count }}/{{ row.quota ?? '-' }} ·
                            Lulus {{ row.passed_count }} · Surat
                            {{ row.letters_count }}
                        </p>
                    </template>
                    <template #cell-aksi="{ row }">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="`/panitia/kegiatan/${row.id}?menu=pembelajaran`"
                                :class="buttonVariants({ size: 'sm' })"
                            >
                                Kelola
                            </Link>
                            <a
                                :href="`/kegiatan/${row.id}/laporan-akhir`"
                                :class="linkSecondary"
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
