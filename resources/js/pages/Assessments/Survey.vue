<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, CircleCheck, MessageSquareText, Send, TriangleAlert } from '@lucide/vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type OptionRow = { id: number; label: string; value: string };
type QuestionRow = {
    id: number;
    type: string;
    prompt: string;
    options?: string[] | null;
    options_list?: OptionRow[];
};

const props = defineProps<{
    assessment: { id: number; activity_id: number; title: string; opens_at: string | null; closes_at: string | null };
    questions: QuestionRow[];
    completed: boolean;
    isOpen: boolean;
}>();

const scaleValue = reactive<Record<number, string>>({});
const answers = reactive<Record<number, string>>({});
const comments = reactive<Record<number, string>>({});
const submitting = ref(false);
const errors = ref<Record<string, string>>({});

const optionsOf = (q: QuestionRow): OptionRow[] => {
    if (q.options_list?.length) return q.options_list;
    const legacy = Array.isArray(q.options) ? q.options : [];
    return legacy.map((label, idx) => ({ id: idx + 1, label: String(label), value: String(idx + 1) }));
};

const formatDateTime = (value?: string | null): string => {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value).slice(0, 16);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const canSubmit = computed(() => props.isOpen && !props.completed && props.questions.length > 0);

const submit = () => {
    if (!canSubmit.value || submitting.value) return;

    const payload = props.questions
        .map((q) => {
            const row: Record<string, string | number | null> = { question_id: q.id };
            if (q.type === 'scale') row.scale_value = scaleValue[q.id] ? Number(scaleValue[q.id]) : null;
            else if (q.type === 'multiple_choice') row.answer = answers[q.id] || null;
            else row.answer = answers[q.id] || null;
            row.comment = comments[q.id]?.trim() ? comments[q.id].trim() : null;
            return row;
        })
        .filter((row) => row.scale_value !== null || (row.answer !== null && row.answer !== '') || row.comment !== null);

    if (!payload.length) {
        errors.value = { answers: 'Isi minimal satu pertanyaan sebelum mengirim survei.' };
        return;
    }

    submitting.value = true;
    router.post(`/survei/${props.assessment.id}`, { answers: payload }, {
        preserveScroll: true,
        onError: (err) => {
            errors.value = err as Record<string, string>;
        },
        onFinish: () => {
            submitting.value = false;
        },
    });
};
</script>

<template>
    <Head :title="assessment.title" />
    <div class="space-y-3">
        <PageHeader title="Survei" :description="assessment.title" :icon="MessageSquareText">
            <Link
                href="/kegiatan-saya"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>

        <Panel><div class="card-surface">
            <p class="flex items-start gap-2 text-small text-ink-muted">
                <CalendarDays class="mt-0.5 size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                <span>
                    Survei bersifat <b class="text-ink">anonim</b> dan hanya dapat diisi satu kali.
                    Jendela waktu: {{ formatDateTime(assessment.opens_at) }} s.d. {{ formatDateTime(assessment.closes_at) }}.
                </span>
            </p>
        </div></Panel>

        <div v-if="completed" class="flex items-center gap-2 rounded-inner border border-tag-green-bg bg-tag-green-bg px-4 py-3 text-body text-tag-green-text">
            <CircleCheck class="size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
            <span>Anda sudah mengisi survei ini. Terima kasih atas tanggapan Anda.</span>
        </div>
        <div v-else-if="!isOpen" class="flex items-center gap-2 rounded-inner border border-warning/30 bg-tag-amber-bg px-4 py-3 text-body text-tag-amber-text">
            <TriangleAlert class="size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
            <span>Survei sedang di luar jadwal pengisian.</span>
        </div>

        <p v-if="errors.answers" class="rounded-input border border-danger/30 bg-tag-red-bg px-3 py-2 text-small text-danger">
            {{ errors.answers }}
        </p>

        <form class="space-y-3" @submit.prevent="submit">
            <article v-for="(q, index) in questions" :key="q.id" class="item-surface p-4 sm:p-5">
                <p class="font-semibold text-ink">{{ index + 1 }}. {{ q.prompt }}</p>

                <div v-if="q.type === 'scale'" class="mt-3">
                    <div class="grid grid-cols-5 gap-2">
                        <label
                            v-for="n in 5"
                            :key="n"
                            class="flex cursor-pointer flex-col items-center gap-1 rounded-input border px-2 py-2 text-small transition-colors"
                            :class="scaleValue[q.id] === String(n) ? 'border-primary bg-tag-blue-bg text-primary' : 'border-border text-ink-muted hover:bg-surface-soft'"
                        >
                            <input
                                v-model="scaleValue[q.id]"
                                type="radio"
                                :name="`scale-${q.id}`"
                                :value="String(n)"
                                :disabled="!canSubmit"
                                class="sr-only"
                            />
                            <b class="text-body">{{ n }}</b>
                            <span>{{ n === 1 ? 'Sangat kurang' : n === 5 ? 'Sangat baik' : '' }}</span>
                        </label>
                    </div>
                </div>

                <div v-else-if="q.type === 'multiple_choice'" class="mt-3 grid gap-2">
                    <label
                        v-for="opt in optionsOf(q)"
                        :key="opt.value"
                        class="flex cursor-pointer items-center gap-2 rounded-input border px-3 py-2 text-body transition-colors"
                        :class="answers[q.id] === opt.value ? 'border-primary bg-tag-blue-bg' : 'border-border bg-surface hover:bg-surface-soft'"
                    >
                        <input
                            v-model="answers[q.id]"
                            type="radio"
                            class="size-4 accent-primary"
                            :name="`q-${q.id}`"
                            :value="opt.value"
                            :disabled="!canSubmit"
                        />
                        <span class="text-ink">{{ opt.label }}</span>
                    </label>
                </div>

                <textarea
                    v-else
                    v-model="answers[q.id]"
                    rows="3"
                    maxlength="500"
                    :disabled="!canSubmit"
                    placeholder="Tulis jawaban Anda..."
                    class="mt-3 w-full rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink outline-none transition-[border-color,box-shadow] focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 disabled:cursor-not-allowed disabled:bg-surface-soft disabled:opacity-60"
                />

                <FormField label="Komentar / saran (opsional)" :for-id="`comment-${q.id}`" class="mt-3">
                    <Input
                        :id="`comment-${q.id}`"
                        v-model="comments[q.id]"
                        type="text"
                        maxlength="2000"
                        :disabled="!canSubmit"
                        placeholder="Tambahkan komentar bila ada"
                        :icon="MessageSquareText"
                    />
                </FormField>
            </article>

            <div v-if="!completed" class="flex justify-end">
                <Button
                    type="submit"
                    :disabled="!canSubmit || submitting"
                >
                    <Send class="size-4" stroke-width="1.75" aria-hidden="true" />
                    {{ submitting ? 'Mengirim...' : 'Kirim Survei' }}
                </Button>
            </div>
        </form>
    </div>
</template>
