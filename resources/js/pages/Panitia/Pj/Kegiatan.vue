<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Layers3 } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, { type DataTableColumn } from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { buttonVariants } from '@/components/ui/button';

import { formatStatusLabel } from '@/lib/status';
import { dateKey } from '@/lib/date';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'selected_count', label: 'Peserta', sortable: false },
    { key: 'registration', label: 'Status daftar', sortable: false },
    { key: 'graduation', label: 'Kelulusan', sortable: false },
    { key: 'actions', label: 'Aksi', sortable: false },
];

const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
];

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

const fmtDate = (value: unknown): string => {
    if (!value) return '-';
    const parsed = new Date(`${dateKey(String(value))}T00:00:00Z`);
    return Number.isNaN(parsed.getTime())
        ? String(value)
        : dateFormat.format(parsed);
};

const dateRange = (activity: {
    starts_at?: unknown;
    ends_at?: unknown;
}): string => {
    const { starts_at, ends_at } = activity;
    if (!starts_at) return '';
    return ends_at && ends_at !== starts_at
        ? `${fmtDate(starts_at)} – ${fmtDate(ends_at)}`
        : fmtDate(starts_at);
};
</script>

<template>
    <PanitiaPage
        title="Panitia — PJ · Kegiatan"
        description="Informasi kegiatan, pelaksanaan, laporan, dan dokumen untuk diperiksa."
        :icon="Layers3"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader title="Daftar kegiatan" :icon="Layers3" />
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
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <StatusPill
                                    :status="String(row.status ?? '')"
                                />
                                <span
                                    v-if="dateRange(row)"
                                    class="text-small text-ink-muted"
                                >
                                    {{ dateRange(row) }}
                                </span>
                            </div>
                        </div>
                    </template>
                    <template #cell-selected_count="{ row }">
                        <p class="text-ink tabular-nums">
                            {{ row.selected_count ?? 0 }} /
                            {{ row.quota ?? '-' }} peserta
                        </p>
                        <p class="text-small mt-0.5 text-ink-muted">
                            Pendaftar {{ row.applicants_count ?? 0 }} · Lulus
                            {{ row.passed_count ?? 0 }} · Surat
                            {{ row.letters_count ?? 0 }}
                        </p>
                    </template>
                    <template #cell-registration="{ row }">
                        <StatusPill
                            :label="
                                row.participants_locked_at
                                    ? 'Terkunci'
                                    : 'Terbuka'
                            "
                            :tone="
                                row.participants_locked_at ? 'slate' : 'green'
                            "
                        />
                    </template>
                    <template #cell-graduation="{ row }">
                        <StatusPill
                            :label="
                                row.graduation_finalized_at
                                    ? 'Final'
                                    : 'Belum final'
                            "
                            :tone="
                                row.graduation_finalized_at ? 'green' : 'amber'
                            "
                        />
                        <p class="text-small mt-1 text-ink-muted">
                            Laporan akhir:
                            {{
                                row.final_report_status
                                    ? formatStatusLabel(
                                          String(row.final_report_status),
                                      )
                                    : 'Draf'
                            }}
                        </p>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="`/panitia/kegiatan/${row.id}?menu=pembelajaran`"
                                :class="buttonVariants({ size: 'sm' })"
                                >Kelola</Link
                            >
                            <a
                                :href="`/kegiatan/${row.id}/kelulusan/export`"
                                :class="linkSecondary"
                                >Ekspor kelulusan</a
                            >
                            <a
                                :href="`/kegiatan/${row.id}/laporan-akhir`"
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
