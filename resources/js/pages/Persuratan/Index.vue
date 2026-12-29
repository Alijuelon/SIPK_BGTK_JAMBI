<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { BookOpenText, Check, FileText, Filter, Hash, PenLine, RotateCcw, Search, Send, Upload, UserRound } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DummyFillButton from '@/components/DummyFillButton.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime } from '@/lib/date';
import { formatStatusLabel } from '@/lib/status';

type SignedDocument = {
    id: number;
    activity_id: number;
    doc_type: string;
    document_number: string;
    sinde_number: string | null;
    sinde_registered_at: string | null;
    has_sinde_file: boolean;
    distributed_at: string | null;
    signed_at: string | null;
    activity_title: string;
    recipient_name: string | null;
};

type Register = {
    id: number;
    doc_type: string;
    year: number;
    sequence: number;
    number: string;
    subject: string | null;
    recipient: string | null;
    registered_at: string | null;
    activity_title: string | null;
    registered_by_name: string | null;
    tte_status: string | null;
    distributed_at: string | null;
};

type PendingDocument = {
    id: number;
    activity_id: number;
    doc_type: string;
    document_number: string;
    tte_status: string;
    review_status: string;
    review_note: string | null;
    paraf_at: string | null;
    paraf_note: string | null;
    activity_title: string;
    recipient_name: string | null;
};

type DistributableDocument = {
    id: number;
    activity_id: number;
    doc_type: string;
    document_number: string;
    signed_at: string | null;
    classification_code: string | null;
    activity_title: string;
    recipient_name: string | null;
};

const props = defineProps<{
    filters?: { q?: string; doc_type?: string };
    docTypes?: string[];
    registers: Register[];
    pendingDocuments: PendingDocument[];
    distributableDocuments?: DistributableDocument[];
    signedDocuments?: SignedDocument[];
    canReview: boolean;
}>();

const q = ref(props.filters?.q ?? '');
const docType = ref(props.filters?.doc_type ?? '');

watch(
    () => props.filters,
    () => {
        q.value = props.filters?.q ?? '';
        docType.value = props.filters?.doc_type ?? '';
    },
    { deep: true },
);

const hasFilter = computed(() => Boolean(q.value.trim() || docType.value));

const applyFilter = () => {
    const query: Record<string, string> = {};
    if (q.value.trim()) query.q = q.value.trim();
    if (docType.value) query.doc_type = docType.value;

    router.get('/persuratan', query, { preserveState: true, replace: true });
};

const resetFilter = () => {
    q.value = '';
    docType.value = '';
    router.get('/persuratan', {}, { preserveState: true, replace: true });
};

const activeSection = ref('pending');
const sectionOptions = computed(() => [
    { value: 'pending', label: `Dokumen Menunggu Tinjauan & Paraf (${props.pendingDocuments.length})` },
    { value: 'distributable', label: `Siap Distribusi (${(props.distributableDocuments ?? []).length})` },
    { value: 'sinde', label: `Surat Ber-TTE — Registrasi SINDE (${(props.signedDocuments ?? []).length})` },
    { value: 'registers', label: `Buku Nomor Surat Keluar (${props.registers.length})` },
]);

const previewOpen = ref(false);
const previewSrc = ref<string | null>(null);
const previewTitle = ref('Pratinjau Surat');
const openPreview = (src: string, title = 'Pratinjau Surat') => {
    previewSrc.value = src;
    previewTitle.value = title;
    previewOpen.value = true;
};

const sindeOpen = ref(false);
const sindeBusy = ref(false);
const sindeTarget = ref<SignedDocument | null>(null);
const sindeNumber = ref('');
const sindeFile = ref<File | null>(null);

const openSinde = (doc: SignedDocument) => {
    sindeTarget.value = doc;
    sindeNumber.value = doc.sinde_number ?? '';
    sindeFile.value = null;
    sindeOpen.value = true;
};

const setSindeOpen = (open: boolean) => {
    sindeOpen.value = open;
    if (!open) {
        sindeTarget.value = null;
        sindeNumber.value = '';
        sindeFile.value = null;
    }
};

const onSindeFile = (event: Event) => {
    sindeFile.value = (event.target as HTMLInputElement).files?.[0] ?? null;
};

const saveSinde = () => {
    if (!sindeTarget.value || sindeBusy.value) return;
    const data = new FormData();
    data.append('sinde_number', sindeNumber.value);
    if (sindeFile.value) data.append('file', sindeFile.value);
    sindeBusy.value = true;
    router.post(`/surat/${sindeTarget.value.id}/registrasi-sinde`, data, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => setSindeOpen(false),
        onFinish: () => (sindeBusy.value = false),
    });
};

const review = (id: number, status: 'approved' | 'needs_revision') => {
    let note = '';
    if (status === 'needs_revision') {
        note = window.prompt('Catatan revisi dokumen:') ?? '';
        if (!note.trim()) return;
    }
    router.post(`/surat/${id}/tinjauan`, { review_status: status, review_note: note || null }, { preserveScroll: true });
};

const paraf = (id: number) => {
    router.post(`/surat/${id}/paraf`, {}, { preserveScroll: true });
};

const distribute = (id: number) => {
    const note = window.prompt('Catatan distribusi (mis. dikirim via SINDE/email):') ?? '';
    router.post(`/surat/${id}/distribusi`, { distribution_note: note || null }, { preserveScroll: true });
};
</script>

<template>
    <Head title="Persuratan" />
    <div>
        <PageHeader
            title="Persuratan"
            description="Tinjau, paraf, dan pantau buku nomor surat keluar."
            :icon="FileText"
        >
            <DummyFillButton scope="admin_bgtk" menu="persuratan" label="Persuratan" />
        </PageHeader>

        <Panel>
            <form class="card-surface flex flex-wrap items-center gap-2" @submit.prevent="applyFilter">
                <label for="persuratan-section" class="text-body font-semibold text-ink">Bagian</label>
                <Select v-model="activeSection">
                    <SelectTrigger id="persuratan-section" class="w-full sm:w-80">
                        <SelectValue placeholder="Pilih bagian persuratan" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem v-for="option in sectionOptions" :key="option.value" :value="option.value">
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <div class="w-full max-w-xs">
                    <Input
                        v-model="q"
                        :icon="Search"
                        aria-label="Cari dokumen"
                        placeholder="Cari nomor, perihal, penerima..."
                    />
                </div>
                <InputIcon :icon="FileText" class="w-auto">
                    <select
                        v-model="docType"
                        aria-label="Filter jenis surat"
                        class="h-11 rounded-input border border-input-border bg-surface px-3 text-body text-ink md:h-10"
                    >
                        <option value="">Semua jenis surat</option>
                        <option v-for="type in props.docTypes ?? []" :key="type" :value="type">
                            {{ formatStatusLabel(type) }}
                        </option>
                    </select>
                </InputIcon>
                <Button type="submit" variant="secondary">
                    <Filter class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Filter
                </Button>
                <Button v-if="hasFilter" type="button" variant="ghost" @click="resetFilter">
                    <RotateCcw class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Reset
                </Button>
            </form>
        </Panel>

        <Panel v-if="activeSection === 'pending'" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="Dokumen Menunggu Tinjauan & Paraf"
                    subtitle="Dokumen harus disetujui dan diparaf sebelum diajukan ke antrean TTE Pimpinan."
                    :icon="PenLine"
                />
                <EmptyState
                    v-if="!pendingDocuments.length"
                    bare
                    :icon="FileText"
                    title="Tidak ada dokumen draf"
                    description="Dokumen surat yang masih berstatus draf akan tampil di sini."
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="d in pendingDocuments"
                        :key="d.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p class="flex items-center gap-1.5 font-semibold text-ink">
                                <FileText class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ d.document_number }}
                            </p>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-small text-ink-muted">
                                <span>{{ formatStatusLabel(d.doc_type) }}</span>
                                <StatusPill :status="d.review_status ?? 'pending'" />
                                <span v-if="d.paraf_at" class="inline-flex items-center gap-1">
                                    <PenLine class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                    Diparaf {{ formatDateTime(d.paraf_at) }}
                                </span>
                                <span class="inline-flex items-center gap-1">
                                    <UserRound class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                    {{ d.recipient_name ?? '-' }}
                                </span>
                                <span>{{ d.activity_title }}</span>
                            </div>
                            <p v-if="d.review_note" class="mt-1 text-small text-tag-amber-text">Catatan: {{ d.review_note }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                @click="openPreview(`/surat/${d.id}/preview`, `Pratinjau Surat ${d.document_number ?? ''}`.trim())"
                            >
                                Pratinjau
                            </button>
                            <template v-if="props.canReview">
                                <Button
                                    v-if="d.review_status !== 'approved'"
                                    type="button"
                                    size="sm"
                                    @click="review(d.id, 'approved')"
                                >
                                    <Check class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Setujui
                                </Button>
                                <Button
                                    v-if="d.review_status !== 'needs_revision'"
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    @click="review(d.id, 'needs_revision')"
                                >
                                    Minta Revisi
                                </Button>
                                <Button
                                    v-if="d.review_status === 'approved' && !d.paraf_at"
                                    type="button"
                                    size="sm"
                                    @click="paraf(d.id)"
                                >
                                    <PenLine class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Paraf
                                </Button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </Panel>

        <Panel v-if="activeSection === 'distributable'" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="Siap Distribusi"
                    subtitle="Dokumen bertanda tangan elektronik yang belum ditandai terdistribusi."
                    :icon="Send"
                />
                <EmptyState
                    v-if="!(props.distributableDocuments ?? []).length"
                    bare
                    :icon="Send"
                    title="Tidak ada dokumen menunggu distribusi"
                    description="Dokumen yang sudah ditandatangani akan tampil di sini."
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="d in props.distributableDocuments ?? []"
                        :key="d.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p class="flex items-center gap-1.5 font-semibold text-ink">
                                <FileText class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ d.document_number }}
                            </p>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-small text-ink-muted">
                                <span>{{ formatStatusLabel(d.doc_type) }}</span>
                                <span class="inline-flex items-center gap-1">
                                    <UserRound class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                    {{ d.recipient_name ?? '-' }}
                                </span>
                                <span>{{ d.activity_title }}</span>
                                <span v-if="d.signed_at">Ditandatangani {{ formatDateTime(d.signed_at) }}</span>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                @click="openPreview(`/surat/${d.id}/preview`, `Pratinjau Surat ${d.document_number ?? ''}`.trim())"
                            >
                                Pratinjau
                            </button>
                            <Button v-if="props.canReview" type="button" size="sm" @click="distribute(d.id)">
                                <Send class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Tandai Terdistribusi
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </Panel>

        <Panel v-if="activeSection === 'sinde'" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="Surat Ber-TTE — Registrasi SINDE"
                    subtitle="Tarik balik nomor SINDE/SRIKANDI dan unggah PDF sah agar terpublikasi ke peserta/panitia."
                    :icon="Hash"
                />
                <EmptyState
                    v-if="!(props.signedDocuments ?? []).length"
                    bare
                    :icon="FileText"
                    title="Belum ada surat ber-TTE"
                    description="Surat yang sudah ditandatangani akan tampil di sini."
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="d in props.signedDocuments ?? []"
                        :key="d.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p class="flex items-center gap-1.5 font-semibold text-ink">
                                <FileText class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ d.document_number }}
                            </p>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-small text-ink-muted">
                                <span>{{ formatStatusLabel(d.doc_type) }}</span>
                                <span class="inline-flex items-center gap-1">
                                    <UserRound class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                    {{ d.recipient_name ?? '-' }}
                                </span>
                                <span>{{ d.activity_title }}</span>
                                <span v-if="d.sinde_number">SINDE: {{ d.sinde_number }}</span>
                                <span v-if="d.sinde_registered_at">
                                    Tercatat {{ formatDateTime(d.sinde_registered_at) }}
                                    <template v-if="d.has_sinde_file"> · PDF SINDE</template>
                                </span>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                @click="openPreview(`/surat/${d.id}/preview`, `Pratinjau Surat ${d.document_number ?? ''}`.trim())"
                            >
                                Pratinjau
                            </button>
                            <Button v-if="props.canReview" type="button" size="sm" variant="secondary" @click="openSinde(d)">
                                <Hash class="size-4" stroke-width="1.75" aria-hidden="true" />
                                {{ d.sinde_number ? 'Perbarui SINDE' : 'Registrasi SINDE' }}
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </Panel>

        <FormModal
            :open="sindeOpen"
            title="Registrasi SINDE"
            description="Masukkan nomor surat resmi dari SINDE/SRIKANDI dan unggah PDF yang sudah ditandatangani (opsional)."
            form-id="sinde-form"
            :processing="sindeBusy"
            submit-label="Simpan"
            @update:open="setSindeOpen"
        >
            <form id="sinde-form" class="grid gap-3" @submit.prevent="saveSinde">
                <FormField label="Nomor SINDE" for-id="sinde-number" required>
                    <Input id="sinde-number" v-model="sindeNumber" :icon="Hash" required placeholder="Nomor surat SINDE/SRIKANDI" />
                </FormField>
                <FormField label="PDF sah (opsional)" for-id="sinde-file" hint="Maksimal 10 MB, format PDF.">
                    <input
                        id="sinde-file"
                        type="file"
                        accept=".pdf"
                        class="block h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink file:mr-2 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1 file:text-small file:font-semibold file:text-primary"
                        @change="onSindeFile"
                    />
                </FormField>
                <p class="inline-flex items-center gap-1.5 text-small text-ink-secondary">
                    <Upload class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                    Berkas PDF SINDE akan dipakai saat peserta/panitia mengunduh surat.
                </p>
            </form>
        </FormModal>

        <Panel v-if="activeSection === 'registers'" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="Buku Nomor Surat Keluar"
                    subtitle="Agenda nomor surat yang diterbitkan beserta penerima dan status TTE."
                    :icon="BookOpenText"
                />
                <EmptyState
                    v-if="!registers.length"
                    bare
                    :icon="Send"
                    title="Belum ada surat keluar"
                    description="Nomor surat yang dibuat akan tercatat di buku agenda ini."
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="row in registers"
                        :key="row.id"
                        class="item-surface flex flex-wrap items-start justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-2 font-semibold text-ink">
                                <FileText class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ row.number }}
                                <StatusPill :status="row.tte_status ?? 'draft'" />
                            </p>
                            <p v-if="row.subject" class="mt-1 text-small text-ink-secondary">
                                {{ row.subject }}
                            </p>
                            <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-small text-ink-muted">
                                <span>{{ formatStatusLabel(row.doc_type) }}</span>
                                <span class="inline-flex items-center gap-1">
                                    <UserRound class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                    Penerima: {{ row.recipient ?? '-' }}
                                </span>
                                <span v-if="row.activity_title">Kegiatan: {{ row.activity_title }}</span>
                            </div>
                            <p v-if="row.distributed_at" class="mt-1 text-small text-ink-secondary">
                                Terdistribusi {{ formatDateTime(row.distributed_at) }}
                            </p>
                        </div>
                        <p class="shrink-0 text-small text-ink-muted">
                            {{ formatDateTime(row.registered_at) }}
                            <span v-if="row.registered_by_name"> · {{ row.registered_by_name }}</span>
                        </p>
                    </div>
                </div>
            </div>
        </Panel>

        <PdfPreviewModal
            v-model:open="previewOpen"
            :src="previewSrc"
            :title="previewTitle"
        />
    </div>
</template>
