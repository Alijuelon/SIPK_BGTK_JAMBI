<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarDays,
    ChartColumn,
    MessageSquareText,
    Paperclip,
    Target,
} from '@lucide/vue';
import DetailItem from '@/components/DetailItem.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusPill from '@/components/StatusPill.vue';
import type { TagTone } from '@/components/TagChip.vue';

defineProps<{ reports: any[] }>();

const stateTone = (state: string): TagTone => {
    switch (state) {
        case 'terkirim':
        case 'dinilai':
            return 'green';
        case 'terlambat':
            return 'red';
        case 'perlu_revisi':
            return 'amber';
        default:
            return 'slate';
    }
};

const countdown = (days: number | null | undefined): string => {
    if (days === null || days === undefined) return 'Tenggat belum ditetapkan';
    if (days > 0) return `Sisa ${days} hari`;
    if (days === 0) return 'Tenggat hari ini';
    return `Terlambat ${Math.abs(days)} hari`;
};
</script>

<template>
    <Head title="Laporan RTL" />
    <div>
        <PageHeader
            title="Laporan RTL"
            description="Rencana Tindak Lanjut setelah pelatihan. Laporan tersedia setelah sertifikat kegiatan Anda diterbitkan."
            :icon="Target"
        />

        <EmptyState
            v-if="!reports.length"
            title="Belum ada laporan RTL"
            description="Laporan RTL muncul otomatis setelah sertifikat elektronik kegiatan Anda ditandatangani."
            :icon="Target"
        />

        <div v-else class="space-y-3">
            <Panel v-for="report in reports" :key="report.id"><div class="card-surface">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="flex items-center gap-2 text-card-title text-ink">
                                <Target class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                <span>{{ report.activity_title }}</span>
                            </h2>
                            <StatusPill :label="report.state_label" :tone="stateTone(report.state)" />
                        </div>
                        <p class="mt-1 flex flex-wrap items-center gap-1.5 text-body text-ink-secondary">
                            <CalendarDays class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            <span>
                                Tenggat: <span class="font-semibold text-ink">{{ report.due_date || '-' }}</span>
                                · {{ countdown(report.remaining_days) }}
                            </span>
                        </p>
                        <p v-if="report.title" class="mt-2 text-body font-semibold text-ink">{{ report.title }}</p>
                    </div>

                    <Link
                        :href="`/rtl/${report.id}`"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-button bg-primary px-5 text-button font-semibold text-primary-foreground shadow-item transition hover:bg-primary-dark md:min-h-10"
                    >
                        Buka laporan
                        <ArrowRight class="size-4" stroke-width="1.75" aria-hidden="true" />
                    </Link>
                </div>

                <dl class="soft-inner mt-4 grid gap-3 p-4 sm:grid-cols-3">
                    <DetailItem label="Jumlah bukti" :icon="Paperclip">
                        <span class="tabular-nums">{{ report.attachments_count }} berkas</span>
                    </DetailItem>
                    <DetailItem label="Nilai" :icon="ChartColumn">
                        <span class="tabular-nums">{{ report.score_label }}</span>
                    </DetailItem>
                    <DetailItem label="Umpan balik" :icon="MessageSquareText">
                        {{ report.feedback || '-' }}
                    </DetailItem>
                </dl>
            </div></Panel>
        </div>
    </div>
</template>
