<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, ChartColumn, ClipboardCheck, Clock, ListChecks, Send } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { confirmAction } from '@/lib/confirm';

type OptionRow = { id: number; label: string; value: string; is_correct?: boolean; explanation?: string | null };
type QuestionRow = {
    id: number;
    type: string;
    allow_multiple: boolean;
    prompt: string;
    weight: number;
    position: number;
    options?: string[] | null;
    options_list?: OptionRow[];
};
type AnswerRow = { id: number; question_id: number; answer: string | null; score: number | null };

const props = defineProps<{
    assessment: { id: number; activity_id: number; type: string; title: string; duration_minutes: number; show_explanations: boolean };
    questions: QuestionRow[];
    answers: Record<string, AnswerRow> | AnswerRow[];
    attempt: {
        id: number; assessment_id: number; attempt_number: number; status: string;
        score: number | null; started_at: string | null; submitted_at: string | null;
        expires_at: string | null; auto_submitted: boolean;
    };
    remainingSeconds: number;
}>();

const inProgress = computed(() => props.attempt.status === 'in_progress');
const remaining = ref<number>(Math.max(0, props.remainingSeconds ?? 0));
const submitting = ref(false);
const saving = reactive<Record<number, boolean>>({});
const errors = ref<Record<string, string>>({});
let timer: number | null = null;

const answerMap = computed<Record<string, AnswerRow>>(() => {
    if (Array.isArray(props.answers)) {
        return Object.fromEntries(props.answers.map((a) => [String(a.question_id), a]));
    }
    return props.answers ?? {};
});
const answerFor = (questionId: number): AnswerRow | undefined => answerMap.value[String(questionId)];

const optionsOf = (q: QuestionRow): OptionRow[] => {
    if (q.options_list?.length) return q.options_list;
    const legacy = Array.isArray(q.options) ? q.options : [];
    if (q.type === 'scale' && !legacy.length) {
        return ['1', '2', '3', '4', '5'].map((v) => ({ id: Number(v), label: v, value: v }));
    }
    return legacy.map((label, idx) => ({ id: idx + 1, label: String(label), value: String(label) }));
};

const parseMulti = (raw: string | null | undefined): string[] => {
    if (!raw) return [];
    try {
        const decoded = JSON.parse(raw);
        return Array.isArray(decoded) ? decoded.map(String) : [String(decoded)];
    } catch {
        return [raw];
    }
};

const singleValue = reactive<Record<number, string>>({});
const multiValue = reactive<Record<number, string[]>>({});
const essayValue = reactive<Record<number, string>>({});

const initValues = () => {
    for (const q of props.questions) {
        const raw = answerFor(q.id)?.answer ?? null;
        if (q.type === 'essay') essayValue[q.id] = raw ?? '';
        else if (q.type === 'multiple_choice' && q.allow_multiple) multiValue[q.id] = parseMulti(raw);
        else singleValue[q.id] = raw ?? '';
    }
};
initValues();

const formatClock = (seconds: number): string => {
    const m = Math.floor(seconds / 60);
    const s = seconds % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
};

const saveAnswer = (question: QuestionRow, value: string | null) => {
    if (!inProgress.value || submitting.value) return;
    saving[question.id] = true;
    router.post(
        `/tes/${props.attempt.id}/jawaban`,
        { question_id: question.id, answer: value },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                errors.value = {};
            },
            onError: (err) => {
                errors.value = err as Record<string, string>;
            },
            onFinish: () => {
                saving[question.id] = false;
            },
        },
    );
};

const onSingleChange = (q: QuestionRow, value: string) => {
    singleValue[q.id] = value;
    saveAnswer(q, value);
};

const onMultiChange = (q: QuestionRow, value: string, checked: boolean) => {
    const current = new Set(multiValue[q.id] ?? []);
    if (checked) current.add(value);
    else current.delete(value);
    const next = Array.from(current).sort();
    multiValue[q.id] = next;
    saveAnswer(q, next.length ? JSON.stringify(next) : null);
};

const onEssayBlur = (q: QuestionRow) => {
    const value = essayValue[q.id] ?? '';
    if (value === (answerFor(q.id)?.answer ?? '')) return;
    saveAnswer(q, value === '' ? null : value);
};

const finish = async (auto = false) => {
    if (submitting.value || !inProgress.value) return;
    if (
        !auto &&
        !(await confirmAction({
            title: 'Kumpulkan tes sekarang?',
            description: 'Jawaban tidak dapat diubah setelah dikumpulkan.',
            confirmLabel: 'Kumpulkan',
        }))
    )
        return;
    submitting.value = true;
    router.post(
        `/tes/${props.attempt.id}/kumpulkan`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
};

const tick = () => {
    if (!inProgress.value) return;
    if (remaining.value <= 0) {
        finish(true);
        return;
    }
    remaining.value -= 1;
    if (remaining.value <= 0) finish(true);
};

onMounted(() => {
    if (inProgress.value) timer = window.setInterval(tick, 1000);
});
onBeforeUnmount(() => {
    if (timer !== null) window.clearInterval(timer);
});

const isCorrect = (q: QuestionRow): boolean | null => {
    if (!props.assessment.show_explanations) return null;
    const ans = answerFor(q.id);
    if (!ans || ans.score === null) return null;
    return ans.score >= 100;
};

const correctLabels = (q: QuestionRow): string[] =>
    optionsOf(q).filter((o) => o.is_correct).map((o) => o.label);

const answeredCount = computed(
    () => props.questions.filter((q) => {
        const raw = answerFor(q.id)?.answer;
        return raw !== null && raw !== undefined && raw !== '';
    }).length,
);
</script>

<template>
    <Head :title="assessment.title" />
    <div class="space-y-3">
        <PageHeader :title="assessment.title" :description="`Percobaan ke-${attempt.attempt_number}`" :icon="ClipboardCheck">
            <Link
                v-if="!inProgress"
                href="/kegiatan-saya"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
            <template v-if="inProgress">
                <span class="inline-flex items-center gap-1.5 rounded-pill bg-tag-blue-bg px-3 py-1 text-tag text-tag-blue-text tabular-nums">
                    <ListChecks class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                    Terjawab {{ answeredCount }}/{{ questions.length }}
                </span>
                <span
                    class="inline-flex items-center gap-1.5 rounded-pill px-3 py-1 text-body font-bold tabular-nums"
                    :class="remaining <= 60 ? 'bg-tag-red-bg text-danger' : 'bg-tag-amber-bg text-tag-amber-text'"
                >
                    <Clock class="size-4" stroke-width="1.75" aria-hidden="true" />
                    {{ formatClock(remaining) }}
                </span>
            </template>
            <StatusPill v-else :status="attempt.status" />
        </PageHeader>

        <p v-if="errors.timer" class="rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-small text-tag-amber-text">
            {{ errors.timer }}
        </p>

        <div class="space-y-3">
            <article v-for="q in questions" :key="q.id" class="item-surface p-4 sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <p class="font-semibold text-ink">{{ q.position }}. {{ q.prompt }}</p>
                    <span class="shrink-0 text-tag text-ink-muted tabular-nums">Bobot {{ q.weight }}</span>
                </div>

                <div v-if="q.type === 'essay'" class="mt-3">
                    <textarea
                        v-model="essayValue[q.id]"
                        rows="4"
                        :disabled="!inProgress"
                        maxlength="10000"
                        placeholder="Tulis jawaban uraian Anda..."
                        class="w-full rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink outline-none transition-[border-color,box-shadow] focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 disabled:cursor-not-allowed disabled:bg-surface-soft disabled:opacity-60"
                        @blur="onEssayBlur(q)"
                    />
                </div>

                <div v-else-if="q.type === 'multiple_choice' && q.allow_multiple" class="mt-3 grid gap-2">
                    <label
                        v-for="opt in optionsOf(q)"
                        :key="opt.value"
                        class="flex cursor-pointer items-center gap-2 rounded-input border px-3 py-2 text-body transition-colors"
                        :class="(multiValue[q.id] ?? []).includes(opt.value) ? 'border-primary bg-tag-blue-bg' : 'border-border bg-surface hover:bg-surface-soft'"
                    >
                        <input
                            type="checkbox"
                            class="size-4 accent-primary"
                            :disabled="!inProgress"
                            :checked="(multiValue[q.id] ?? []).includes(opt.value)"
                            @change="onMultiChange(q, opt.value, ($event.target as HTMLInputElement).checked)"
                        />
                        <span class="text-ink">{{ opt.label }}</span>
                    </label>
                </div>

                <div v-else class="mt-3 grid gap-2" :class="q.type === 'scale' ? 'grid-cols-5' : ''">
                    <label
                        v-for="opt in optionsOf(q)"
                        :key="opt.value"
                        class="flex cursor-pointer items-center gap-2 rounded-input border px-3 py-2 text-body transition-colors"
                        :class="singleValue[q.id] === opt.value ? 'border-primary bg-tag-blue-bg' : 'border-border bg-surface hover:bg-surface-soft'"
                    >
                        <input
                            type="radio"
                            class="size-4 accent-primary"
                            :name="`q-${q.id}`"
                            :value="opt.value"
                            :disabled="!inProgress"
                            :checked="singleValue[q.id] === opt.value"
                            @change="onSingleChange(q, opt.value)"
                        />
                        <span class="text-ink">{{ opt.label }}</span>
                    </label>
                </div>

                <p v-if="saving[q.id]" class="mt-2 text-tag text-ink-muted">Menyimpan jawaban...</p>

                <div v-if="!inProgress && isCorrect(q) !== null" class="soft-inner mt-3 p-3 text-small">
                    <p v-if="isCorrect(q)" class="font-semibold text-success">✓ Jawaban benar (skor {{ answerFor(q.id)?.score }})</p>
                    <p v-else class="font-semibold text-danger">
                        ✗ Jawaban belum tepat (skor {{ answerFor(q.id)?.score ?? 0 }})
                        <template v-if="correctLabels(q).length"> — Jawaban benar: {{ correctLabels(q).join(', ') }}</template>
                    </p>
                    <div v-for="opt in optionsOf(q).filter((o) => o.explanation)" :key="opt.id" class="mt-1 text-ink-muted">
                        <b>{{ opt.label }}:</b> {{ opt.explanation }}
                    </div>
                </div>
            </article>
        </div>

        <div v-if="inProgress" class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-small text-ink-muted">Jawaban tersimpan otomatis saat diubah. Jangan menutup halaman sebelum mengumpulkan.</p>
            <Button type="button" :disabled="submitting" @click="finish(false)">
                <Send class="size-4" stroke-width="1.75" aria-hidden="true" />
                {{ submitting ? 'Mengumpulkan...' : 'Kumpulkan Tes' }}
            </Button>
        </div>

        <div v-else class="soft-inner p-4">
            <p class="text-body font-semibold text-ink">
                Tes telah dikumpulkan{{ attempt.auto_submitted ? ' otomatis (waktu habis)' : '' }}.
                Nilai: {{ attempt.score ?? 'menunggu penilaian' }}
            </p>
            <div class="mt-3 flex flex-wrap gap-2">
                <Link
                    :href="`/kegiatan/${assessment.activity_id}/nilai`"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-button bg-primary px-4 text-small font-semibold text-primary-foreground shadow-item transition hover:bg-primary-dark md:min-h-10"
                >
                    <ChartColumn class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Lihat Nilai Saya
                </Link>
                <Link
                    :href="`/tes/${assessment.id}`"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
                >
                    <ClipboardCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Halaman Tes
                </Link>
            </div>
        </div>
    </div>
</template>
