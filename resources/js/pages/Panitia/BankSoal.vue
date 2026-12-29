<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChartColumn,
    CircleCheck,
    ClipboardCheck,
    Clock,
    Copy,
    Eye,
    Hash,
    Layers3,
    ListChecks,
    MessageSquareText,
    NotebookPen,
    Pencil,
    Percent,
    Plus,
    Repeat,
    Save,
    Scale,
    Trash2,
    Type,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useActivityBack } from '@/lib/back';
import { confirmAction } from '@/lib/confirm';

const activityBack = useActivityBack();

type OptionRow = {
    id?: number;
    label: string;
    value?: string;
    is_correct?: boolean;
    explanation?: string | null;
};

type QuestionRow = {
    id: number;
    type: string;
    prompt: string;
    allow_multiple?: boolean;
    weight: number;
    position: number;
    options?: string[] | string | null;
    is_locked: boolean;
    options_list?: OptionRow[];
};

type SettingRow = {
    max_attempts?: number;
    duration_minutes?: number;
    opens_at?: string | null;
    closes_at?: string | null;
    show_explanations?: boolean;
    auto_submit?: boolean;
};

type AssessmentRow = {
    id: number;
    type: string;
    title: string;
    opens_at: string;
    closes_at: string;
    duration_minutes: number;
    status: string;
    setting?: SettingRow | null;
    questions: QuestionRow[];
    questions_count?: number;
    attempts_count?: number;
};

type OptionDraft = { label: string; value: string; is_correct: boolean; explanation: string };

const props = defineProps<{
    activity: { id: number; title: string };
    canManage: boolean;
    assessments: AssessmentRow[];
    scoreSetting: { pre_test_weight: number; post_test_weight: number; task_weight: number };
    types: string[];
    statuses: string[];
    questionTypes: string[];
    embedded?: boolean;
}>();

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10 disabled:cursor-not-allowed disabled:bg-surface-soft disabled:opacity-60';

const typeLabels: Record<string, string> = {
    pre_test: 'Pre-Test',
    post_test: 'Post-Test',
    survey: 'Survei',
};
const statusLabels: Record<string, string> = {
    draft: 'Draf',
    published: 'Dipublikasikan',
    closed: 'Ditutup',
};
const questionTypeLabels: Record<string, string> = {
    multiple_choice: 'Pilihan Ganda',
    essay: 'Uraian',
    scale: 'Skala 1-5',
};

const statusTone = (status: string): 'green' | 'blue' | 'slate' => {
    if (status === 'published') return 'green';
    if (status === 'closed') return 'blue';
    return 'slate';
};

const pad = (n: number) => String(n).padStart(2, '0');
const toLocalInput = (value?: string | null): string => {
    if (!value) return '';
    if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) return value;
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value).slice(0, 16);
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};
const formatDateTime = (value?: string | null): string => {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value).slice(0, 16);
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const weightForm = reactive({
    pre_test_weight: Number(props.scoreSetting.pre_test_weight ?? 20),
    post_test_weight: Number(props.scoreSetting.post_test_weight ?? 40),
    task_weight: Number(props.scoreSetting.task_weight ?? 40),
});
const weightTotal = computed(
    () => Math.round((Number(weightForm.pre_test_weight) + Number(weightForm.post_test_weight) + Number(weightForm.task_weight)) * 100) / 100,
);
const saveWeights = () => {
    router.post(`/panitia/kegiatan/${props.activity.id}/bobot-nilai`, { ...weightForm }, { preserveScroll: true });
};

const selectedId = ref<number | null>(props.assessments[0]?.id ?? null);
const selectedAssessment = computed(() => props.assessments.find((a) => a.id === selectedId.value) ?? null);

const newAssessmentForm = () => ({
    assessment_id: null as number | null,
    type: 'pre_test',
    title: '',
    opens_at: toLocalInput(new Date(Date.now() - 3600_000).toISOString()),
    closes_at: toLocalInput(new Date(Date.now() + 86400_000).toISOString()),
    duration_minutes: 30,
    max_attempts: 1,
    show_explanations: true,
    auto_submit: true,
    status: 'draft',
});
const assessmentForm = reactive(newAssessmentForm());
const assessmentOpen = ref(false);
const assessmentBusy = ref(false);
const resetAssessmentForm = () => Object.assign(assessmentForm, newAssessmentForm());
const openAssessmentCreate = () => {
    resetAssessmentForm();
    assessmentOpen.value = true;
};

const editAssessment = (assessment: AssessmentRow) => {
    Object.assign(assessmentForm, {
        assessment_id: assessment.id,
        type: assessment.type,
        title: assessment.title,
        opens_at: toLocalInput(assessment.setting?.opens_at ?? assessment.opens_at),
        closes_at: toLocalInput(assessment.setting?.closes_at ?? assessment.closes_at),
        duration_minutes: Number(assessment.setting?.duration_minutes ?? assessment.duration_minutes ?? 30),
        max_attempts: Number(assessment.setting?.max_attempts ?? 1),
        show_explanations: Boolean(assessment.setting?.show_explanations),
        auto_submit: Boolean(assessment.setting?.auto_submit ?? true),
        status: assessment.status,
    });
    assessmentOpen.value = true;
};

const submitAssessment = () => {
    assessmentBusy.value = true;
    router.post(`/panitia/kegiatan/${props.activity.id}/bank-soal`, { ...assessmentForm }, {
        preserveScroll: true,
        onSuccess: () => {
            resetAssessmentForm();
            assessmentOpen.value = false;
        },
        onFinish: () => {
            assessmentBusy.value = false;
        },
    });
};

const blankOptions = (): OptionDraft[] => [
    { label: '', value: 'A', is_correct: false, explanation: '' },
    { label: '', value: 'B', is_correct: false, explanation: '' },
];

const newQuestionForm = (assessmentId: number | null) => ({
    assessment_id: assessmentId,
    question_id: null as number | null,
    type: 'multiple_choice',
    prompt: '',
    allow_multiple: false,
    weight: 10,
    position: 1,
    options: blankOptions(),
});
const questionForm = reactive(newQuestionForm(selectedId.value));
const questionOpen = ref(false);
const questionBusy = ref(false);

const selectAssessment = (assessment: AssessmentRow) => {
    selectedId.value = assessment.id;
    Object.assign(questionForm, newQuestionForm(assessment.id));
    questionForm.position = (assessment.questions?.length ?? 0) + 1;
};

const editQuestion = (question: QuestionRow) => {
    const options: OptionDraft[] = (question.options_list ?? []).map((opt) => ({
        label: opt.label,
        value: opt.value ?? '',
        is_correct: Boolean(opt.is_correct),
        explanation: opt.explanation ?? '',
    }));

    Object.assign(questionForm, {
        assessment_id: selectedId.value,
        question_id: question.id,
        type: question.type,
        prompt: question.prompt,
        allow_multiple: Boolean(question.allow_multiple),
        weight: Number(question.weight),
        position: Number(question.position),
        options: options.length ? options : blankOptions(),
    });
    questionOpen.value = true;
};

const openQuestionCreate = () => {
    resetQuestionForm();
    questionOpen.value = true;
};

const resetQuestionForm = () => {
    const assessment = selectedAssessment.value;
    Object.assign(questionForm, newQuestionForm(assessment?.id ?? selectedId.value));
    questionForm.position = (assessment?.questions?.length ?? 0) + 1;
};

const addOption = () => {
    const nextIndex = questionForm.options.length;
    questionForm.options.push({ label: '', value: String.fromCharCode(65 + nextIndex), is_correct: false, explanation: '' });
};
const removeOption = (index: number) => {
    if (questionForm.options.length <= 2) return;
    questionForm.options.splice(index, 1);
};

const submitQuestion = () => {
    questionBusy.value = true;
    const payload = {
        type: questionForm.type,
        prompt: questionForm.prompt,
        allow_multiple: questionForm.allow_multiple,
        weight: questionForm.weight,
        position: questionForm.position,
        options: questionForm.type === 'multiple_choice' ? questionForm.options.map((o) => ({ ...o })) : [],
    };

    if (questionForm.question_id) {
        router.patch(`/panitia/soal/${questionForm.question_id}`, payload, {
            preserveScroll: true,
            onSuccess: () => {
                resetQuestionForm();
                questionOpen.value = false;
            },
            onFinish: () => {
                questionBusy.value = false;
            },
        });
    } else if (questionForm.assessment_id) {
        router.post(`/panitia/assessment/${questionForm.assessment_id}/soal`, payload, {
            preserveScroll: true,
            onSuccess: () => {
                resetQuestionForm();
                questionOpen.value = false;
            },
            onFinish: () => {
                questionBusy.value = false;
            },
        });
    } else {
        questionBusy.value = false;
    }
};

const duplicateQuestion = (question: QuestionRow) => {
    router.post(`/panitia/soal/${question.id}/duplikat`, {}, { preserveScroll: true });
};

const deleteQuestion = async (question: QuestionRow) => {
    if (
        !(await confirmAction({
            title: 'Hapus soal?',
            description: 'Soal ini akan dihapus permanen.',
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/panitia/soal/${question.id}`, { preserveScroll: true });
};

const questionOptions = (question: QuestionRow): string[] => {
    if (question.options_list?.length) return question.options_list.map((o) => o.label);
    if (Array.isArray(question.options)) return question.options.map(String);
    if (question.type === 'scale') return ['1', '2', '3', '4', '5'];
    return [];
};

const isSurveyAssessment = computed(() => selectedAssessment.value?.type === 'survey');
</script>

<template>
    <Head v-if="!embedded" title="Bank Soal & Tes" />
    <div>
        <PageHeader
            :back-href="embedded ? undefined : activityBack(activity.id, 'bank-soal')" back-label="Kembali ke daftar kegiatan" title="Bank Soal, Tes & Survei" :icon="ListChecks" :description="activity.title">
            <template v-if="!embedded">
                <Link
                    :href="`/panitia/kegiatan/${activity.id}/pembelajaran`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <Layers3 class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Kelas & Sesi
                </Link>
                <Link
                    :href="`/panitia/kegiatan/${activity.id}/tugas`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <NotebookPen class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Tugas
                </Link>
                <Link
                    :href="`/panitia/kegiatan/${activity.id}/penilaian`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <ClipboardCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Penilaian
                </Link>
                <Link
                    :href="`/panitia/kegiatan/${activity.id}/rekap-nilai`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <ChartColumn class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Rekap Nilai
                </Link>
            </template>
            <Button v-if="canManage" type="button" size="sm" @click="openAssessmentCreate">
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Buat Tes / Survei
            </Button>
        </PageHeader>

        <Panel v-if="canManage" class="mb-4">
            <div class="card-surface">
                <CardHeader title="Bobot Nilai Akhir" :icon="Percent" />
                <p class="text-body text-ink-muted">
                    Total bobot pre-test, post-test, dan tugas harus tepat 100%. Total saat ini:
                    <span class="font-semibold text-ink">{{ weightTotal }}%</span>.
                </p>
                <form class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="saveWeights">
                    <FormField label="Pre-Test (%)" for-id="weight-pre">
                        <Input
                            id="weight-pre"
                            v-model.number="weightForm.pre_test_weight"
                            type="number"
                            :icon="Percent"
                            min="0"
                            max="100"
                            step="0.01"
                        />
                    </FormField>
                    <FormField label="Post-Test (%)" for-id="weight-post">
                        <Input
                            id="weight-post"
                            v-model.number="weightForm.post_test_weight"
                            type="number"
                            :icon="Percent"
                            min="0"
                            max="100"
                            step="0.01"
                        />
                    </FormField>
                    <FormField label="Tugas (%)" for-id="weight-task">
                        <Input
                            id="weight-task"
                            v-model.number="weightForm.task_weight"
                            type="number"
                            :icon="Percent"
                            min="0"
                            max="100"
                            step="0.01"
                        />
                    </FormField>
                    <div class="flex items-end">
                        <Button
                            type="submit"
                            class="w-full"
                            :disabled="Math.abs(weightTotal - 100) > 0.01"
                        >
                            <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Simpan Bobot
                        </Button>
                    </div>
                </form>
            </div>
        </Panel>

        <div>
            <section class="space-y-3">
                <EmptyState
                    v-if="!assessments.length"
                    title="Belum ada tes atau survei"
                    description="Buat pre-test, post-test, atau survei pertama untuk kegiatan ini."
                    :icon="ClipboardCheck"
                />

                <Panel
                    v-for="assessment in assessments"
                    :key="assessment.id"
                    :class="assessment.id === selectedId ? 'ring-2 ring-primary/35' : ''"
                >
                    <div class="card-surface">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <button
                                type="button"
                                class="min-w-0 flex-1 text-left"
                                @click="selectAssessment(assessment)"
                            >
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-card-title text-ink">
                                        {{ assessment.title }}
                                    </p>
                                    <StatusPill
                                        :label="statusLabels[assessment.status] ?? assessment.status"
                                        :tone="statusTone(assessment.status)"
                                    />
                                </div>
                                <p class="mt-1 text-small text-ink-muted">
                                    {{ typeLabels[assessment.type] ?? assessment.type }} ·
                                    {{ formatDateTime(assessment.setting?.opens_at ?? assessment.opens_at) }}
                                    s.d.
                                    {{ formatDateTime(assessment.setting?.closes_at ?? assessment.closes_at) }}
                                </p>
                                <p class="mt-1 text-small text-ink-muted">
                                    {{ assessment.questions_count ?? assessment.questions.length }} soal
                                    · {{ assessment.duration_minutes }} menit · maks
                                    {{ assessment.setting?.max_attempts ?? 1 }} percobaan ·
                                    {{ assessment.attempts_count ?? 0 }} percobaan peserta
                                </p>
                            </button>
                            <div class="flex flex-wrap gap-1.5">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    @click="selectAssessment(assessment)"
                                >
                                    <ListChecks class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Lihat Soal
                                </Button>
                                <Link
                                    v-if="assessment.type === 'survey'"
                                    :href="`/panitia/survei/${assessment.id}/hasil`"
                                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                >
                                    <ChartColumn class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Hasil Survei
                                </Link>
                                <Link
                                    v-if="canManage"
                                    :href="`/panitia/assessment/${assessment.id}/preview`"
                                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                >
                                    <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Pratinjau
                                </Link>
                                <Button
                                    v-if="canManage"
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    @click="editAssessment(assessment)"
                                >
                                    <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Ubah
                                </Button>
                            </div>
                        </div>

                        <div
                            v-if="assessment.id === selectedId"
                            class="mt-4 border-t border-border pt-4"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="flex items-center gap-1.5 text-table-head text-ink-secondary">
                                    <ListChecks class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                    Daftar Soal
                                </p>
                                <Button v-if="canManage" type="button" size="sm" @click="openQuestionCreate">
                                    <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Tambah Soal
                                </Button>
                            </div>
                            <p
                                v-if="!assessment.questions.length"
                                class="mt-2 text-body text-ink-muted"
                            >
                                Belum ada soal.
                            </p>
                            <div v-else class="mt-2 space-y-2">
                                <div
                                    v-for="question in assessment.questions"
                                    :key="question.id"
                                    class="item-surface p-3"
                                >
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-body font-semibold text-ink">
                                                {{ question.position }}. {{ question.prompt }}
                                            </p>
                                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                                <span class="text-small text-ink-muted">
                                                    {{ questionTypeLabels[question.type] ?? question.type }}
                                                    · bobot {{ question.weight }}
                                                    <template v-if="question.allow_multiple">
                                                        · jawaban ganda
                                                    </template>
                                                </span>
                                                <StatusPill
                                                    v-if="question.is_locked"
                                                    label="Terkunci"
                                                    tone="amber"
                                                />
                                            </div>
                                            <div class="mt-2 space-y-1">
                                                <div
                                                    v-for="(opt, idx) in question.options_list ?? []"
                                                    :key="opt.id ?? idx"
                                                    class="rounded-input bg-surface-soft px-2.5 py-1.5 text-small text-ink"
                                                >
                                                    <span
                                                        v-if="assessment.type !== 'survey' && opt.is_correct"
                                                        class="mr-1 font-semibold text-success"
                                                        >✓</span
                                                    >
                                                    {{ opt.label }}
                                                    <span
                                                        v-if="opt.explanation"
                                                        class="ml-1 text-ink-muted"
                                                    >
                                                        — {{ opt.explanation }}
                                                    </span>
                                                </div>
                                                <div
                                                    v-if="!question.options_list?.length && question.type !== 'essay'"
                                                    class="flex flex-wrap gap-1 text-small text-ink-muted"
                                                >
                                                    <span
                                                        v-for="opt in questionOptions(question)"
                                                        :key="opt"
                                                        class="rounded-pill border border-border px-2 py-0.5"
                                                    >
                                                        {{ opt }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                        <div
                                            v-if="canManage && !question.is_locked"
                                            class="flex flex-wrap gap-1.5"
                                        >
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                size="sm"
                                                @click="editQuestion(question)"
                                            >
                                                <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                                Ubah
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                size="sm"
                                                @click="duplicateQuestion(question)"
                                            >
                                                <Copy class="size-4" stroke-width="1.75" aria-hidden="true" />
                                                Duplikat
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="destructive"
                                                size="sm"
                                                @click="deleteQuestion(question)"
                                            >
                                                <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                                Hapus
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p class="mt-2 text-small text-ink-muted">
                                Soal terkunci otomatis setelah ada peserta yang menjawab dan
                                tidak dapat diubah atau dihapus.
                            </p>
                        </div>
                    </div>
                </Panel>
            </section>


        </div>
        <FormModal
            :open="assessmentOpen"
            :title="assessmentForm.assessment_id ? 'Ubah Tes / Survei' : 'Buat Tes / Survei Baru'"
            description="Atur jenis, jadwal, durasi, dan status tes atau survei."
            form-id="assessment-form"
            size="lg"
            :processing="assessmentBusy"
            :submit-label="assessmentForm.assessment_id ? 'Simpan Perubahan' : 'Simpan Tes / Survei'"
            @update:open="(open) => { assessmentOpen = open; if (!open) resetAssessmentForm(); }"
        >
            <form id="assessment-form" class="grid gap-3 sm:grid-cols-2" @submit.prevent="submitAssessment">
            <FormField label="Jenis" for-id="assessment-type">
                <InputIcon :icon="ClipboardCheck">
                    <select
                        id="assessment-type"
                        v-model="assessmentForm.type"
                        :class="selectClass"
                    >
                        <option v-for="t in types" :key="t" :value="t">
                            {{ typeLabels[t] ?? t }}
                        </option>
                    </select>
                </InputIcon>
            </FormField>
            <FormField label="Status" for-id="assessment-status">
                <InputIcon :icon="CircleCheck">
                    <select
                        id="assessment-status"
                        v-model="assessmentForm.status"
                        :class="selectClass"
                    >
                        <option v-for="s in statuses" :key="s" :value="s">
                            {{ statusLabels[s] ?? s }}
                        </option>
                    </select>
                </InputIcon>
            </FormField>
            <FormField
                label="Judul"
                for-id="assessment-title"
                class="sm:col-span-2"
            >
                <Input
                    id="assessment-title"
                    v-model="assessmentForm.title"
                    :icon="Type"
                    required
                    maxlength="200"
                    type="text"
                />
            </FormField>
            <FormField label="Dibuka" for-id="assessment-opens">
                <Input
                    id="assessment-opens"
                    v-model="assessmentForm.opens_at"
                    :icon="CalendarDays"
                    required
                    type="datetime-local"
                />
            </FormField>
            <FormField label="Ditutup" for-id="assessment-closes">
                <Input
                    id="assessment-closes"
                    v-model="assessmentForm.closes_at"
                    :icon="CalendarDays"
                    required
                    type="datetime-local"
                />
            </FormField>
            <FormField label="Durasi (menit)" for-id="assessment-duration">
                <Input
                    id="assessment-duration"
                    v-model.number="assessmentForm.duration_minutes"
                    :icon="Clock"
                    required
                    min="1"
                    max="360"
                    type="number"
                />
            </FormField>
            <FormField label="Maks. percobaan" for-id="assessment-attempts">
                <Input
                    id="assessment-attempts"
                    v-model.number="assessmentForm.max_attempts"
                    :icon="Repeat"
                    required
                    min="1"
                    max="10"
                    type="number"
                />
            </FormField>
            <label
                class="flex min-h-11 cursor-pointer items-center gap-2 text-body text-ink-secondary"
            >
                <Checkbox
                    v-model="assessmentForm.show_explanations"
                    aria-label="Tampilkan pembahasan setelah dikumpulkan"
                />
                Tampilkan pembahasan setelah dikumpulkan
            </label>
            <label
                class="flex min-h-11 cursor-pointer items-center gap-2 text-body text-ink-secondary"
            >
                <Checkbox
                    v-model="assessmentForm.auto_submit"
                    aria-label="Kumpulkan otomatis saat waktu habis"
                />
                Kumpulkan otomatis saat waktu habis
            </label>
            </form>
        </FormModal>

        <FormModal
            :open="questionOpen"
            :title="questionForm.question_id ? 'Ubah Soal' : 'Tambah Soal'"
            :description="selectedAssessment ? selectedAssessment.title : 'Pilih tes/survei terlebih dahulu'"
            form-id="question-form"
            size="lg"
            :processing="questionBusy"
            :submit-label="questionForm.question_id ? 'Simpan Soal' : 'Tambah Soal'"
            @update:open="questionOpen = $event"
        >
            <form v-if="selectedAssessment" id="question-form" class="grid gap-3" @submit.prevent="submitQuestion">
                <FormField label="Tipe Soal" for-id="question-type">
                    <InputIcon :icon="ListChecks">
                        <select
                            id="question-type"
                            v-model="questionForm.type"
                            :disabled="Boolean(questionForm.question_id)"
                            :class="selectClass"
                        >
                            <option
                                v-for="qt in questionTypes"
                                :key="qt"
                                :value="qt"
                            >
                                {{ questionTypeLabels[qt] ?? qt }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Pertanyaan" for-id="question-prompt">
                    <Textarea
                        id="question-prompt"
                        v-model="questionForm.prompt"
                        required
                        rows="3"
                        maxlength="5000"
                    />
                </FormField>
                <div class="grid grid-cols-2 gap-2">
                    <FormField label="Bobot" for-id="question-weight">
                        <Input
                            id="question-weight"
                            v-model.number="questionForm.weight"
                            :icon="Scale"
                            required
                            min="0.1"
                            max="100"
                            step="0.1"
                            type="number"
                        />
                    </FormField>
                    <FormField label="Urutan" for-id="question-position">
                        <Input
                            id="question-position"
                            v-model.number="questionForm.position"
                            :icon="Hash"
                            required
                            min="1"
                            type="number"
                        />
                    </FormField>
                </div>
                <label
                    v-if="questionForm.type === 'multiple_choice'"
                    class="flex min-h-11 cursor-pointer items-center gap-2 text-body text-ink-secondary"
                >
                    <Checkbox
                        v-model="questionForm.allow_multiple"
                        aria-label="Izinkan jawaban lebih dari satu"
                    />
                    Izinkan jawaban lebih dari satu
                </label>

                <div
                    v-if="questionForm.type === 'multiple_choice'"
                    class="space-y-2"
                >
                    <p class="text-body font-semibold text-ink">Opsi Jawaban</p>
                    <div
                        v-for="(opt, idx) in questionForm.options"
                        :key="idx"
                        class="rounded-input border border-border bg-surface-soft p-3"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="min-w-0 flex-1">
                                <Input
                                    v-model="opt.label"
                                    :icon="Type"
                                    required
                                    maxlength="500"
                                    type="text"
                                    placeholder="Label opsi"
                                    :aria-label="`Label opsi ${idx + 1}`"
                                />
                            </div>
                            <div class="w-24 shrink-0">
                                <Input
                                    v-model="opt.value"
                                    :icon="Hash"
                                    type="text"
                                    placeholder="Nilai"
                                    :aria-label="`Nilai opsi ${idx + 1}`"
                                    class="w-full"
                                />
                            </div>
                            <label
                                v-if="!isSurveyAssessment"
                                class="flex min-h-11 cursor-pointer items-center gap-1.5 text-small text-ink-secondary"
                            >
                                <Checkbox
                                    v-model="opt.is_correct"
                                    :aria-label="`Opsi ${idx + 1} benar`"
                                />
                                Benar
                            </label>
                            <Button
                                type="button"
                                variant="destructive"
                                size="sm"
                                aria-label="Hapus opsi"
                                @click="removeOption(idx)"
                            >
                                ×
                            </Button>
                        </div>
                        <Input
                            v-model="opt.explanation"
                            :icon="MessageSquareText"
                            type="text"
                            placeholder="Pembahasan (opsional)"
                            :aria-label="`Pembahasan opsi ${idx + 1}`"
                            class="mt-2"
                        />
                    </div>
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="addOption"
                    >
                        + Tambah Opsi
                    </Button>
                </div>

                <p
                    v-if="questionForm.type === 'scale'"
                    class="text-small text-ink-muted"
                >
                    Soal skala memakai pilihan 1 sampai 5.
                </p>
                <p
                    v-if="questionForm.type === 'essay'"
                    class="text-small text-ink-muted"
                >
                    Soal uraian dinilai manual oleh fasilitator.
                </p>


            </form>
            <p v-else class="text-body text-ink-muted">
                Pilih salah satu tes/survei di daftar untuk menambahkan soal.
            </p>
        </FormModal>
    </div>
</template>
