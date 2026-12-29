<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Eye, Info, ListChecks } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { buttonVariants } from '@/components/ui/button';

type OptionRow = { id: number; label: string; value: string };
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

defineProps<{
    assessment: {
        id: number;
        activity_id: number;
        type: string;
        title: string;
        duration_minutes: number;
        opens_at: string | null;
        closes_at: string | null;
    };
    questions: QuestionRow[];
}>();

const optionsOf = (q: QuestionRow): OptionRow[] => {
    if (q.options_list?.length) return q.options_list;
    if (q.type === 'scale') {
        return ['1', '2', '3', '4', '5'].map((v) => ({ id: Number(v), label: v, value: v }));
    }
    const legacy = Array.isArray(q.options) ? q.options : [];
    return legacy.map((label, idx) => ({ id: idx + 1, label: String(label), value: String(idx + 1) }));
};

const typeLabels: Record<string, string> = {
    multiple_choice: 'Pilihan Ganda',
    essay: 'Uraian',
    scale: 'Skala 1-5',
};
</script>

<template>
    <Head title="Pratinjau Tes" />
    <div>
        <PageHeader title="Pratinjau Tes" :description="assessment.title" :icon="Eye">
            <Link
                :href="`/panitia/kegiatan/${assessment.activity_id}/bank-soal`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali ke Bank Soal
            </Link>
        </PageHeader>

        <div class="mb-4 soft-inner flex items-start gap-2 p-4 text-body text-ink-secondary">
            <Info class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
            <span>
                Mode pratinjau menampilkan soal tanpa kunci jawaban. Durasi
                {{ assessment.duration_minutes }} menit · {{ questions.length }} soal.
            </span>
        </div>

        <EmptyState
            v-if="!questions.length"
            title="Belum ada soal"
            description="Tambahkan soal di Bank Soal untuk melihat pratinjau."
            :icon="ListChecks"
        />

        <Panel v-else>
            <div class="card-surface">
                <CardHeader title="Daftar Soal" :icon="ListChecks" />
                <div class="space-y-3">
                    <article
                        v-for="(q, index) in questions"
                        :key="q.id"
                        class="item-surface p-4 sm:p-5"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <p class="min-w-0 font-semibold text-ink">
                                {{ index + 1 }}. {{ q.prompt }}
                            </p>
                            <span
                                class="shrink-0 rounded-pill bg-surface-soft px-2.5 py-1 text-tag text-ink-secondary"
                            >
                                {{ typeLabels[q.type] ?? q.type }} · bobot {{ q.weight }}
                                <template v-if="q.allow_multiple">
                                    · jawaban ganda
                                </template>
                            </span>
                        </div>

                        <div
                            v-if="q.type === 'essay'"
                            class="mt-3 rounded-input border border-dashed border-input-border bg-surface-soft px-3 py-4 text-small text-ink-muted"
                        >
                            Kolom jawaban uraian peserta.
                        </div>
                        <div
                            v-else
                            class="mt-3 grid gap-2"
                            :class="q.type === 'scale' ? 'grid-cols-5' : 'sm:grid-cols-2'"
                        >
                            <div
                                v-for="opt in optionsOf(q)"
                                :key="opt.id"
                                class="rounded-input border border-border bg-surface-soft px-3 py-2 text-body text-ink"
                            >
                                {{ opt.label }}
                            </div>
                        </div>
                    </article>
                </div>
            </div>
        </Panel>
    </div>
</template>
