<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BadgeCheck,
    ChartColumn,
    CircleAlert,
    CircleX,
    ClipboardCheck,
    Download,
    GraduationCap,
    Hourglass,
    ListChecks,
    NotebookPen,
    QrCode,
    ShieldCheck,
} from '@lucide/vue';
import Panel from '@/components/Panel.vue';
import CertificateQr from '@/components/CertificateQr.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';

defineProps<{
    activity?: { id: number; title: string } | null;
    finalized?: boolean;
    result: {
        result: string;
        attendance_pct: number;
        pre_test_score: number | null;
        post_test_score: number | null;
        task_average: number | null;
        final_score: number | null;
        reason: string | null;
        override_reason: string | null;
        recommendation_reasons: string[] | null;
    } | null;
    tteDocument?: {
        id: number;
        document_number: string;
        verification_code: string;
        verification_url?: string;
        tte_status: string;
        render_status?: string;
        status_label: string;
    } | null;
}>();
</script>

<template>
    <Head title="Hasil Kelulusan" />
    <div>
        <PageHeader
            :title="activity ? `Hasil Kelulusan — ${activity.title}` : 'Hasil Kelulusan'"
            description="Ringkasan kehadiran, penilaian, keputusan akhir, dan status penerbitan sertifikat."
            :icon="GraduationCap"
        >
            <Link
                href="/kegiatan-saya"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali ke Kegiatan Saya
            </Link>
        </PageHeader>

        <EmptyState
            v-if="!finalized || !result"
            title="Hasil kelulusan belum ditetapkan"
            description="Panitia belum memfinalkan hasil kelulusan untuk kegiatan ini."
            :icon="Hourglass"
        />

        <template v-else>
            <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label="Kehadiran" :value="`${result.attendance_pct}%`" :icon="ClipboardCheck" />
                <StatCard label="Pre-test" :value="result.pre_test_score ?? '-'" :icon="ListChecks" />
                <StatCard label="Post-test" :value="result.post_test_score ?? '-'" :icon="NotebookPen" />
                <StatCard label="Nilai Akhir" :value="result.final_score ?? '-'" :detail="`Rata-rata tugas: ${result.task_average ?? '-'}`" :icon="ChartColumn" />
            </section>

            <Panel class="mt-3"><div class="card-surface">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="inline-flex items-center gap-1.5 text-table-head text-ink-secondary">
                            <BadgeCheck class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Keputusan Akhir
                        </p>
                        <div class="mt-1 flex items-center gap-2">
                            <StatusPill :status="result.result" />
                            <span class="text-card-title font-bold text-ink">
                                {{ result.result === 'passed' ? 'Lulus' : 'Tidak Lulus' }}
                            </span>
                        </div>
                    </div>
                    <div v-if="tteDocument" class="soft-inner px-4 py-3 text-right text-small">
                        <p class="font-semibold text-ink">Sertifikat: {{ tteDocument.status_label }}</p>
                        <p class="text-ink-secondary">No. {{ tteDocument.document_number }}</p>
                        <div v-if="tteDocument.tte_status === 'signed'" class="mt-2 flex flex-wrap justify-end gap-2">
                            <a :href="`/sertifikat/${tteDocument.id}/unduh`" class="inline-flex min-h-11 items-center gap-1.5 rounded-button bg-primary px-3 font-semibold text-primary-foreground shadow-item transition hover:bg-primary-dark">
                                <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Unduh PDF
                            </a>
                            <a v-if="tteDocument.verification_url" :href="tteDocument.verification_url" target="_blank" class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-3 font-semibold text-primary transition hover:bg-surface-soft">
                                <ShieldCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Verifikasi
                            </a>
                        </div>
                        <p v-if="tteDocument.tte_status === 'revoked'" class="mt-1 inline-flex items-center gap-1.5 font-semibold text-danger">
                            <CircleX class="size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
                            Sertifikat telah dicabut.
                        </p>
                    </div>
                </div>

                <div v-if="tteDocument?.tte_status === 'signed' && tteDocument.verification_url" class="soft-inner mt-4 flex flex-wrap items-center gap-3 p-4">
                    <CertificateQr :value="tteDocument.verification_url" :size="112" />
                    <div class="min-w-0 text-small text-ink-secondary">
                        <p class="inline-flex items-center gap-1.5 font-semibold text-ink">
                            <QrCode class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Verifikasi keaslian sertifikat
                        </p>
                        <p class="mt-1 break-all">{{ tteDocument.verification_url }}</p>
                    </div>
                </div>

                <div v-if="result.result === 'failed' && (result.override_reason || result.reason || result.recommendation_reasons?.length)" class="mt-4 rounded-inner border border-danger/20 bg-tag-red-bg p-4 text-body text-ink">
                    <p class="inline-flex items-center gap-1.5 font-semibold text-danger">
                        <CircleAlert class="size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
                        Alasan Tidak Lulus:
                    </p>
                    <p v-if="result.override_reason || result.reason" class="mt-1">{{ result.override_reason || result.reason }}</p>
                    <ul v-else-if="result.recommendation_reasons?.length" class="mt-1 space-y-1">
                        <li v-for="(r, idx) in result.recommendation_reasons" :key="idx">• {{ r }}</li>
                    </ul>
                </div>
            </div></Panel>
        </template>
    </div>
</template>
