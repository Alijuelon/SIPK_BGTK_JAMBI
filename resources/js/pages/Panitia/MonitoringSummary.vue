<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ChartColumn,
    CircleCheck,
    CircleDashed,
    ClipboardCheck,
    MessageSquareText,
    Users,
    WalletCards,
} from '@lucide/vue';
import { computed } from 'vue';
import BarChart from '@/components/BarChart.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Panel from '@/components/Panel.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatDate } from '@/lib/date';

const props = defineProps<{
    activity: { id: number; title: string; status: string; quota: number };
    participants: {
        quota: number;
        applicants: number;
        verified: number;
        accepted: number;
        waitlisted: number;
    };
    attendance: {
        date: string;
        enrolled: number;
        validated: number;
        pending: number;
        percentage: number;
    }[];
    spj: {
        documents_total: number;
        documents_verified: number;
        claims_total: number;
        claims_paid: number;
        steps: { label: string; done: boolean }[];
    };
    surveys: {
        id: number;
        title: string;
        responses: number;
        average: number | null;
    }[];
    embedded?: boolean;
}>();

const participantChart = computed(() => ({
    labels: ['Kuota', 'Pendaftar', 'Lolos verifikasi', 'Diterima', 'Cadangan'],
    values: [
        props.participants.quota,
        props.participants.applicants,
        props.participants.verified,
        props.participants.accepted,
        props.participants.waitlisted,
    ],
}));
const stepsDone = computed(
    () => props.spj.steps.filter((step) => step.done).length,
);
</script>

<template>
    <div class="grid gap-3 lg:grid-cols-2">
        <Panel>
            <section class="card-surface">
                <CardHeader
                    title="Kuota, pendaftar, dan diterima"
                    :subtitle="`${participants.accepted} dari ${participants.quota} kursi terisi.`"
                    :icon="Users"
                />
                <BarChart
                    title="Jumlah orang"
                    :labels="participantChart.labels"
                    :values="participantChart.values"
                />
            </section>
        </Panel>

        <Panel>
            <section class="card-surface">
                <CardHeader
                    title="Kehadiran harian"
                    subtitle="Presensi tervalidasi pada sesi yang sudah dimulai."
                    :icon="ClipboardCheck"
                />
                <EmptyState
                    v-if="!attendance.length"
                    bare
                    title="Belum ada sesi berjalan"
                    description="Persentase kehadiran muncul setelah sesi pertama dimulai."
                    :icon="ClipboardCheck"
                />
                <ul v-else class="grid gap-4">
                    <li v-for="day in attendance" :key="day.date">
                        <ProgressBar
                            :label="formatDate(day.date)"
                            :value="day.percentage"
                            :caption="`${day.percentage}% (${day.validated}/${day.enrolled})`"
                        />
                        <p
                            v-if="day.pending"
                            class="text-small mt-1 text-ink-muted"
                        >
                            {{ day.pending }} presensi menunggu validasi Anggota
                        </p>
                    </li>
                </ul>
            </section>
        </Panel>

        <Panel>
            <section class="card-surface">
                <CardHeader
                    title="Progres SPJ"
                    :subtitle="`${stepsDone} dari ${spj.steps.length} tahap selesai.`"
                    :icon="WalletCards"
                />
                <ol class="grid gap-2">
                    <li
                        v-for="step in spj.steps"
                        :key="step.label"
                        class="text-body flex items-center gap-2 text-ink"
                    >
                        <component
                            :is="step.done ? CircleCheck : CircleDashed"
                            class="size-4 shrink-0"
                            stroke-width="1.75"
                            aria-hidden="true"
                        />
                        <span>{{ step.label }}</span>
                        <span class="text-small ml-auto text-ink-secondary">{{
                            step.done ? 'Selesai' : 'Belum'
                        }}</span>
                    </li>
                </ol>
                <div class="mt-4 grid gap-4 border-t border-border pt-4">
                    <ProgressBar
                        label="Berkas peserta diverifikasi"
                        :value="spj.documents_verified"
                        :max="spj.documents_total"
                        :caption="`${spj.documents_verified}/${spj.documents_total}`"
                    />
                    <ProgressBar
                        label="Klaim dibayar"
                        :value="spj.claims_paid"
                        :max="spj.claims_total"
                        :caption="`${spj.claims_paid}/${spj.claims_total}`"
                    />
                </div>
            </section>
        </Panel>

        <Panel>
            <section class="card-surface">
                <CardHeader
                    title="Hasil survei"
                    subtitle="Tanggapan peserta bersifat anonim."
                    :icon="MessageSquareText"
                />
                <EmptyState
                    v-if="!surveys.length"
                    bare
                    title="Belum ada survei"
                    description="Survei evaluasi kegiatan akan tampil di sini."
                    :icon="MessageSquareText"
                />
                <ul v-else class="divide-y divide-border">
                    <li
                        v-for="survey in surveys"
                        :key="survey.id"
                        class="flex flex-wrap items-center justify-between gap-3 py-3"
                    >
                        <div class="min-w-0">
                            <p class="text-body font-semibold text-ink">
                                {{ survey.title }}
                            </p>
                            <p class="text-small text-ink-secondary">
                                {{ survey.responses }} responden<template
                                    v-if="survey.average !== null"
                                >
                                    · rata-rata skala
                                    {{ survey.average }}</template
                                >
                            </p>
                        </div>
                        <Link
                            :href="`/panitia/survei/${survey.id}/hasil`"
                            :class="
                                buttonVariants({
                                    variant: 'secondary',
                                    size: 'sm',
                                })
                            "
                        >
                            <ChartColumn
                                class="size-4"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Lihat hasil
                        </Link>
                    </li>
                </ul>
            </section>
        </Panel>
    </div>
</template>
