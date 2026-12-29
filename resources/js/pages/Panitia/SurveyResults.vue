<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ListChecks, MessageSquareText, Star, Users } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';
import TagChip from '@/components/TagChip.vue';
import { buttonVariants } from '@/components/ui/button';

type QuestionResult = {
    id: number;
    type: string;
    prompt: string;
    response_count: number;
    average_scale: number | null;
    scale_distribution: Record<string, number>;
    answer_distribution: Record<string, number>;
    comments: string[];
};

defineProps<{
    assessment: { id: number; activity_id: number; title: string };
    respondentCount: number;
    questions: QuestionResult[];
}>();

const typeLabels: Record<string, string> = {
    multiple_choice: 'Pilihan Ganda',
    essay: 'Uraian',
    scale: 'Skala 1-5',
};

const distributionEntries = (distribution: Record<string, number>): { value: number; count: number }[] =>
    [1, 2, 3, 4, 5].map((value) => ({ value, count: Number(distribution?.[String(value)] ?? 0) }));

const answerEntries = (distribution: Record<string, number>): { label: string; count: number }[] =>
    Object.entries(distribution ?? {}).map(([label, count]) => ({ label, count: Number(count) }));

const maxCount = (distribution: Record<string, number>): number => {
    const counts = Object.values(distribution ?? {}).map((c) => Number(c));
    return Math.max(1, ...counts);
};
</script>

<template>
    <Head title="Hasil Survei" />
    <div>
        <PageHeader title="Hasil Survei" :icon="MessageSquareText" :description="assessment.title">
            <Link
                :href="`/panitia/kegiatan/${assessment.activity_id}/bank-soal`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali ke Bank Soal
            </Link>
        </PageHeader>

        <section class="mb-3 grid gap-3 sm:grid-cols-3">
            <StatCard
                label="Total Responden"
                :value="respondentCount"
                detail="Tanggapan anonim"
                :icon="Users"
            />
            <StatCard
                label="Jumlah Pertanyaan"
                :value="questions.length"
                detail="Skala, pilihan, dan uraian"
                :icon="ListChecks"
            />
            <StatCard
                label="Rata-rata Skor"
                :icon="Star"
                :value="
                    questions.filter((q) => q.average_scale !== null).length
                        ? Math.round(
                              (questions
                                  .filter((q) => q.average_scale !== null)
                                  .reduce((sum, q) => sum + Number(q.average_scale), 0) /
                                  questions.filter((q) => q.average_scale !== null).length) *
                                  100,
                          ) / 100
                        : '-'
                "
                detail="Skala 1-5"
            />
        </section>

        <EmptyState
            v-if="!respondentCount"
            :icon="MessageSquareText"
            title="Belum ada tanggapan"
            description="Hasil survei akan tampil setelah peserta mengirimkan jawaban."
        />

        <div v-else class="space-y-3">
            <Panel v-for="(question, index) in questions" :key="question.id">
                <div class="card-surface">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="flex items-start gap-1.5 text-body font-bold text-ink">
                                <MessageSquareText class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                <span>{{ index + 1 }}. {{ question.prompt }}</span>
                            </p>
                            <p class="mt-1 text-small text-ink-muted">
                                {{ typeLabels[question.type] ?? question.type }} ·
                                {{ question.response_count }} tanggapan
                            </p>
                        </div>
                        <TagChip
                            v-if="question.average_scale !== null"
                            tone="blue"
                        >
                            Rata-rata {{ question.average_scale }}
                        </TagChip>
                    </div>

                    <div v-if="question.type === 'scale'" class="mt-4 space-y-2">
                        <div
                            v-for="row in distributionEntries(question.scale_distribution)"
                            :key="row.value"
                            class="flex items-center gap-2 text-small"
                        >
                            <span class="w-6 font-semibold tabular-nums text-ink">
                                {{ row.value }}
                            </span>
                            <div
                                class="h-2.5 min-w-0 flex-1 overflow-hidden rounded-pill bg-chart-inactive"
                            >
                                <div
                                    class="h-full rounded-pill bg-chart-active"
                                    :style="{
                                        width: `${Math.round(
                                            (row.count /
                                                maxCount(question.scale_distribution)) *
                                                100,
                                        )}%`,
                                    }"
                                />
                            </div>
                            <span class="w-8 text-right tabular-nums text-ink-muted">
                                {{ row.count }}
                            </span>
                        </div>
                    </div>

                    <div
                        v-else-if="answerEntries(question.answer_distribution).length"
                        class="mt-3 space-y-1.5"
                    >
                        <div
                            v-for="row in answerEntries(question.answer_distribution)"
                            :key="row.label"
                            class="flex items-center justify-between gap-2 rounded-input bg-surface-soft px-3 py-2 text-small"
                        >
                            <span class="min-w-0 text-ink">{{ row.label }}</span>
                            <span class="font-semibold tabular-nums text-ink-muted">
                                {{ row.count }}
                            </span>
                        </div>
                    </div>

                    <div v-if="question.comments.length" class="mt-4 space-y-2">
                        <p class="flex items-center gap-1.5 text-table-head text-ink-secondary">
                            <MessageSquareText class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                            Komentar &amp; Saran
                        </p>
                        <p
                            v-for="(comment, cIdx) in question.comments"
                            :key="cIdx"
                            class="rounded-input border border-border bg-surface-soft px-3 py-2 text-small text-ink"
                        >
                            {{ comment }}
                        </p>
                    </div>
                </div>
            </Panel>
        </div>
    </div>
</template>
