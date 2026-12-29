<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    CalendarClock,
    FileCheck2,
    Layers3,
} from '@lucide/vue';
import DummyFillButton from '@/components/DummyFillButton.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatDate, formatDateTime } from '@/lib/date';
import type { FacilitatorCard } from './types';

const props = defineProps<{ cards: FacilitatorCard[] }>();

const classHref = (card: FacilitatorCard) =>
    `/fasilitator/kelas/${card.activity_id}${card.class_id ? `/${card.class_id}` : ''}`;
</script>

<template>
    <Head title="Kelas & Kegiatan" />
    <div>
        <PageHeader
            title="Kelas & Kegiatan"
            description="Kelas dan kegiatan yang Anda ampu beserta fitur akademiknya."
            :icon="Layers3"
        >
            <DummyFillButton scope="fasilitator" menu="kelas" label="Kelas" />
            <Link href="/fasilitator/riwayat?dari=kelas" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">
                <FileCheck2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                Riwayat Mengajar
            </Link>
        </PageHeader>

        <EmptyState
            v-if="!props.cards.length"
            title="Belum ada penugasan mengajar"
            description="Kelas akan tampil di sini setelah panitia menugaskan Anda pada sesi kegiatan."
            :icon="Layers3"
        />

        <div v-else class="grid gap-3 lg:grid-cols-2">
            <Panel v-for="card in props.cards" :key="card.key">
                <div class="card-surface space-y-4">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <CardHeader :title="card.activity_title" :subtitle="card.class_name" :icon="Layers3" />
                        </div>
                        <StatusPill v-if="card.activity_status" :status="card.activity_status" />
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <TagChip tone="blue">{{ card.total_jp }} JP</TagChip>
                        <TagChip tone="slate">{{ card.session_count }} sesi</TagChip>
                        <TagChip tone="slate">{{ card.participants_count }} peserta</TagChip>
                        <TagChip tone="slate">{{ card.materials_count }} materi</TagChip>
                    </div>

                    <div class="grid gap-1 text-small text-ink-secondary">
                        <p class="flex items-center gap-1.5">
                            <CalendarClock class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            {{ formatDateTime(card.next_session_at) }} · {{ card.next_session_title || 'Sesi' }}
                        </p>
                        <p>Periode {{ formatDate(card.starts_at) }} sampai {{ formatDate(card.ends_at) }}</p>
                    </div>

                    <div>
                        <div class="mb-1 flex items-center justify-between text-small text-ink-secondary">
                            <span>Progres penilaian</span>
                            <span>{{ card.graded_count }}/{{ card.graded_count + card.pending_count }} ({{ card.progress_pct }}%)</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-pill bg-surface-soft">
                            <div class="h-full rounded-pill bg-primary" :style="{ width: `${card.progress_pct}%` }" />
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="classHref(card)"
                            :class="buttonVariants({ size: 'sm' })"
                        >
                            <Layers3 class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Masuk Kelas
                        </Link>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3">
                        <span v-if="card.recap_submitted_at" class="flex items-center gap-2 text-small text-ink-secondary">
                            <StatusPill label="Rekap diajukan" tone="green" />
                            {{ formatDate(card.recap_submitted_at) }}
                        </span>
                        <span v-else class="text-small text-ink-muted">Rekap nilai belum diajukan ke Ketua Panitia.</span>
                    </div>
                </div>
            </Panel>
        </div>
    </div>
</template>
