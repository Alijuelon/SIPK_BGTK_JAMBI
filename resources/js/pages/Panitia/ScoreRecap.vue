<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ChartColumn,
    ChevronDown,
    ChevronUp,
    ChevronsUpDown,
    CircleCheck,
    ClipboardCheck,
    FileSpreadsheet,
    ListChecks,
    Percent,
    Search,
    Send,
    Users,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, { type DataTableColumn, type DataTableRow } from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useActivityBack } from '@/lib/back';

const activityBack = useActivityBack();
const backHref = computed(() => activityBack(props.activity.id, 'rekap-nilai'));

type Row = {
    application_id: number;
    user_id: string;
    name: string | null;
    email: string | null;
    status: string;
    class_name: string | null;
    attendance_pct: number;
    pretest: number | null;
    posttest: number | null;
    task_average: number | null;
    final_score: number | null;
    weights: { pretest: number; posttest: number; task: number };
};

type RecapTarget = {
    activity_class_id: number | null;
    class_name: string;
    submitted_at: string | null;
};

type RecapSubmission = {
    id: number;
    activity_class_id: number | null;
    user_name: string;
    class_name: string;
    submitted_at: string;
};

const props = withDefaults(
    defineProps<{
        activity: { id: number; title: string; passing_score?: number | null; minimum_attendance?: number | null };
        rows: Row[];
        formulaNote: string;
        isFacilitator: boolean;
        recapSubmissions?: RecapSubmission[];
        recapTargets?: RecapTarget[];
        embedded?: boolean;
    }>(),
    { recapSubmissions: () => [], recapTargets: () => [], embedded: false },
);

const sendingRecap = ref(false);

const submitRecap = (target: RecapTarget) => {
    sendingRecap.value = true;
    router.post(
        `/fasilitator/kegiatan/${props.activity.id}/rekap-nilai/kirim`,
        { activity_class_id: target.activity_class_id },
        { preserveScroll: true, onFinish: () => (sendingRecap.value = false) },
    );
};

const formatDateTime = (value: string | null) =>
    value
        ? new Intl.DateTimeFormat('id-ID', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
              timeZone: 'Asia/Jakarta',
          }).format(new Date(value))
        : '-';

const search = ref('');
const sortBy = ref<'name' | 'final_score' | 'attendance_pct'>('name');
const sortDir = ref<'asc' | 'desc'>('asc');

const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    const rows = q
        ? props.rows.filter((r) =>
              [r.name, r.email, r.class_name, r.status].some((v) => (v ?? '').toLowerCase().includes(q)),
          )
        : props.rows;

    const sorted = [...rows].sort((a, b) => {
        const dir = sortDir.value === 'asc' ? 1 : -1;
        if (sortBy.value === 'name') return (a.name ?? '').localeCompare(b.name ?? '') * dir;
        const av = sortBy.value === 'final_score' ? a.final_score : a.attendance_pct;
        const bv = sortBy.value === 'final_score' ? b.final_score : b.attendance_pct;
        return ((av ?? -1) - (bv ?? -1)) * dir;
    });
    return sorted;
});

const toggleSort = (key: 'name' | 'final_score' | 'attendance_pct') => {
    if (sortBy.value === key) sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    else {
        sortBy.value = key;
        sortDir.value = key === 'name' ? 'asc' : 'desc';
    }
};

const avgFinal = computed(() => {
    const vals = props.rows.map((r) => r.final_score).filter((v): v is number => v !== null);
    return vals.length ? Math.round((vals.reduce((a, b) => a + b, 0) / vals.length) * 100) / 100 : '-';
});
const completed = computed(() => props.rows.filter((r) => r.final_score !== null).length);
const scoreColumns: DataTableColumn[] = [
    { key: 'name', label: 'Peserta' },
    { key: 'class_name', label: 'Kelas' },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'attendance_pct', label: 'Kehadiran', align: 'right' },
    { key: 'pretest', label: 'Pre-Test', align: 'right', sortable: false },
    { key: 'posttest', label: 'Post-Test', align: 'right', sortable: false },
    { key: 'task_average', label: 'Tugas', align: 'right', sortable: false },
    { key: 'final_score', label: 'Nilai Akhir', align: 'right' },
];
const scoreRows = computed<DataTableRow[]>(() => filtered.value.map((row) => ({ ...row, id: row.application_id })));
</script>

<template>
    <Head v-if="!props.embedded" title="Rekap Nilai" />
    <div>
        <PageHeader
            :compact="props.embedded" :back-href="props.embedded ? undefined : backHref" title="Rekap Nilai Peserta" :icon="ChartColumn" :description="props.embedded ? undefined : activity.title">
            <template v-if="!props.embedded">
                <Link
                    v-if="!isFacilitator"
                    :href="`/panitia/kegiatan/${activity.id}/bank-soal`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <ListChecks class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Bank Soal
                </Link>
                <Link
                    :href="isFacilitator ? `/fasilitator/kegiatan/${activity.id}/penilaian` : `/panitia/kegiatan/${activity.id}/penilaian`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <ClipboardCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                    {{ isFacilitator ? 'Antrean Penilaian' : 'Pantau Penilaian' }}
                </Link>
            </template>
        </PageHeader>

        <section class="mb-3 grid gap-3 sm:grid-cols-3">
            <StatCard
                label="Total Peserta"
                :value="rows.length"
                detail="Peserta terkonfirmasi dan aktif"
                :icon="Users"
            />
            <StatCard
                label="Sudah Bernilai"
                :value="completed"
                detail="Memiliki nilai akhir"
                :icon="CircleCheck"
            />
            <StatCard
                label="Rata-rata Nilai Akhir"
                :value="avgFinal"
                :detail="activity.passing_score ? `KKM ${activity.passing_score}` : 'Terhadap bobot aktif'"
                :icon="ChartColumn"
            />
        </section>

        <div class="mb-4 soft-inner p-4 text-small text-ink-secondary">
            <Percent class="mr-1 inline size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
            {{ formulaNote }}
            <template v-if="!isFacilitator">
                Bobot saat ini: pre-test {{ rows[0]?.weights?.pretest ?? 20 }}%, post-test
                {{ rows[0]?.weights?.posttest ?? 40 }}%, tugas
                {{ rows[0]?.weights?.task ?? 40 }}%.
            </template>
        </div>

        <Panel v-if="isFacilitator && recapTargets.length">
            <div class="card-surface">
                <CardHeader title="Pengajuan Rekap Nilai" subtitle="Kirim rekap kelas ke Ketua Panitia setelah penilaian lengkap." :icon="Send" />
                <div class="space-y-2">
                    <div
                        v-for="target in recapTargets"
                        :key="target.activity_class_id ?? 0"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-3"
                    >
                        <div>
                            <p class="font-semibold text-ink">{{ target.class_name }}</p>
                            <p v-if="target.submitted_at" class="text-small text-ink-secondary">
                                Diajukan {{ formatDateTime(target.submitted_at) }}
                            </p>
                            <p v-else class="text-small text-ink-muted">Belum diajukan</p>
                        </div>
                        <StatusPill
                            v-if="target.submitted_at"
                            label="Sudah diajukan"
                            tone="green"
                        />
                        <Button v-else size="sm" :disabled="sendingRecap" @click="submitRecap(target)">
                            <Send class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Kirim Rekap
                        </Button>
                    </div>
                </div>
            </div>
        </Panel>

        <Panel v-else-if="!isFacilitator && recapSubmissions.length">
            <div class="card-surface">
                <CardHeader title="Rekap Diajukan Fasilitator" subtitle="Kelas yang sudah mengirim rekap nilai untuk diperiksa." :icon="Send" />
                <div class="space-y-2">
                    <div
                        v-for="item in recapSubmissions"
                        :key="item.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-2 p-3"
                    >
                        <div>
                            <p class="font-semibold text-ink">{{ item.class_name }}</p>
                            <p class="text-small text-ink-secondary">{{ item.user_name }}</p>
                        </div>
                        <StatusPill :label="formatDateTime(item.submitted_at)" tone="blue" />
                    </div>
                </div>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Daftar Nilai" :icon="FileSpreadsheet" />

                <DataTable :columns="scoreColumns" :rows="scoreRows" row-key="id" :searchable="false" empty-title="Belum ada peserta" empty-description="Rekap nilai muncul setelah peserta terkonfirmasi atau aktif mengikuti kegiatan.">
                    <template #toolbar>
                        <TagChip tone="slate">{{ filtered.length }} dari {{ rows.length }} peserta</TagChip>
                    </template>
                    <template #cell-name="{ row }"><p class="font-semibold text-ink">{{ row.name ?? '-' }}</p><p class="text-small text-ink-muted">{{ row.email }}</p></template>
                    <template #cell-status="{ row }"><StatusPill :status="String(row.status)" /></template>
                    <template #cell-attendance_pct="{ row }"><span :class="activity.minimum_attendance && Number(row.attendance_pct) < activity.minimum_attendance ? 'text-danger' : 'text-ink'">{{ row.attendance_pct }}%</span></template>
                    <template #cell-final_score="{ row }"><StatusPill :label="row.final_score === null ? 'Belum' : String(row.final_score)" :tone="row.final_score === null ? 'slate' : activity.passing_score && Number(row.final_score) >= activity.passing_score ? 'green' : 'amber'" /></template>
                </DataTable>
            </div>
        </Panel>
    </div>
</template>
