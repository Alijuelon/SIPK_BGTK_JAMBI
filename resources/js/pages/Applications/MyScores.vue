<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ChartColumn, ClipboardCheck, Eye, GraduationCap, History, NotebookPen, Star } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import TaskCard from '@/components/TaskCard.vue';

type Breakdown = {
    pretest: number | null;
    posttest: number | null;
    task_average: number | null;
    final_score: number | null;
    weights: { pretest: number; posttest: number; task: number };
};

type AttemptRow = {
    id: number;
    title: string;
    task_definition_id: number | null;
    kind: string;
    status: string;
    score: number | null;
    attempt_number: number;
    submitted_at: string | null;
    graded_at: string | null;
    feedback: string | null;
};

type TaskRow = {
    id: number;
    title: string;
    instructions: string;
    due_at: string;
    grading_due_at: string | null;
    allowed_mimes: string[] | null;
    max_size_kb: number;
    submission_status: string | null;
    score: number | null;
};

const props = defineProps<{
    activity: { id: number; title: string; passing_score?: number | null; minimum_attendance?: number | null };
    status: string;
    attendance_pct: number;
    breakdown: Breakdown;
    attempts: AttemptRow[];
    tasks: TaskRow[];
}>();

const kindLabels: Record<string, string> = {
    pre_test: 'Pre-Test',
    post_test: 'Post-Test',
    assessment: 'Tes',
    task: 'Tugas',
};

const formatDateTime = (value?: string | null): string => {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value).slice(0, 16);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const score = (value?: number | null): string => (value === null || value === undefined ? '-' : String(value));

const passed = (): boolean => {
    if (props.breakdown.final_score === null || !props.activity.passing_score) return false;
    return props.breakdown.final_score >= props.activity.passing_score;
};
</script>

<template>
    <Head title="Nilai Saya" />
    <div class="space-y-3">
        <PageHeader title="Nilai & Hasil Evaluasi" :description="activity.title" :icon="ChartColumn">
            <Link
                :href="`/kegiatan-saya`"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard label="Pre-Test" :value="score(breakdown.pretest)" :detail="`Bobot ${breakdown.weights.pretest}%`" :icon="ClipboardCheck" />
            <StatCard label="Post-Test" :value="score(breakdown.posttest)" :detail="`Bobot ${breakdown.weights.posttest}%`" :icon="ClipboardCheck" />
            <StatCard label="Rata-rata Tugas" :value="score(breakdown.task_average)" :detail="`Bobot ${breakdown.weights.task}%`" :icon="NotebookPen" />
            <StatCard
                label="Nilai Akhir"
                :value="score(breakdown.final_score)"
                :detail="activity.passing_score ? `KKM ${activity.passing_score}` : 'Tertimbang'"
                :icon="ChartColumn"
            />
        </section>

        <Panel><div class="card-surface">
            <div class="flex flex-wrap items-center justify-between gap-2 text-body">
                <div>
                    <p class="flex items-center gap-1.5 font-semibold text-ink">
                        <GraduationCap class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        Status Kelulusan
                    </p>
                    <p class="mt-0.5 text-small text-ink-muted">
                        Kehadiran {{ attendance_pct }}%<template v-if="activity.minimum_attendance"> · minimum {{ activity.minimum_attendance }}%</template>
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <StatusPill :status="status" />
                    <span
                        v-if="breakdown.final_score !== null"
                        class="inline-flex items-center rounded-pill px-2.5 py-1 text-tag"
                        :class="passed() ? 'bg-tag-green-bg text-tag-green-text' : 'bg-tag-amber-bg text-tag-amber-text'"
                    >
                        {{ passed() ? 'Memenuhi KKM' : 'Belum memenuhi KKM' }}
                    </span>
                </div>
            </div>
        </div></Panel>

        <section>
            <h2 class="mb-2 flex items-center gap-2 text-card-title text-ink">
                <NotebookPen class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Tugas
            </h2>
            <EmptyState
                v-if="!tasks.length"
                title="Belum ada tugas"
                description="Tugas yang diberikan panitia atau fasilitator akan tampil di sini."
                :icon="NotebookPen"
            />
            <div v-else class="grid gap-3 sm:grid-cols-2">
                <TaskCard
                    v-for="task in tasks"
                    :key="task.id"
                    :title="task.title"
                    :description="task.instructions"
                    :time-left="`Tenggat ${formatDateTime(task.due_at)}`"
                    class="h-full"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusPill v-if="task.submission_status" :status="task.submission_status" />
                        <span class="inline-flex items-center gap-1.5 text-small text-ink-muted">
                            <Star class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            <span>Nilai: <b class="font-semibold text-ink tabular-nums">{{ score(task.score) }}</b></span>
                        </span>
                    </div>
                    <template #footer>
                        <Link
                            :href="`/tugas/${task.id}`"
                            class="ml-auto inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-3 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-9"
                        >
                            <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                            {{ task.submission_status ? 'Lihat / Ganti Berkas' : 'Kerjakan Tugas' }}
                        </Link>
                    </template>
                </TaskCard>
            </div>
        </section>

        <section>
            <h2 class="mb-2 flex items-center gap-2 text-card-title text-ink">
                <History class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Riwayat Tes & Evaluasi
            </h2>
            <EmptyState
                v-if="!attempts.length"
                title="Belum ada riwayat"
                description="Hasil pre-test, post-test, dan tugas yang dikumpulkan akan tercatat di sini."
                :icon="History"
            />
            <Panel v-else><div class="card-surface">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-table-cell text-left">
                        <thead class="text-table-head text-ink-secondary">
                            <tr class="border-b border-border">
                                <th class="px-4 py-2.5 font-semibold">Nama</th>
                                <th class="px-4 py-2.5 font-semibold">Jenis</th>
                                <th class="px-4 py-2.5 text-right font-semibold">Percobaan</th>
                                <th class="px-4 py-2.5 font-semibold">Status</th>
                                <th class="px-4 py-2.5 text-right font-semibold">Nilai</th>
                                <th class="px-4 py-2.5 font-semibold">Dikumpulkan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="attempt in attempts" :key="attempt.id" class="border-b border-border last:border-0 hover:bg-surface-soft">
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-ink">{{ attempt.title }}</p>
                                    <p v-if="attempt.feedback" class="mt-0.5 text-small text-ink-muted">{{ attempt.feedback }}</p>
                                </td>
                                <td class="px-4 py-3 text-small text-ink-secondary">{{ kindLabels[attempt.kind] ?? attempt.kind }}</td>
                                <td class="px-4 py-3 text-right text-small text-ink-secondary tabular-nums">{{ attempt.attempt_number ?? '-' }}</td>
                                <td class="px-4 py-3"><StatusPill :status="attempt.status" /></td>
                                <td class="px-4 py-3 text-right font-semibold text-ink tabular-nums">{{ score(attempt.score) }}</td>
                                <td class="px-4 py-3 text-small text-ink-secondary tabular-nums">{{ formatDateTime(attempt.submitted_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div></Panel>
        </section>
    </div>
</template>
