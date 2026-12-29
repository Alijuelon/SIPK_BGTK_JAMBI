<script setup lang="ts">
import { UserCog } from '@lucide/vue';
import { computed } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
    type DataTableRow,
} from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

const columns: DataTableColumn[] = [
    { key: 'name', label: 'Nama' },
    { key: 'position_label', label: 'Posisi' },
    { key: 'activity_title', label: 'Kegiatan' },
];

const rows = computed<DataTableRow[]>(() =>
    props.activities.flatMap((activity) =>
        (activity.committees ?? []).map((member: any, index: number) => ({
            id: `${activity.id}-${member.position}-${index}`,
            name: member.name,
            email: member.email,
            position_label: member.position_label,
            activity_title: activity.title,
            tasks_count: activity.tasks_count ?? 0,
        })),
    ),
);
</script>

<template>
    <PanitiaPage
        title="Panitia — Ketua · Tim Panitia"
        description="Data panitia, pembagian tugas, dan progres pekerjaan."
        :icon="UserCog"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader title="Daftar Tim Panitia" :icon="UserCog" />
                <DataTable
                    :columns="columns"
                    :rows="rows"
                    mobile-table
                    search-placeholder="Cari anggota..."
                    empty-title="Belum ada anggota tim panitia"
                    empty-description="Komposisi tim akan tampil setelah kegiatan ditugaskan."
                >
                    <template #cell-name="{ row }">
                        <div class="min-w-0">
                            <p class="font-semibold text-ink">{{ row.name }}</p>
                            <p class="text-small truncate text-ink-secondary">
                                {{ row.email }}
                            </p>
                        </div>
                    </template>
                    <template #cell-position_label="{ row }">
                        <span
                            class="text-tag rounded-pill bg-tag-blue-bg px-2.5 py-1 text-tag-blue-text"
                        >
                            {{ row.position_label }}
                        </span>
                    </template>
                    <template #cell-activity_title="{ row }">
                        <div class="min-w-0">
                            <p class="font-medium text-ink">
                                {{ row.activity_title }}
                            </p>
                            <p class="text-small text-ink-muted">
                                {{ row.tasks_count }} tugas
                            </p>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>
