<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import {
    ChartColumn,
    CircleCheck,
    ClipboardCheck,
    Clock,
    Download,
    History,
    Layers3,
    ListChecks,
    MessageSquareText,
    Save,
    Star,
} from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useActivityBack } from '@/lib/back';
import { formatDateTime } from '@/lib/date';
import { alertAction } from '@/lib/confirm';

const activityBack = useActivityBack();

type QuestionRow = {
    id: number;
    prompt: string;
    type: string;
    weight: number;
};

type AnswerRow = {
    id: number;
    question_id: number;
    answer: string | null;
    score: number | null;
    question?: QuestionRow | null;
};

type EvaluationRow = {
    id: number;
    user_id: string;
    status: string;
    score: number | null;
    feedback: string | null;
    submitted_at: string | null;
    finalized_at: string | null;
    has_submission: boolean;
    can_grade: boolean;
    assessment_id: number | null;
    task_definition_id: number | null;
    class_session_id: number | null;
    user?: { id: string; name: string; email?: string } | null;
    assessment?: { id: number; title: string; type: string } | null;
    task_definition?: { id: number; title: string } | null;
    answers?: AnswerRow[];
};

const props = defineProps<{
    activity: { id: number; title: string };
    evaluations: EvaluationRow[];
    isFacilitatorRoute?: boolean;
    embedded?: boolean;
}>();

const page = usePage();
const basePath = computed(() => (props.isFacilitatorRoute ? '/fasilitator' : '/panitia'));
const taskFilterId = computed(() => {
    const qs = page.url.split('?')[1]?.split('#')[0] ?? '';
    const raw = new URLSearchParams(qs).get('task');
    return raw ? Number(raw) : null;
});
const filteredEvaluations = computed(() =>
    taskFilterId.value
        ? props.evaluations.filter((e) => e.task_definition_id === taskFilterId.value)
        : props.evaluations,
);
const gradedCount = computed(() => filteredEvaluations.value.filter((e) => e.status === 'graded').length);
const pendingCount = computed(() => filteredEvaluations.value.filter((e) => e.status === 'submitted').length);

const scoreInput = reactive<Record<number, number | string>>({});
const feedbackInput = reactive<Record<number, string>>({});
const reasonInput = reactive<Record<number, string>>({});
const answerScore = reactive<Record<number, number | string>>({});
const answerFeedback = reactive<Record<number, string>>({});
const answerReason = reactive<Record<number, string>>({});
const busy = reactive<Record<string, boolean>>({});

const isAmendment = (evaluation: EvaluationRow): boolean =>
    evaluation.finalized_at !== null || evaluation.status === 'graded';

const grade = async (evaluation: EvaluationRow) => {
    const raw = scoreInput[evaluation.id] ?? evaluation.score ?? 0;
    const score = Number(raw);
    if (Number.isNaN(score) || score < 0 || score > 100) {
        await alertAction('Nilai harus 0 sampai 100.');
        return;
    }
    if (isAmendment(evaluation) && !(reasonInput[evaluation.id] ?? '').trim()) {
        await alertAction('Alasan perubahan nilai wajib diisi.');
        return;
    }
    busy[`e${evaluation.id}`] = true;
    router.post(
        `${basePath.value}/penilaian/${evaluation.id}`,
        {
            score,
            feedback: feedbackInput[evaluation.id] ?? evaluation.feedback ?? null,
            reason: reasonInput[evaluation.id] || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                reasonInput[evaluation.id] = '';
            },
            onFinish: () => {
                busy[`e${evaluation.id}`] = false;
            },
        },
    );
};

const gradeAnswer = async (evaluation: EvaluationRow, answer: AnswerRow) => {
    const raw = answerScore[answer.id] ?? answer.score ?? '';
    if (raw === '' || raw === null) {
        await alertAction('Skor jawaban wajib diisi.');
        return;
    }
    const score = Number(raw);
    if (Number.isNaN(score) || score < 0 || score > 100) {
        await alertAction('Skor harus 0 sampai 100.');
        return;
    }
    if (isAmendment(evaluation) && !(answerReason[answer.id] ?? '').trim()) {
        await alertAction('Alasan perubahan nilai wajib diisi.');
        return;
    }
    busy[`a${answer.id}`] = true;
    router.post(
        `${basePath.value}/penilaian/${evaluation.id}/jawaban/${answer.id}`,
        {
            score,
            feedback: answerFeedback[answer.id] || evaluation.feedback || null,
            reason: answerReason[answer.id] || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                answerReason[answer.id] = '';
            },
            onFinish: () => {
                busy[`a${answer.id}`] = false;
            },
        },
    );
};

const downloadUrl = (evaluation: EvaluationRow): string | null => {
    if (!evaluation.has_submission) return null;
    if (evaluation.task_definition_id) {
        return `/tugas/${evaluation.task_definition_id}/unduh/${evaluation.id}`;
    }
    if (evaluation.class_session_id) {
        return `/fasilitator/sesi/${evaluation.class_session_id}/tugas/${evaluation.id}/unduh`;
    }
    return null;
};

const essayAnswers = (evaluation: EvaluationRow): AnswerRow[] =>
    (evaluation.answers ?? []).filter((a) => a.question?.type === 'essay');
</script>

<template>
    <Head v-if="!props.embedded" title="Antrean Penilaian" />
    <div>
        <PageHeader
            :back-href="props.embedded ? undefined : activityBack(activity.id, 'penilaian')"
            :title="isFacilitatorRoute ? 'Antrean Penilaian' : 'Pantauan Penilaian'"
            :description="isFacilitatorRoute ? activity.title : `${activity.title} · Pantauan panitia (penilaian dilakukan fasilitator)`"
            :icon="ClipboardCheck"
        >
            <template v-if="!props.embedded">
                <Link
                    v-if="isFacilitatorRoute"
                    href="/fasilitator/kelas"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <Layers3 class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                    Kelas & Kegiatan
                </Link>
                <Link
                    v-else
                    :href="`/panitia/kegiatan/${activity.id}/bank-soal`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <ListChecks class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                    Bank Soal
                </Link>
                <Link
                    :href="`${basePath}/kegiatan/${activity.id}/rekap-nilai`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <ChartColumn class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                    Rekap Nilai
                </Link>
            </template>
        </PageHeader>

        <section class="mb-3 grid gap-3 sm:grid-cols-3">
            <StatCard
                label="Total Evaluasi"
                :value="filteredEvaluations.length"
                detail="Tes, tugas, dan esai"
                :icon="ClipboardCheck"
            />
            <StatCard
                label="Menunggu Dinilai"
                :value="pendingCount"
                detail="Sudah dikumpulkan"
                :icon="Clock"
            />
            <StatCard
                v-if="isFacilitatorRoute"
                label="Siap Dinilai"
                :value="filteredEvaluations.filter((e) => e.can_grade).length"
                detail="Sesuai kewenangan Anda"
                :icon="CircleCheck"
            />
            <StatCard
                v-else
                label="Sudah Dinilai"
                :value="gradedCount"
                detail="Selesai dinilai fasilitator"
                :icon="CircleCheck"
            />
        </section>

        <EmptyState
            v-if="!filteredEvaluations.length"
            title="Belum ada kiriman"
            description="Kiriman tes dan tugas peserta akan muncul setelah mereka mengumpulkan."
            :icon="ListChecks"
        />

        <div v-else class="space-y-3">
            <Panel v-for="evaluation in filteredEvaluations" :key="evaluation.id">
                <div class="card-surface">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-bold text-ink">
                                    {{ evaluation.user?.name ?? evaluation.user_id }}
                                </p>
                                <StatusPill :status="evaluation.status" />
                                <TagChip
                                    v-if="evaluation.score !== null"
                                    tone="blue"
                                >
                                    Nilai {{ evaluation.score }}
                                </TagChip>
                            </div>
                            <p class="mt-1 text-small text-ink-muted">
                                {{
                                    evaluation.assessment?.title ??
                                    evaluation.task_definition?.title ??
                                    'Evaluasi'
                                }}
                                · dikumpulkan {{ formatDateTime(evaluation.submitted_at) }}
                                <span v-if="evaluation.feedback">
                                    · Umpan balik: {{ evaluation.feedback }}
                                </span>
                            </p>
                        </div>
                        <a
                            v-if="downloadUrl(evaluation)"
                            :href="downloadUrl(evaluation) ?? undefined"
                            :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                        >
                            <Download class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Unduh Berkas
                        </a>
                    </div>

                    <div
                        v-if="evaluation.can_grade"
                        class="mt-4 grid gap-3 soft-inner p-4 sm:grid-cols-[100px_1fr_auto] sm:items-end"
                    >
                        <FormField
                            label="Nilai 0-100"
                            :for-id="`eval-score-${evaluation.id}`"
                        >
                            <Input
                                :id="`eval-score-${evaluation.id}`"
                                v-model="scoreInput[evaluation.id]"
                                type="number"
                                min="0"
                                max="100"
                                step="0.01"
                                :icon="Star"
                                :placeholder="
                                    evaluation.score !== null ? String(evaluation.score) : '0'
                                "
                            />
                        </FormField>
                        <FormField
                            label="Umpan Balik"
                            :for-id="`eval-feedback-${evaluation.id}`"
                        >
                            <Input
                                :id="`eval-feedback-${evaluation.id}`"
                                v-model="feedbackInput[evaluation.id]"
                                type="text"
                                :icon="MessageSquareText"
                                placeholder="Umpan balik untuk peserta"
                            />
                        </FormField>
                        <Button
                            type="button"
                            :disabled="busy[`e${evaluation.id}`]"
                            @click="grade(evaluation)"
                        >
                            <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Simpan Nilai
                        </Button>
                        <div
                            v-if="isAmendment(evaluation)"
                            class="sm:col-span-3"
                        >
                            <FormField
                                label="Alasan perubahan nilai (wajib)"
                                :for-id="`eval-reason-${evaluation.id}`"
                            >
                                <Input
                                    :id="`eval-reason-${evaluation.id}`"
                                    v-model="reasonInput[evaluation.id]"
                                    type="text"
                                    :icon="History"
                                    placeholder="Alasan amendemen nilai"
                                />
                            </FormField>
                        </div>
                    </div>
                    <p v-else class="mt-3 text-small text-ink-muted">
                        Anda dapat melihat kiriman ini, namun penilaian hanya dapat dilakukan oleh
                        fasilitator yang mengampu kelas/sesi terkait.
                    </p>

                    <div
                        v-if="essayAnswers(evaluation).length"
                        class="mt-4 space-y-2 border-t border-border pt-4"
                    >
                        <p class="flex items-center gap-1.5 text-table-head text-ink-secondary">
                            <ListChecks class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Jawaban Uraian
                        </p>
                        <div
                            v-for="answer in essayAnswers(evaluation)"
                            :key="answer.id"
                            class="item-surface p-3"
                        >
                            <p class="text-small font-semibold text-ink">
                                {{ answer.question?.prompt }}
                            </p>
                            <p
                                class="mt-2 whitespace-pre-wrap rounded-input bg-surface-soft px-3 py-2 text-small text-ink"
                            >
                                {{ answer.answer || '-' }}
                            </p>
                            <p class="mt-1 text-small text-ink-muted">
                                Bobot {{ answer.question?.weight }} · Skor saat ini:
                                {{ answer.score ?? 'belum dinilai' }}
                            </p>
                            <div
                                v-if="evaluation.can_grade"
                                class="mt-3 grid gap-3 sm:grid-cols-[100px_1fr_auto] sm:items-end"
                            >
                                <FormField
                                    label="Skor 0-100"
                                    :for-id="`answer-score-${answer.id}`"
                                >
                                    <Input
                                        :id="`answer-score-${answer.id}`"
                                        v-model="answerScore[answer.id]"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.01"
                                        :icon="Star"
                                        :placeholder="
                                            answer.score !== null
                                                ? String(answer.score)
                                                : '0'
                                        "
                                    />
                                </FormField>
                                <FormField
                                    label="Umpan Balik"
                                    :for-id="`answer-feedback-${answer.id}`"
                                >
                                    <Input
                                        :id="`answer-feedback-${answer.id}`"
                                        v-model="answerFeedback[answer.id]"
                                        type="text"
                                        :icon="MessageSquareText"
                                        placeholder="Catatan penilaian esai"
                                    />
                                </FormField>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    :disabled="busy[`a${answer.id}`]"
                                    @click="gradeAnswer(evaluation, answer)"
                                >
                                    <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Nilai Esai
                                </Button>
                                <div
                                    v-if="isAmendment(evaluation)"
                                    class="sm:col-span-3"
                                >
                                    <FormField
                                        label="Alasan perubahan skor esai (wajib)"
                                        :for-id="`answer-reason-${answer.id}`"
                                    >
                                        <Input
                                            :id="`answer-reason-${answer.id}`"
                                            v-model="answerReason[answer.id]"
                                            type="text"
                                            :icon="History"
                                            placeholder="Alasan amendemen"
                                        />
                                    </FormField>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </Panel>
        </div>
    </div>
</template>
