<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import { CalendarRange, Download, Eye, FileText, WalletCards } from '@lucide/vue';
import DummyFillButton from '@/components/DummyFillButton.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatDateTime } from '@/lib/date';
import { formatRupiah, formatStatusLabel } from '@/lib/status';

type DocumentRow = {
    id: number;
    doc_type: string;
    document_number: string;
    sinde_number: string | null;
    distributed_at: string | null;
    signed_at: string | null;
    activity_id: number;
    activity_title: string;
};

type SpdRow = {
    id: number;
    recipient_type: string;
    gross_amount: number | string | null;
    net_amount: number | string | null;
    list_status: string;
    activity_id: number;
    activity_title: string;
};

const props = defineProps<{
    documents?: DocumentRow[];
    spdItems?: SpdRow[];
}>();

const previewOpen = ref(false);
const previewSrc = ref<string | null>(null);
const previewTitle = ref('Pratinjau Surat');
const openPreview = (src: string, title = 'Pratinjau Surat') => {
    previewSrc.value = src;
    previewTitle.value = title;
    previewOpen.value = true;
};
</script>

<template>
    <Head title="Surat & SPD Saya" />
    <div class="space-y-4">
        <PageHeader
            title="Surat & SPD Saya"
            description="Surat resmi ber-TTE dan Surat Perjalanan Dinas (SPD) yang dapat Anda unduh."
            :icon="FileText"
        >
            <DummyFillButton scope="peserta" menu="surat" label="Surat & SPD" />
        </PageHeader>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Surat & Undangan"
                    subtitle="Dokumen resmi yang ditandatangani secara elektronik untuk Anda."
                    :icon="FileText"
                />
                <EmptyState
                    v-if="!(props.documents ?? []).length"
                    bare
                    :icon="FileText"
                    title="Belum ada surat untuk Anda"
                    description="Surat tugas, undangan, atau surat pemanggilan ber-TTE akan tampil di sini."
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="d in props.documents ?? []"
                        :key="d.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p class="flex items-center gap-1.5 font-semibold text-ink">
                                <FileText class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                <span class="min-w-0 wrap-anywhere">{{ formatStatusLabel(d.doc_type) }} · {{ d.document_number }}</span>
                            </p>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-small text-ink-muted">
                                <span>{{ d.activity_title }}</span>
                                <span v-if="d.signed_at">Ditandatangani {{ formatDateTime(d.signed_at) }}</span>
                                <span v-if="d.sinde_number">SINDE: {{ d.sinde_number }}</span>
                                <span v-if="d.distributed_at">Terdistribusi {{ formatDateTime(d.distributed_at) }}</span>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                @click="openPreview(`/surat/${d.id}/preview`, `Pratinjau ${formatStatusLabel(d.doc_type)} — ${d.document_number}`)"
                            >
                                <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Pratinjau
                            </button>
                            <a
                                :href="`/surat/${d.id}/unduh`"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                            >
                                <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Unduh PDF
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Surat Perjalanan Dinas (SPD)"
                    subtitle="Draf SPD per peserta berdasarkan daftar nominatif kegiatan."
                    :icon="WalletCards"
                />
                <EmptyState
                    v-if="!(props.spdItems ?? []).length"
                    bare
                    :icon="CalendarRange"
                    title="Belum ada SPD"
                    description="SPD tersedia setelah Keuangan menyusun daftar nominatif kegiatan."
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="item in props.spdItems ?? []"
                        :key="item.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p class="flex items-center gap-1.5 font-semibold text-ink">
                                <WalletCards class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ item.activity_title }}
                            </p>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-small text-ink-muted">
                                <span>{{ formatStatusLabel(item.recipient_type) }}</span>
                                <span>Bruto {{ formatRupiah(item.gross_amount) }}</span>
                                <span>Neto {{ formatRupiah(item.net_amount) }}</span>
                            </div>
                        </div>
                        <a
                            :href="`/kegiatan/${item.activity_id}/spd-saya`"
                            target="_blank"
                            :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                        >
                            <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Unduh SPD
                        </a>
                    </div>
                </div>
            </div>
        </Panel>
    </div>
    <PdfPreviewModal
        v-model:open="previewOpen"
        :src="previewSrc"
        :title="previewTitle"
    />
</template>
