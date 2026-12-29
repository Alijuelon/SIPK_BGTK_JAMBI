<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { CalendarClock, Download, Eye, FileCheck2, FileText, History, Layers3 } from '@lucide/vue';
import DummyFillButton from '@/components/DummyFillButton.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { formatDate, formatDateTime } from '@/lib/date';
import { formatStatusLabel } from '@/lib/status';
import ClassDetailModal from './ClassDetailModal.vue';
import type { FacilitatorCard, FacilitatorLetter } from './types';

const props = defineProps<{ cards: FacilitatorCard[] }>();

const page = usePage();
const backHref = computed(() => {
    const qs = page.url.split('?')[1]?.split('#')[0] ?? '';
    const dari = new URLSearchParams(qs).get('dari');
    if (dari === 'kelas') return '/fasilitator/kelas';
    if (dari === 'dashboard') return '/fasilitator';
    return null;
});

const detailCard = ref<FacilitatorCard | null>(null);
const letterModalCard = ref<FacilitatorCard | null>(null);
const previewLetter = ref<FacilitatorLetter | null>(null);

const openLetterPopup = (card: FacilitatorCard) => {
    const letters = card.letters ?? [];
    if (letters.length === 1) {
        previewLetter.value = letters[0];
        return;
    }
    letterModalCard.value = card;
};

const openLetterPreview = (letter: FacilitatorLetter) => {
    letterModalCard.value = null;
    previewLetter.value = letter;
};

const letterTitle = (letter: FacilitatorLetter | null): string =>
    letter ? `${formatStatusLabel(letter.doc_type)} (${letter.document_number})` : 'Surat Tugas';
</script>

<template>
    <Head title="Riwayat Mengajar" />
    <div>
        <PageHeader
            title="Riwayat Mengajar"
            description="Portofolio permanen penugasan mengajar yang sudah selesai."
            :icon="History"
            :back-href="backHref ?? undefined"
        >
            <DummyFillButton scope="fasilitator" menu="riwayat" label="Riwayat" />
            <Link href="/fasilitator/kelas" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">
                <Layers3 class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kelas & Kegiatan
            </Link>
        </PageHeader>

        <EmptyState
            v-if="!props.cards.length"
            title="Belum ada riwayat mengajar"
            description="Penugasan dari kegiatan yang sudah selesai akan tersimpan di sini."
            :icon="FileCheck2"
        />

        <div v-else class="grid gap-3 lg:grid-cols-2">
            <Panel v-for="card in props.cards" :key="card.key">
                <div class="card-surface space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <CardHeader :title="card.activity_title" :subtitle="card.class_name" :icon="FileCheck2" />
                        <StatusPill v-if="card.activity_status" :status="card.activity_status" />
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <TagChip tone="blue">{{ card.total_jp }} JP</TagChip>
                        <TagChip tone="slate">{{ card.session_count }} sesi</TagChip>
                        <TagChip tone="slate">{{ card.participants_count }} peserta</TagChip>
                        <TagChip tone="slate">{{ card.materials_count }} materi</TagChip>
                    </div>

                    <p class="flex items-center gap-1.5 text-small text-ink-secondary">
                        <CalendarClock class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        {{ formatDate(card.starts_at) }} - {{ formatDate(card.ends_at) }}
                    </p>

                    <div class="flex flex-wrap gap-2 border-t border-border pt-3">
                        <Button
                            type="button"
                            size="sm"
                            @click="openLetterPopup(card)"
                        >
                            <FileText class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Surat Tugas
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            @click="detailCard = card"
                        >
                            <Layers3 class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Detail Kelas
                        </Button>
                    </div>
                </div>
            </Panel>
        </div>

        <Modal
            :open="letterModalCard !== null"
            title="Surat Penugasan"
            :description="letterModalCard ? `${letterModalCard.activity_title} · ${letterModalCard.class_name}` : undefined"
            @update:open="(open) => { if (!open) letterModalCard = null; }"
        >
            <EmptyState
                v-if="!(letterModalCard?.letters?.length)"
                bare
                title="Surat belum tersedia"
                description="Surat tugas ber-TTE untuk kegiatan ini belum diterbitkan atau belum ditandatangani."
                :icon="FileText"
            />
            <div v-else class="space-y-2.5">
                <div
                    v-for="letter in letterModalCard?.letters ?? []"
                    :key="letter.id"
                    class="item-surface flex flex-wrap items-center justify-between gap-3 p-3.5"
                >
                    <div class="min-w-0">
                        <p class="font-semibold text-ink">
                            {{ formatStatusLabel(letter.doc_type) }} · {{ letter.document_number }}
                        </p>
                        <p class="mt-0.5 text-small text-ink-muted">
                            <span v-if="letter.signed_at">Ditandatangani {{ formatDateTime(letter.signed_at) }}</span>
                            <span v-if="letter.sinde_number"> · SINDE: {{ letter.sinde_number }}</span>
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            @click="openLetterPreview(letter)"
                        >
                            <Eye class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Pratinjau
                        </Button>
                        <a
                            :href="`/surat/${letter.id}/unduh`"
                            :class="buttonVariants({ size: 'sm' })"
                        >
                            <Download class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Unduh PDF
                        </a>
                    </div>
                </div>
            </div>
            <template #footer>
                <Button type="button" variant="secondary" size="sm" @click="letterModalCard = null">
                    Tutup
                </Button>
            </template>
        </Modal>

        <PdfPreviewModal
            :open="previewLetter !== null"
            :src="previewLetter ? `/surat/${previewLetter.id}/preview` : null"
            :download-href="previewLetter ? `/surat/${previewLetter.id}/unduh` : null"
            :title="letterTitle(previewLetter)"
            description="Pratinjau surat penugasan ber-TTE. Anda dapat langsung mengunduh berkas PDF dari sini."
            @update:open="(open) => { if (!open) previewLetter = null; }"
        />

        <ClassDetailModal
            :open="detailCard !== null"
            :activity-id="detailCard?.activity_id ?? null"
            :class-id="detailCard?.class_id ?? null"
            :title="detailCard?.activity_title"
            :description="detailCard ? `${detailCard.class_name} · ${detailCard.session_count} sesi` : undefined"
            @update:open="(open) => { if (!open) detailCard = null; }"
        />
    </div>
</template>
