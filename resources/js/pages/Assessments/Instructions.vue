<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, CalendarDays, ClipboardCheck, Clock, History, ListChecks, RefreshCw } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';

type AttemptRow = {
    id: number;
    attempt_number: number;
    status: string;
    score: number | null;
    started_at: string | null;
    submitted_at: string | null;
    expires_at: string | null;
    auto_submitted: boolean;
};

const props = defineProps<{
    assessment: {
        id: number;
        activity_id: number;
        type: string;
        title: string;
        opens_at: string | null;
        closes_at: string | null;
        duration_minutes: number;
        max_attempts: number;
        question_count: number;
        is_open: boolean;
    };
    attempts: AttemptRow[];
    canStart: boolean;
}>();

const typeLabel = computed(() =>
    props.assessment.type === 'pre_test' ? 'Pre-Test' : props.assessment.type === 'post_test' ? 'Post-Test' : 'Tes',
);

const formatDateTime = (value?: string | null): string => {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value).slice(0, 16);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const inProgress = computed(() => props.attempts.find((a) => a.status === 'in_progress') ?? null);

const start = () => {
    if (!props.canStart) return;
    if (inProgress.value) {
        router.visit(`/tes/percobaan/${inProgress.value.id}`);
        return;
    }
    router.post(`/tes/${props.assessment.id}/mulai`);
};
</script>

<template>
    <Head :title="assessment.title" />
    <div class="space-y-3">
        <PageHeader :title="assessment.title" :description="typeLabel" :icon="ClipboardCheck">
            <Link
                href="/kegiatan-saya"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>

        <Panel><div class="card-surface">
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="soft-inner p-4">
                    <p class="inline-flex items-center gap-1.5 text-table-head text-ink-secondary">
                        <ListChecks class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Jumlah Soal
                    </p>
                    <p class="mt-1 text-card-title font-bold text-ink tabular-nums">{{ assessment.question_count }}</p>
                </div>
                <div class="soft-inner p-4">
                    <p class="inline-flex items-center gap-1.5 text-table-head text-ink-secondary">
                        <Clock class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Durasi
                    </p>
                    <p class="mt-1 text-card-title font-bold text-ink tabular-nums">{{ assessment.duration_minutes }} menit</p>
                </div>
                <div class="soft-inner p-4">
                    <p class="inline-flex items-center gap-1.5 text-table-head text-ink-secondary">
                        <CalendarDays class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Jendela Waktu
                    </p>
                    <p class="mt-1 text-small font-semibold text-ink tabular-nums">
                        {{ formatDateTime(assessment.opens_at) }} s.d. {{ formatDateTime(assessment.closes_at) }}
                    </p>
                </div>
                <div class="soft-inner p-4">
                    <p class="inline-flex items-center gap-1.5 text-table-head text-ink-secondary">
                        <RefreshCw class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Maks. Percobaan
                    </p>
                    <p class="mt-1 text-card-title font-bold text-ink tabular-nums">
                        {{ attempts.length }} / {{ assessment.max_attempts }}
                    </p>
                </div>
            </div>

            <ul class="mt-4 list-disc space-y-1 pl-5 text-small text-ink-secondary">
                <li>Tes hanya dapat dikerjakan pada jendela waktu di atas.</li>
                <li>Timer berjalan sejak tes dimulai dan jawaban tersimpan otomatis saat diubah.</li>
                <li>Jika waktu habis, tes dikumpulkan otomatis dan tidak dapat dilanjutkan.</li>
                <li>Soal terkunci setelah dijawab sehingga tidak dapat diubah oleh pengelola.</li>
            </ul>

            <div class="mt-5 flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    :disabled="!canStart"
                    @click="start"
                >
                    <ArrowRight class="size-4" stroke-width="1.75" aria-hidden="true" />
                    {{ inProgress ? 'Lanjutkan Percobaan' : 'Mulai Tes' }}
                </Button>
                <StatusPill v-if="!assessment.is_open" label="Di luar jadwal" tone="slate" />
                <span v-if="!assessment.is_open" class="text-small text-ink-muted">Tes sedang di luar jadwal.</span>
                <span v-else-if="!canStart" class="text-small text-ink-muted">Batas percobaan telah tercapai.</span>
            </div>
        </div></Panel>

        <section v-if="attempts.length">
            <h2 class="mb-2 flex items-center gap-2 text-card-title text-ink">
                <History class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Riwayat Percobaan
            </h2>
            <Panel><div class="card-surface">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[520px] text-table-cell text-left">
                        <thead class="text-table-head text-ink-secondary">
                            <tr class="border-b border-border">
                                <th class="px-4 py-2.5 text-right font-semibold">Ke</th>
                                <th class="px-4 py-2.5 font-semibold">Status</th>
                                <th class="px-4 py-2.5 text-right font-semibold">Nilai</th>
                                <th class="px-4 py-2.5 font-semibold">Dikumpulkan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="attempt in attempts" :key="attempt.id" class="border-b border-border last:border-0 hover:bg-surface-soft">
                                <td class="px-4 py-3 text-right font-semibold text-ink tabular-nums">{{ attempt.attempt_number }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <StatusPill :status="attempt.status" />
                                        <StatusPill v-if="attempt.auto_submitted" label="Otomatis" tone="amber" />
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-ink tabular-nums">{{ attempt.score ?? '-' }}</td>
                                <td class="px-4 py-3 text-small text-ink-secondary tabular-nums">{{ formatDateTime(attempt.submitted_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div></Panel>
        </section>
    </div>
</template>
