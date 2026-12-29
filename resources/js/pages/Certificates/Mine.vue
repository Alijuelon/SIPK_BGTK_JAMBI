<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { ArrowLeft, ArrowRight, Award, CalendarDays, Download, Eye, Hash, ShieldCheck, TriangleAlert } from '@lucide/vue';
import DummyFillButton from '@/components/DummyFillButton.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import StatusPill from '@/components/StatusPill.vue';
import { buttonVariants } from '@/components/ui/button';

defineProps<{
    certificates: {
        id: number;
        activity_id: number;
        activity_title: string;
        document_number: string | null;
        tte_status: string;
        signed_at: string | null;
        revoked_at: string | null;
        verification_url: string;
        download_url: string;
        preview_url: string;
        can_download: boolean;
    }[];
}>();

const previewOpen = ref(false);
const previewSrc = ref<string | null>(null);
const previewTitle = ref('Pratinjau Sertifikat');
const openPreview = (src: string, title = 'Pratinjau Sertifikat') => {
    previewSrc.value = src;
    previewTitle.value = title;
    previewOpen.value = true;
};

const statusLabel = (status: string): string => {
    const labels: Record<string, string> = {
        signed: 'Terbit & Bertanda Tangan',
        revoked: 'Dicabut',
        pending_tte: 'Menunggu Tanda Tangan',
    };

    return labels[status] ?? status;
};
</script>

<template>
    <Head title="Sertifikat Saya" />
    <div>
        <PageHeader
            title="Sertifikat Saya"
            description="Daftar sertifikat elektronik yang diterbitkan untuk Anda beserta tautan verifikasi publik."
            :icon="Award"
        >
            <DummyFillButton scope="peserta" menu="sertifikat" label="Sertifikat" />
            <Link
                href="/kegiatan-saya"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>

        <EmptyState
            v-if="!certificates.length"
            title="Belum ada sertifikat"
            description="Sertifikat akan muncul setelah kegiatan selesai dan kelulusan difinalisasi."
            :icon="Award"
        />

        <div v-else class="space-y-3">
            <Panel v-for="cert in certificates" :key="cert.id">
                <div class="card-surface">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="inline-flex items-center gap-1.5 text-card-title text-ink">
                                <CalendarDays class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ cert.activity_title }}
                            </h2>
                            <p class="mt-1 inline-flex items-center gap-1.5 text-body text-ink-secondary">
                                <Hash class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Nomor: <span class="font-semibold text-ink">{{ cert.document_number ?? '-' }}</span>
                            </p>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <StatusPill :status="cert.tte_status" />
                                <span class="text-small text-ink-secondary">{{ statusLabel(cert.tte_status) }}</span>
                            </div>
                            <p v-if="cert.tte_status === 'revoked'" class="mt-2 text-small text-danger">
                                Sertifikat telah dicabut dan tidak berlaku. Hubungi panitia untuk penerbitan ulang.
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a
                                v-if="cert.can_download"
                                :href="cert.download_url"
                                :class="buttonVariants({ size: 'sm' })"
                            >
                                <Download class="size-3.5" stroke-width="1.75" />
                                Unduh
                            </a>
                            <button
                                v-if="cert.tte_status === 'signed'"
                                type="button"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                @click="openPreview(cert.preview_url, `Pratinjau Sertifikat — ${cert.activity_title}`)"
                            >
                                <Eye class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                Pratinjau
                            </button>
                            <a
                                :href="cert.verification_url"
                                target="_blank"
                                rel="noopener"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                            >
                                <ShieldCheck class="size-3.5" stroke-width="1.75" />
                                Verifikasi Publik
                            </a>
                        </div>
                    </div>
                    <p v-if="cert.tte_status === 'signed' && !cert.can_download" class="mt-3 flex items-start gap-2 rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-small text-tag-amber-text">
                        <TriangleAlert class="mt-0.5 size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
                        <span>
                            Lengkapi seluruh survei evaluasi akhir terlebih dahulu untuk mengunduh sertifikat.
                            <Link href="/kegiatan-saya" class="inline-flex items-center gap-1 font-semibold underline underline-offset-2">
                                Buka Kegiatan Saya
                                <ArrowRight class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            </Link>
                        </span>
                    </p>
                </div>
            </Panel>
        </div>

        <PdfPreviewModal
            v-model:open="previewOpen"
            :src="previewSrc"
            :title="previewTitle"
        />
    </div>
</template>
