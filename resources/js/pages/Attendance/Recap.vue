<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    ClipboardCheck,
    Download,
    Search,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, { type DataTableColumn, type DataTableRow } from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import { buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useActivityBack } from '@/lib/back';

const activityBack = useActivityBack();

const props = defineProps<{
    activity: any;
    classes: any[];
    formulaNote: string;
    canOpenSessions?: boolean;
    embedded?: boolean;
}>();

const query = ref('');
const filtered = computed(() => {
    const q = query.value.trim().toLowerCase();
    if (!q) return props.classes;
    return props.classes
        .map((c) => {
            const classMatches = String(c.name ?? '').toLowerCase().includes(q);
            return {
                ...c,
                participants: classMatches
                    ? c.participants ?? []
                    : (c.participants ?? []).filter((p: any) => String(p.name ?? '').toLowerCase().includes(q)),
            };
        })
        .filter((c) => String(c.name ?? '').toLowerCase().includes(q) || c.participants.length);
});

const recapColumns = computed<DataTableColumn[]>(() => [
    { key: 'class_name', label: 'Kelas' },
    { key: 'name', label: 'Peserta' },
    { key: 'attendance_pct', label: 'Kehadiran', align: 'right' },
    ...(props.canOpenSessions === false
        ? []
        : [{ key: 'sessions', label: 'Sesi', sortable: false }]),
]);
const recapRows = computed<DataTableRow[]>(() =>
    filtered.value.flatMap((item) => (item.participants ?? []).map((person: any) => ({
        id: `${item.id}-${person.user_id}`,
        class_name: item.name,
        name: person.name,
        attendance_pct: Number(person.attendance_pct) || 0,
        sessions: item.sessions ?? [],
    }))),
);

const exportHref = computed(() => `/kegiatan/${props.activity.id}/presensi/rekap/export`);
</script>

<template>
    <Head v-if="!embedded" title="Rekap Presensi" />
    <div>
        <PageHeader
            :compact="embedded"
            :back-href="embedded ? undefined : activityBack(activity.id, 'presensi')"
            :title="embedded ? 'Rekap Presensi' : `Rekap Presensi — ${activity.title}`"
            :description="formulaNote"
            :icon="ClipboardCheck"
        >
            <a :href="exportHref" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">
                <Download class="size-4" stroke-width="1.75" /> Export CSV
            </a>
        </PageHeader>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Rekap presensi peserta" :icon="ClipboardCheck" />
                <DataTable :columns="recapColumns" :rows="recapRows" :searchable="false" empty-title="Belum ada data rekap" empty-description="Rekap presensi per kelas akan tampil setelah kelas dan sesi dibuat.">
                    <template #toolbar><Input v-model="query" :icon="Search" class="max-w-xs" placeholder="Cari kelas atau nama peserta..." /></template>
                    <template #cell-attendance_pct="{ row }"><ProgressBar :label="String(row.name)" :value="Number(row.attendance_pct)" :max="100" :caption="`${row.attendance_pct}%`" /></template>
                    <template #cell-sessions="{ row }">
                        <div class="flex flex-wrap gap-2">
                            <template v-for="session in row.sessions as any[]" :key="session.id">
                                <a :href="`/sesi/${session.id}/presensi/review`" class="text-small font-semibold text-primary hover:underline">Review</a>
                                <a :href="`/sesi/${session.id}/presensi/rekap`" class="text-small font-semibold text-primary hover:underline">Rekap</a>
                            </template>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </div>
</template>
