<script setup lang="ts">
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Download, Eye, FileText, Mail, Search } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import Modal from '@/components/Modal.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import StatusPill from '@/components/StatusPill.vue';
import { buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/date';
import { formatStatusLabel } from '@/lib/status';
import type { PanitiaActivity } from '@/components/PanitiaActivityCard.vue';

type SuratDocument = {
    id: number;
    document_number: string | null;
    doc_type: string | null;
    tte_status: string | null;
    review_status: string | null;
    sinde_number: string | null;
    created_at: string | null;
    recipient_name: string | null;
};

const props = defineProps<{
    activity: PanitiaActivity;
}>();

const secondary = buttonVariants({ variant: 'secondary', size: 'sm' });

const page = usePage();
const laporanHref = computed(
    () =>
        `/kegiatan/${props.activity.id}/kelulusan?dari=${page.url.startsWith('/panitia/riwayat') ? 'riwayat' : 'kegiatan'}#laporan-akhir`,
);

const canOpenLetters = computed(() => ['pj', 'ketua'].includes(props.activity.position));

const suratOpen = ref(false);
const suratLoading = ref(false);
const suratError = ref<string | null>(null);
const suratDocs = ref<SuratDocument[]>([]);
const suratSearch = ref('');
const suratType = ref('');
const suratStatus = ref('');

const suratTypes = [
    'surat_pemanggilan',
    'surat_tugas',
    'surat_undangan',
    'sk_panitia',
    'surat_permohonan_narasumber',
];

const suratStatuses = [
    { value: 'draft', label: 'Draf' },
    { value: 'pending_tte', label: 'Menunggu TTE' },
    { value: 'signed', label: 'Ditandatangani' },
    { value: 'revoked', label: 'Dicabut' },
];

const filteredSuratDocs = computed(() => {
    const keyword = suratSearch.value.trim().toLowerCase();
    return suratDocs.value.filter((d) => {
        if (suratType.value && d.doc_type !== suratType.value) return false;
        if (suratStatus.value && d.tte_status !== suratStatus.value) return false;
        if (!keyword) return true;
        return `${d.document_number ?? ''} ${d.recipient_name ?? ''} ${d.sinde_number ?? ''}`
            .toLowerCase()
            .includes(keyword);
    });
});

const openSurat = async () => {
    suratOpen.value = true;
    suratLoading.value = true;
    suratError.value = null;
    suratSearch.value = '';
    suratType.value = '';
    suratStatus.value = '';
    try {
        const res = await fetch(`/kegiatan/${props.activity.id}/surat`, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) throw new Error('Gagal memuat surat.');
        const data = await res.json();
        suratDocs.value = data.documents ?? [];
    } catch {
        suratError.value = 'Daftar surat tidak dapat dimuat.';
    } finally {
        suratLoading.value = false;
    }
};

const finalReportLabels: Record<string, string> = {
    '': 'Belum diajukan',
    draft: 'Draf',
    submitted: 'Diajukan',
    revision: 'Perlu revisi',
    internally_approved: 'Disetujui internal',
    approved: 'Disahkan',
};

const finalReportLabel = computed(
    () => finalReportLabels[props.activity.final_report_status] ?? (props.activity.final_report_status || 'Belum diajukan'),
);

const laporanRows = computed(() => {
    const a = props.activity;
    const rows = [
        { label: 'Status laporan', value: finalReportLabel.value },
        { label: 'Berkas laporan', value: a.final_report_available ? 'Tersedia' : 'Belum tersedia' },
        { label: 'Diajukan Ketua', value: formatDateTime(a.final_report_submitted_at) },
        { label: 'Disetujui internal PJ', value: formatDateTime(a.final_report_internal_approved_at) },
        { label: 'Disahkan Pimpinan', value: formatDateTime(a.final_report_approved_at) },
        { label: 'Pengesahan SPJ', value: formatDateTime(a.spj_approved_at) },
    ];
    if (a.final_report_note) {
        rows.push({ label: 'Catatan pengajuan', value: a.final_report_note });
    }
    if (a.final_report_internal_note) {
        rows.push({ label: 'Catatan internal PJ', value: a.final_report_internal_note });
    }
    return rows;
});

const laporanOpen = ref(false);

const previewOpen = ref(false);
const previewSrc = ref<string | null>(null);
const previewTitle = ref('Pratinjau');

const openPreview = (src: string, title: string) => {
    suratOpen.value = false;
    laporanOpen.value = false;
    previewSrc.value = src;
    previewTitle.value = title;
    previewOpen.value = true;
};

const openLaporanPreview = () => openPreview(`/kegiatan/${props.activity.id}/laporan-akhir/pratinjau`, 'Pratinjau Laporan Akhir');
</script>

<template>
    <button
        v-if="canOpenLetters"
        type="button"
        :class="secondary"
        @click="openSurat"
    >
        <Mail class="size-4" stroke-width="1.75" aria-hidden="true" />
        Surat Menyurat
    </button>
    <button type="button" :class="secondary" @click="laporanOpen = true">
        <FileText class="size-4" stroke-width="1.75" aria-hidden="true" />
        Laporan Akhir
    </button>

    <Modal
        v-model:open="suratOpen"
        title="Surat Menyurat"
        :description="`${props.activity.title} · ${props.activity.code ?? '-'}`"
        class="max-w-2xl"
    >
        <p v-if="suratLoading" class="text-body text-ink-secondary" role="status">Memuat surat...</p>
        <p v-else-if="suratError" class="text-body text-danger">{{ suratError }}</p>
        <EmptyState
            v-else-if="!suratDocs.length"
            bare
            :icon="Mail"
            title="Belum ada surat"
            description="Surat untuk kegiatan ini belum dibuat."
        />
        <template v-else>
            <div class="mb-3 grid gap-2 sm:grid-cols-[1fr_auto_auto]">
                <Input
                    v-model="suratSearch"
                    placeholder="Cari nomor surat / penerima"
                    aria-label="Cari surat"
                    :icon="Search"
                />
                <select
                    v-model="suratType"
                    aria-label="Filter jenis surat"
                    class="h-11 rounded-input border border-input-border bg-surface px-3 text-body text-ink"
                >
                    <option value="">Semua jenis</option>
                    <option v-for="t in suratTypes" :key="t" :value="t">{{ formatStatusLabel(t) }}</option>
                </select>
                <select
                    v-model="suratStatus"
                    aria-label="Filter status surat"
                    class="h-11 rounded-input border border-input-border bg-surface px-3 text-body text-ink"
                >
                    <option value="">Semua status</option>
                    <option v-for="s in suratStatuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                </select>
            </div>
            <EmptyState
                v-if="!filteredSuratDocs.length"
                bare
                :icon="Mail"
                title="Tidak ada surat sesuai filter"
                description="Ubah atau reset filter untuk melihat surat lain."
            />
            <ul v-else class="space-y-2">
                <li
                    v-for="d in filteredSuratDocs"
                    :key="d.id"
                    class="item-surface flex flex-wrap items-center justify-between gap-2 p-3"
                >
                <div class="min-w-0">
                    <p class="font-semibold text-ink">{{ d.document_number ?? '-' }}</p>
                    <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-small text-ink-secondary">
                        <span>{{ formatStatusLabel(d.doc_type ?? '') }}</span>
                        <StatusPill :status="d.tte_status ?? 'draft'" />
                        <span v-if="d.recipient_name">· {{ d.recipient_name }}</span>
                    </p>
                </div>
                <button
                    type="button"
                    :class="secondary"
                    @click="openPreview(`/surat/${d.id}/preview`, `Pratinjau Surat ${d.document_number ?? ''}`.trim())"
                >
                    <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Pratinjau
                </button>
                </li>
            </ul>
        </template>
    </Modal>

    <Modal
        v-model:open="laporanOpen"
        title="Laporan Akhir"
        :description="`${props.activity.title} · ${props.activity.code ?? '-'}`"
        class="max-w-lg"
    >
        <dl class="divide-y divide-border rounded-inner border border-border text-body">
            <div
                v-for="row in laporanRows"
                :key="row.label"
                class="grid gap-1 px-3 py-2.5 sm:grid-cols-[170px_1fr] sm:gap-3"
            >
                <dt class="text-ink-secondary">{{ row.label }}</dt>
                <dd class="font-medium break-words text-ink">{{ row.value }}</dd>
            </div>
        </dl>
        <template #footer>
            <button
                v-if="props.activity.final_report_available"
                type="button"
                :class="secondary"
                @click="openLaporanPreview"
            >
                <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                Pratinjau
            </button>
            <a
                v-if="props.activity.final_report_available"
                :href="`/kegiatan/${props.activity.id}/laporan-akhir`"
                :class="secondary"
            >
                <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                Unduh
            </a>
            <a
                :href="laporanHref"
                :class="buttonVariants({ variant: 'ghost', size: 'sm' })"
            >
                <FileText class="size-4" stroke-width="1.75" aria-hidden="true" />
                Buka Halaman Laporan
            </a>
        </template>
    </Modal>

    <PdfPreviewModal
        v-model:open="previewOpen"
        :src="previewSrc"
        :title="previewTitle"
    />
</template>
