<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ClipboardCheck, Eye, FileSpreadsheet, FileText, Hash, MoreHorizontal, Paperclip, Plus, Send, UserRound } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, { type DataTableColumn } from '@/components/DataTable.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { formatStatusLabel } from '@/lib/status';
import { Input } from '@/components/ui/input';
import { useActivityBack } from '@/lib/back';

const activityBack = useActivityBack();

const docColumns: DataTableColumn[] = [
    { key: 'document_number', label: 'Dokumen' },
    { key: 'tte_status', label: 'Status TTE' },
    { key: 'sinde_number', label: 'SINDE', align: 'right' },
    { key: 'actions', label: 'Aksi', align: 'right', sortable: false },
];
const detailDoc = ref<any | null>(null);

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const p = defineProps<{
    activity: any;
    documents: any[];
    canReview?: boolean;
    recipients: { value: string; label: string; groups: string[] }[];
    applications: { value: string; label: string }[];
    embedded?: boolean;
}>();
const previewOpen = ref(false);
const previewSrc = ref<string | null>(null);
const previewTitle = ref('Pratinjau Surat');
const openPreview = (src: string, title = 'Pratinjau Surat') => {
    previewSrc.value = src;
    previewTitle.value = title;
    previewOpen.value = true;
};

const type = ref('surat_pemanggilan');
const user = ref('');
const application = ref('');
const sindeNumber = ref('');
const createOpen = ref(false);
const formErrors = ref<Record<string, string>>({});
// Pilihan penerima mengikuti jenis surat agar nama pada surat tidak salah alamat.
const recipientGroups: Record<string, string[]> = {
    surat_tugas: ['panitia', 'fasilitator', 'peserta'],
    surat_undangan: ['peserta', 'fasilitator', 'pimpinan'],
    sk_panitia: ['panitia'],
    surat_permohonan_narasumber: ['fasilitator'],
};
const isSummons = computed(() => type.value === 'surat_pemanggilan');
const recipientOptions = computed(() =>
    p.recipients.filter((item) => item.groups.some((group) => (recipientGroups[type.value] ?? []).includes(group))),
);
watch(type, () => {
    user.value = '';
    application.value = '';
    formErrors.value = {};
});
const creating = ref(false);
const resetForm = () => {
    formErrors.value = {};
    type.value = 'surat_pemanggilan';
    user.value = '';
    application.value = '';
    sindeNumber.value = '';
};
const openCreate = () => {
    resetForm();
    createOpen.value = true;
};
const setCreateOpen = (open: boolean) => {
    createOpen.value = open;
    if (!open) resetForm();
};
const create = () => {
    creating.value = true;
    router.post(`/kegiatan/${p.activity.id}/surat`, {
        type: type.value,
        user_id: isSummons.value ? null : user.value,
        application_id: isSummons.value ? application.value : null,
        sinde_number: sindeNumber.value || null,
        values: {},
    }, {
        preserveScroll: true,
        onSuccess: () => {
            resetForm();
            createOpen.value = false;
        },
        onError: (errors) => (formErrors.value = errors as Record<string, string>),
        onFinish: () => (creating.value = false),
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
const sindeOpen = ref(false);
const sindeBusy = ref(false);
const sindeTargetId = ref<number | null>(null);
const sindeNumberInput = ref('');
const sindeFile = ref<File | null>(null);
const openSinde = (doc: any) => {
    sindeTargetId.value = doc.id;
    sindeNumberInput.value = doc.sinde_number ?? '';
    sindeFile.value = null;
    sindeOpen.value = true;
};
const setSindeOpen = (open: boolean) => {
    sindeOpen.value = open;
    if (!open) {
        sindeTargetId.value = null;
        sindeNumberInput.value = '';
        sindeFile.value = null;
    }
};
const onSindeFile = (event: Event) => {
    sindeFile.value = (event.target as HTMLInputElement).files?.[0] ?? null;
};
const saveSinde = () => {
    if (!sindeTargetId.value || sindeBusy.value) return;
    const data = new FormData();
    data.append('sinde_number', sindeNumberInput.value);
    if (sindeFile.value) data.append('file', sindeFile.value);
    sindeBusy.value = true;
    router.post(`/surat/${sindeTargetId.value}/registrasi-sinde`, data, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => setSindeOpen(false),
        onFinish: () => (sindeBusy.value = false),
    });
};
const canSubmit = (d: any) => d.review_status === 'approved' && !!d.paraf_at;
</script>

<template>
    <Head v-if="!embedded" title="Surat Resmi" />
    <div>
        <PageHeader
            :compact="embedded" :back-href="embedded ? undefined : activityBack(activity.id, 'surat')" title="Surat Resmi" :icon="FileText" :description="embedded ? undefined : activity.title">
            <a
                v-if="!embedded"
                :href="`/kegiatan/${activity.id}/operasional`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <Paperclip class="size-4" stroke-width="1.75" aria-hidden="true" />
                Dokumen & Operasional
            </a>
            <a
                :href="`/kegiatan/${activity.id}/format/biodata_peserta`"
                target="_blank"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <FileSpreadsheet class="size-4" stroke-width="1.75" aria-hidden="true" />
                Format Biodata SPJ
            </a>
            <a
                :href="`/kegiatan/${activity.id}/format/rubrik_penilaian`"
                target="_blank"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <ClipboardCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                Rubrik Penilaian
            </a>
            <Button type="button" size="sm" @click="openCreate">
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Buat Draf Surat
            </Button>
        </PageHeader>

        <FormModal
            :open="createOpen"
            title="Buat Draf Surat"
            description="Pilih jenis surat, penerima, dan lengkapi data pendukung."
            form-id="official-document-form"
            size="lg"
            :processing="creating"
            submit-label="Buat Draf"
            @update:open="setCreateOpen"
        >
            <form id="official-document-form" class="grid gap-3 sm:grid-cols-2" @submit.prevent="create">
                <FormField label="Jenis Surat" for-id="doc-type">
                    <InputIcon :icon="FileText">
                        <select id="doc-type" v-model="type" :class="selectClass">
                            <option value="surat_pemanggilan">Surat Pemanggilan</option>
                            <option value="surat_tugas">Surat Tugas</option>
                            <option value="surat_undangan">Surat Undangan</option>
                            <option value="sk_panitia">SK Panitia</option>
                            <option value="surat_permohonan_narasumber">Surat Permohonan Narasumber</option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField v-if="!isSummons" :label="type === 'sk_panitia' ? 'Salinan untuk' : 'Penerima'" for-id="doc-user" :error="formErrors.user_id" :hint="type === 'sk_panitia' ? 'Seluruh susunan panitia tercantum otomatis.' : undefined">
                    <InputIcon :icon="UserRound">
                        <select id="doc-user" v-model="user" :class="selectClass" required>
                            <option value="" disabled>Pilih penerima</option>
                            <option v-for="item in recipientOptions" :key="item.value" :value="item.value">
                                {{ item.label }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField v-else label="Peserta yang dipanggil" for-id="doc-application" :error="formErrors.application_id" :hint="p.applications.length ? undefined : 'Belum ada peserta yang ditetapkan.'">
                    <InputIcon :icon="Hash">
                        <select id="doc-application" v-model="application" :class="selectClass" required>
                            <option value="" disabled>Pilih peserta</option>
                            <option v-for="item in p.applications" :key="item.value" :value="item.value">
                                {{ item.label }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Nomor SINDE (opsional)" for-id="doc-sinde">
                    <Input
                        id="doc-sinde"
                        v-model="sindeNumber"
                        :icon="FileText"
                        placeholder="Nomor surat SINDE"
                    />
                </FormField>
            </form>
        </FormModal>

        <FormModal
            :open="sindeOpen"
            title="Registrasi SINDE"
            description="Masukkan nomor surat resmi dari SINDE/SRIKANDI dan unggah PDF sah hasil TTE (opsional)."
            form-id="sinde-form"
            :processing="sindeBusy"
            submit-label="Simpan"
            @update:open="setSindeOpen"
        >
            <form id="sinde-form" class="grid gap-3" @submit.prevent="saveSinde">
                <FormField label="Nomor SINDE" for-id="sinde-number" required>
                    <Input id="sinde-number" v-model="sindeNumberInput" :icon="Hash" required placeholder="Nomor surat SINDE/SRIKANDI" />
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
            </form>
        </FormModal>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Daftar Surat" :icon="FileText" />
                <DataTable
                    :columns="docColumns"
                    :rows="documents"
                    search-placeholder="Cari nomor surat..."
                    empty-title="Belum ada surat"
                    empty-description="Draf surat yang dibuat akan tampil di sini."
                >
                    <template #cell-document_number="{ row }">
                        <p class="font-semibold text-ink">{{ row.document_number }}</p>
                        <p class="text-small text-ink-muted">{{ formatStatusLabel(String(row.doc_type ?? '')) }}</p>
                    </template>
                    <template #cell-tte_status="{ row }">
                        <StatusPill :status="String(row.tte_status ?? '')" />
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="openPreview(`/surat/${row.id}/preview`, `Pratinjau Surat ${row.document_number ?? ''}`.trim())"
                            >
                                <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Pratinjau
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="detailDoc = row"
                            >
                                <MoreHorizontal class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Kelola
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>

        <Modal
            :open="detailDoc !== null"
            :title="`Kelola Surat — ${detailDoc?.document_number ?? ''}`"
            @update:open="(open) => { if (!open) detailDoc = null; }"
        >
            <template v-if="detailDoc">
                <dl class="grid grid-cols-2 gap-3 text-body">
                    <div>
                        <dt class="text-table-head text-ink-muted">Jenis Surat</dt>
                        <dd class="mt-1 text-ink">{{ formatStatusLabel(String(detailDoc.doc_type ?? '')) }}</dd>
                    </div>
                    <div>
                        <dt class="text-table-head text-ink-muted">Status TTE</dt>
                        <dd class="mt-1"><StatusPill :status="String(detailDoc.tte_status ?? '')" /></dd>
                    </div>
                    <div>
                        <dt class="text-table-head text-ink-muted">Tinjauan</dt>
                        <dd class="mt-1"><StatusPill :status="String(detailDoc.review_status ?? 'pending')" /></dd>
                    </div>
                    <div>
                        <dt class="text-table-head text-ink-muted">Paraf</dt>
                        <dd class="mt-1 text-ink">{{ detailDoc.paraf_at ? 'Sudah diparaf' : 'Belum diparaf' }}</dd>
                    </div>
                    <div>
                        <dt class="text-table-head text-ink-muted">Distribusi</dt>
                        <dd class="mt-1 text-ink">{{ detailDoc.distributed_at ? 'Terdistribusi' : 'Belum terdistribusi' }}</dd>
                    </div>
                    <div>
                        <dt class="text-table-head text-ink-muted">Nomor SINDE</dt>
                        <dd class="mt-1 text-ink tabular-nums">{{ detailDoc.sinde_number || '—' }}</dd>
                    </div>
                </dl>
                <div class="mt-4 flex flex-wrap gap-2">
                    <template v-if="canReview && detailDoc.tte_status === 'draft'">
                        <Button
                            v-if="detailDoc.review_status !== 'approved'"
                            type="button"
                            size="sm"
                            @click="review(detailDoc.id, 'approved')"
                        >
                            Setujui
                        </Button>
                        <Button
                            v-if="detailDoc.review_status !== 'needs_revision'"
                            type="button"
                            size="sm"
                            variant="secondary"
                            @click="review(detailDoc.id, 'needs_revision')"
                        >
                            Minta Revisi
                        </Button>
                        <Button
                            v-if="detailDoc.review_status === 'approved' && !detailDoc.paraf_at"
                            type="button"
                            size="sm"
                            @click="paraf(detailDoc.id)"
                        >
                            Paraf
                        </Button>
                    </template>
                    <Button
                        v-if="canReview && detailDoc.tte_status === 'signed' && !detailDoc.distributed_at"
                        type="button"
                        size="sm"
                        @click="distribute(detailDoc.id)"
                    >
                        Tandai Terdistribusi
                    </Button>
                    <Button
                        v-if="canReview && detailDoc.tte_status === 'signed'"
                        type="button"
                        size="sm"
                        variant="secondary"
                        @click="openSinde(detailDoc); detailDoc = null"
                    >
                        <Hash class="size-4" stroke-width="1.75" aria-hidden="true" />
                        {{ detailDoc.sinde_number ? 'Perbarui SINDE' : 'Registrasi SINDE' }}
                    </Button>
                    <Button
                        v-if="detailDoc.tte_status === 'draft'"
                        type="button"
                        size="sm"
                        :disabled="!canSubmit(detailDoc)"
                        :title="canSubmit(detailDoc) ? '' : 'Dokumen harus disetujui Admin BGTK dan diparaf sebelum diajukan TTE.'"
                        @click="router.post(`/surat/${detailDoc.id}/ajukan-tte`)"
                    >
                        <Send class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Ajukan TTE
                    </Button>
                </div>
            </template>
        </Modal>

        <PdfPreviewModal
            v-model:open="previewOpen"
            :src="previewSrc"
            :title="previewTitle"
        />
    </div>
</template>
