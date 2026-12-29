<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { CalendarDays, Layers3, Paperclip } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, { type DataTableColumn, type DataTableRow } from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { type PanitiaActivity } from '@/components/PanitiaActivityCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip, { type TagTone } from '@/components/TagChip.vue';
import { buttonVariants } from '@/components/ui/button';
import { dateKey } from '@/lib/date';

const props = defineProps<{
    activities: PanitiaActivity[];
    counts: Record<string, number>;
    filters: { peran: string };
    positions: { key: string; label: string }[];
}>();

const filterLink = (peran: string) =>
    peran === '' ? '/panitia/kegiatan' : `/panitia/kegiatan?peran=${peran}`;

const options = computed(() => [
    { key: '', label: 'Semua Peran' },
    ...props.positions,
]);

const pillClass = (active: boolean) =>
    buttonVariants({ variant: active ? 'default' : 'secondary', size: 'sm' });

const countOf = (key: string): number => props.counts[key || 'all'] ?? 0;

const countClass = (active: boolean) =>
    active
        ? 'rounded-pill bg-primary-foreground/20 px-1.5 py-0.5 text-tag font-bold text-primary-foreground tabular-nums'
        : 'rounded-pill bg-surface-soft px-1.5 py-0.5 text-tag font-bold text-ink-secondary tabular-nums';

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'position', label: 'Peran', sortable: false },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'selected_count', label: 'Peserta', sortable: false },
    { key: 'actions', label: 'Aksi', sortable: false },
];

const rows = computed<DataTableRow[]>(() =>
    props.activities.map((activity) => ({
        row_key: `${activity.position}-${activity.id}`,
        id: activity.id,
        title: activity.title,
        status: activity.status,
        status_label: activity.status_label,
        position: activity.position,
        position_label: activity.position_label,
        starts_at: activity.starts_at,
        ends_at: activity.ends_at,
        selected_count: activity.selected_count,
        quota: activity.quota,
        applicants_count: activity.applicants_count,
        file_st_url: activity.file_st_url,
    })),
);

const roleTone: Record<string, TagTone> = {
    pj: 'rose',
    ketua: 'blue',
    keuangan: 'teal',
    anggota: 'amber',
};

const statusTone: Record<string, TagTone> = {
    draft: 'slate',
    pending_approval: 'amber',
    approved: 'blue',
    open: 'green',
    ongoing: 'blue',
    completed: 'green',
    archived: 'slate',
};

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

const fmtDate = (value: string | null | undefined): string => {
    if (!value) return '-';
    const parsed = new Date(`${dateKey(value)}T00:00:00Z`);
    return Number.isNaN(parsed.getTime())
        ? String(value)
        : dateFormat.format(parsed);
};

const dateRange = (activity: PanitiaActivity): string => {
    const { starts_at, ends_at } = activity;
    if (!starts_at) return '';
    return ends_at && ends_at !== starts_at
        ? `${fmtDate(starts_at)} – ${fmtDate(ends_at)}`
        : fmtDate(starts_at);
};
</script>

<template>
    <Head title="Kegiatan Panitia" />
    <div>
        <PageHeader
            title="Kegiatan"
            :icon="Layers3"
            description="Kegiatan aktif sesuai peran kepanitiaan Anda di setiap kegiatan."
        />

        <nav aria-label="Filter peran" class="mb-3 flex flex-wrap gap-2">
            <Link
                v-for="option in options"
                :key="option.key || 'semua'"
                :href="filterLink(option.key)"
                :class="pillClass(props.filters.peran === option.key)"
            >
                {{ option.label }}
                <span
                    v-if="countOf(option.key) > 0"
                    :class="countClass(props.filters.peran === option.key)"
                >
                    {{ countOf(option.key) }}
                </span>
            </Link>
        </nav>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Daftar kegiatan" :icon="Layers3" />
                <DataTable
                    :columns="columns"
                    :rows="rows"
                    row-key="row_key"
                    :searchable="false"
                    empty-title="Belum ada kegiatan aktif"
                    empty-description="Penugasan panitia pada kegiatan yang sedang berjalan akan muncul di sini."
                >
                    <template #cell-title="{ row }">
                        <div class="min-w-0">
                            <p class="text-body font-semibold text-ink">{{ row.title }}</p>
                            <p
                                v-if="dateRange(row as PanitiaActivity)"
                                class="mt-0.5 flex items-center gap-1.5 text-small text-ink-muted"
                            >
                                <CalendarDays class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                {{ dateRange(row as PanitiaActivity) }}
                            </p>
                        </div>
                    </template>
                    <template #cell-position="{ row }">
                        <TagChip :tone="roleTone[String(row.position)] ?? 'slate'">
                            {{ row.position_label }}
                        </TagChip>
                    </template>
                    <template #cell-status="{ row }">
                        <StatusPill
                            :label="String(row.status_label)"
                            :tone="statusTone[String(row.status)] ?? 'slate'"
                        />
                    </template>
                    <template #cell-selected_count="{ row }">
                        <p class="tabular-nums text-ink">
                            {{ row.selected_count }}/{{ row.quota }} peserta
                        </p>
                        <p class="mt-0.5 text-small text-ink-muted">
                            Pendaftar {{ row.applicants_count }}
                        </p>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="`/panitia/kegiatan/${row.id}`"
                                :class="buttonVariants({ size: 'sm' })"
                            >
                                Kelola
                            </Link>
                            <a
                                v-if="row.file_st_url"
                                :href="String(row.file_st_url)"
                                target="_blank"
                                rel="noopener"
                                :class="linkSecondary"
                            >
                                <Paperclip class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Unduh Surat Tugas
                            </a>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </div>
</template>
