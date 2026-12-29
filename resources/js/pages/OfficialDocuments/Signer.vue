<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Award, Ban, CalendarDays, CheckCircle2, Eye, FileText, Lock, PenLine, RefreshCw, Settings2, ShieldCheck, Upload, X, XCircle } from '@lucide/vue';
import { computed, ref } from 'vue';
import AlertError from '@/components/AlertError.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FilterPanel from '@/components/FilterPanel.vue';
import FormField from '@/components/FormField.vue';
import InputIcon from '@/components/InputIcon.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

type QueueDocument = {
    id: number;
    doc_type: string;
    document_number: string;
    activity_title?: string;
    recipient_name?: string | null;
    render_status?: string;
    render_error?: string | null;
    tte_status: string;
};

type IssuedDocument = {
    id: number;
    activity_id: number;
    doc_type: string;
    document_number: string;
    tte_status: string;
    activity_title?: string;
    recipient_name?: string | null;
    revocation_reason?: string | null;
};

type BatchResult = {
    batch_id: number;
    status: string;
    success_count: number;
    failure_count: number;
    results: Record<string, { success: boolean; error?: string | null; already?: boolean }>;
};

const props = defineProps<{
    documents: QueueDocument[];
    activities: { id: number; title: string }[];
    batches: any[];
    issuedDocuments: IssuedDocument[];
    filters: { doc_type: string; activity_id: string | number };
    modes: string[];
}>();

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const fileClass =
    'block w-full rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink outline-none file:mr-3 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1.5 file:text-body file:font-semibold file:text-ink focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35';

const previewOpen = ref(false);
const previewSrc = ref<string | null>(null);
const previewTitle = ref('Pratinjau Surat');
const openPreview = (src: string, title = 'Pratinjau Surat') => {
    previewSrc.value = src;
    previewTitle.value = title;
    previewOpen.value = true;
};

const selected = ref<number[]>([]);
const passphrase = ref('');
const mode = ref(props.modes[0] ?? 'bsre');
const processing = ref(false);
const errorMessage = ref('');
const batchResult = ref<BatchResult | null>(null);
const filterType = ref(props.filters.doc_type ?? '');
const filterActivity = ref(String(props.filters.activity_id ?? ''));
const revokeTarget = ref<IssuedDocument | null>(null);
const revokeReason = ref('');
const zipFile = ref<File | null>(null);
const zipMessage = ref('');

const typeLabels: Record<string, string> = {
    sertifikat: 'Sertifikat',
    surat_pemanggilan: 'Surat Pemanggilan',
    surat_tugas: 'Surat Tugas',
    surat_undangan: 'Surat Undangan',
    sk_panitia: 'SK Panitia',
};

const selectedCount = computed(() => selected.value.length);

const toggle = (id: number) => {
    if (selected.value.includes(id)) {
        selected.value = selected.value.filter((x) => x !== id);
    } else if (selected.value.length < 10) {
        selected.value = [...selected.value, id];
    }
};

const csrfToken = () => {
    const match = document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='));
    return match ? decodeURIComponent(match.split('=')[1]) : '';
};

const applyFilters = () => {
    router.get(
        '/tte/antrean',
        { doc_type: filterType.value || undefined, activity_id: filterActivity.value || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const resetFilters = () => {
    filterType.value = '';
    filterActivity.value = '';
    applyFilters();
};

const setRevokeOpen = (open: boolean) => {
    if (!open) revokeTarget.value = null;
};

const signSelected = async () => {
    errorMessage.value = '';
    batchResult.value = null;
    if (!selected.value.length || !passphrase.value) {
        errorMessage.value = 'Pilih dokumen dan isi passphrase.';
        return;
    }
    processing.value = true;
    try {
        const response = await fetch('/tte/batch', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({ documents: selected.value, passphrase: passphrase.value, mode: mode.value }),
        });
        const data = await response.json();
        if (!response.ok) {
            errorMessage.value = data.message ?? data.error ?? 'Penandatanganan gagal.';
            return;
        }
        batchResult.value = data;
        passphrase.value = '';
        if (data.failure_count === 0) {
            selected.value = [];
        }
        router.reload({ only: ['documents', 'batches', 'issuedDocuments'] });
    } catch {
        errorMessage.value = 'Terjadi kesalahan jaringan saat menandatangani.';
    } finally {
        processing.value = false;
    }
};

const retryFailed = () => {
    if (!batchResult.value) return;
    selected.value = Object.entries(batchResult.value.results)
        .filter(([, res]) => !res.success)
        .map(([id]) => Number(id));
    batchResult.value = null;
};

const uploadZip = async () => {
    zipMessage.value = '';
    if (!zipFile.value) {
        zipMessage.value = 'Pilih berkas ZIP terlebih dahulu.';
        return;
    }
    processing.value = true;
    try {
        const form = new FormData();
        form.append('zip', zipFile.value);
        const response = await fetch('/tte/manual-zip', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: form,
        });
        const data = await response.json();
        if (!response.ok) {
            zipMessage.value = data.message ?? 'Unggah ZIP gagal.';
            return;
        }
        zipMessage.value = `Cocok: ${(data.matched ?? []).length}, ditandatangani: ${data.signed_count ?? 0}, tidak cocok: ${(data.unmatched ?? []).length}, tidak valid: ${(data.invalid ?? []).length}.`;
        router.reload({ only: ['documents', 'batches', 'issuedDocuments'] });
    } catch {
        zipMessage.value = 'Terjadi kesalahan saat mengunggah ZIP.';
    } finally {
        processing.value = false;
    }
};

const submitRevoke = () => {
    if (!revokeTarget.value || revokeReason.value.trim().length < 3) return;
    router.patch(
        `/sertifikat/${revokeTarget.value.id}/cabut`,
        { reason: revokeReason.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                revokeTarget.value = null;
                revokeReason.value = '';
            },
        },
    );
};

const reissue = (doc: IssuedDocument) => {
    router.post(
        `/kegiatan/${doc.activity_id}/sertifikat/${doc.id}/terbitkan-ulang`,
        {},
        { preserveScroll: true },
    );
};

const docNumber = (id: number) => props.documents.find((d) => d.id === id)?.document_number ?? `#${id}`;
const certificateView = computed(() => props.filters.doc_type === 'sertifikat');
</script>

<template>
    <Head :title="certificateView ? 'Sertifikat' : 'Antrean TTE'" />
    <div>
        <PageHeader
            :title="certificateView ? 'Sertifikat' : 'Antrean Tanda Tangan Elektronik'"
            :icon="PenLine"
            :description="
                certificateView
                    ? 'Tandatangani sertifikat dan kelola penerbitan atau pencabutannya. Passphrase tidak pernah disimpan.'
                    : 'Tandatangani surat dan sertifikat secara massal (maksimal 10 dokumen per batch). Passphrase tidak pernah disimpan.'
            "
        />

        <FilterPanel
            title="Filter antrean"
            class="mb-4"
            @apply="applyFilters"
            @reset="resetFilters"
        >
            <FormField label="Jenis Dokumen" for-id="tte-filter-type">
                <InputIcon :icon="FileText">
                    <select id="tte-filter-type" v-model="filterType" :class="selectClass">
                        <option value="">Semua Jenis</option>
                        <option value="sertifikat">Sertifikat</option>
                        <option value="surat_pemanggilan">Surat Pemanggilan</option>
                        <option value="surat_tugas">Surat Tugas</option>
                        <option value="surat_undangan">Surat Undangan</option>
                        <option value="sk_panitia">SK Panitia</option>
                    </select>
                </InputIcon>
            </FormField>
            <FormField label="Kegiatan" for-id="tte-filter-activity">
                <InputIcon :icon="CalendarDays">
                    <select
                        id="tte-filter-activity"
                        v-model="filterActivity"
                        :class="selectClass"
                    >
                        <option value="">Semua Kegiatan</option>
                        <option v-for="a in activities" :key="a.id" :value="String(a.id)">
                            {{ a.title }}
                        </option>
                    </select>
                </InputIcon>
            </FormField>
        </FilterPanel>

        <Panel class="mb-4">
            <div class="card-surface">
                <CardHeader :title="`Menunggu Tanda Tangan (${documents.length})`" :icon="PenLine">
                    <template #actions>
                        <TagChip tone="blue">
                            Dipilih: {{ selectedCount }} / 10
                        </TagChip>
                    </template>
                </CardHeader>

                <EmptyState
                    v-if="!documents.length"
                    bare
                    :icon="PenLine"
                    title="Antrean kosong"
                    description="Tidak ada dokumen yang menunggu tanda tangan."
                />

                <div
                    v-else
                    class="overflow-x-auto rounded-inner border border-border"
                >
                    <table class="w-full min-w-[760px] border-collapse text-left">
                        <thead>
                            <tr class="border-b border-border text-table-head text-ink-secondary">
                                <th class="px-3 py-3" scope="col">Pilih</th>
                                <th class="px-3 py-3" scope="col">Nomor</th>
                                <th class="px-3 py-3" scope="col">Jenis</th>
                                <th class="px-3 py-3" scope="col">Penerima</th>
                                <th class="px-3 py-3" scope="col">Kegiatan</th>
                                <th class="px-3 py-3" scope="col">PDF</th>
                                <th class="px-3 py-3" scope="col">Pratinjau</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="d in documents"
                                :key="d.id"
                                class="border-b border-border transition-colors last:border-b-0 hover:bg-surface-soft"
                            >
                                <td class="px-3 py-3">
                                    <Checkbox
                                        :model-value="selected.includes(d.id)"
                                        :disabled="
                                            !selected.includes(d.id) &&
                                            selected.length >= 10
                                        "
                                        :aria-label="`Pilih dokumen ${d.document_number}`"
                                        @update:model-value="toggle(d.id)"
                                    />
                                </td>
                                <td class="px-3 py-3 text-table-cell font-semibold text-ink">
                                    {{ d.document_number }}
                                </td>
                                <td class="px-3 py-3 text-table-cell text-ink">
                                    {{ typeLabels[d.doc_type] ?? d.doc_type }}
                                </td>
                                <td class="px-3 py-3 text-table-cell text-ink">
                                    {{ d.recipient_name ?? '-' }}
                                </td>
                                <td class="px-3 py-3 text-table-cell text-ink-secondary">
                                    {{ d.activity_title ?? '-' }}
                                </td>
                                <td class="px-3 py-3">
                                    <StatusPill
                                        v-if="d.render_status === 'failed'"
                                        label="Gagal dibuat"
                                        tone="red"
                                    />
                                    <StatusPill
                                        v-else-if="d.render_status === 'rendered'"
                                        label="Siap"
                                        tone="green"
                                    />
                                    <StatusPill v-else label="Diproses" tone="amber" />
                                </td>
                                <td class="px-3 py-3">
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 items-center gap-1.5 text-small font-semibold text-primary underline decoration-primary/35 underline-offset-4 md:min-h-9"
                                        @click="openPreview(`/surat/${d.id}/preview`, `Pratinjau Surat ${d.document_number ?? ''}`.trim())"
                                    >
                                        <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Lihat PDF
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 grid gap-3 soft-inner p-4 sm:grid-cols-3 sm:items-end">
                    <FormField
                        label="Passphrase TTE (tidak disimpan)"
                        for-id="tte-passphrase"
                        class="min-w-0"
                    >
                        <Input
                            id="tte-passphrase"
                            v-model="passphrase"
                            type="password"
                            :icon="Lock"
                            autocomplete="off"
                            placeholder="Masukkan passphrase"
                        />
                    </FormField>
                    <FormField label="Mode Penandatanganan" for-id="tte-mode">
                        <InputIcon :icon="Settings2">
                            <select id="tte-mode" v-model="mode" :class="selectClass">
                                <option v-for="m in modes" :key="m" :value="m">
                                    {{ m === 'fake' ? 'Contoh (local/testing)' : 'BSrE' }}
                                </option>
                            </select>
                        </InputIcon>
                    </FormField>
                    <div class="flex items-end">
                        <Button
                            type="button"
                            class="w-full"
                            :disabled="processing || !selected.length || !passphrase"
                            @click="signSelected"
                        >
                            <ShieldCheck class="size-4" stroke-width="1.75" />
                            {{
                                processing
                                    ? 'Memproses...'
                                    : `Tandatangani (${selectedCount})`
                            }}
                        </Button>
                    </div>
                </div>

                <div v-if="errorMessage" class="mt-3">
                    <AlertError :errors="[errorMessage]" />
                </div>

                <div v-if="batchResult" class="mt-4 soft-inner p-4 text-body">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-semibold text-ink">
                            Batch #{{ batchResult.batch_id }}: {{ batchResult.success_count }}
                            berhasil, {{ batchResult.failure_count }} gagal.
                        </p>
                        <Button
                            v-if="batchResult.failure_count > 0"
                            type="button"
                            variant="secondary"
                            size="sm"
                            class="border-warning/40 text-warning"
                            @click="retryFailed"
                        >
                            <RefreshCw class="size-3.5" /> Pilih Ulang yang Gagal
                        </Button>
                    </div>
                    <ul class="mt-2 space-y-1 text-small">
                        <li
                            v-for="(res, id) in batchResult.results"
                            :key="id"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <CheckCircle2
                                v-if="res.success"
                                class="size-4 shrink-0 text-success"
                            />
                            <XCircle v-else class="size-4 shrink-0 text-danger" />
                            <span class="font-semibold text-ink">
                                {{ docNumber(Number(id)) }}
                            </span>
                            <span v-if="res.already" class="text-ink-secondary">
                                (sudah ditandatangani)
                            </span>
                            <span v-else-if="!res.success" class="text-danger">
                                {{ res.error }}
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </Panel>

        <Panel class="mb-4">
            <div class="card-surface">
                <CardHeader
                    title="Unggah Hasil TTE Manual (ZIP)"
                    :icon="Upload"
                    subtitle="Nama berkas PDF harus sama dengan nomor dokumen. Sistem memeriksa tanda tangan digital sebelum menyimpan."
                />
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <input
                        type="file"
                        accept=".zip"
                        aria-label="Berkas ZIP hasil TTE"
                        :class="fileClass"
                        @change="
                            zipFile = ($event.target as HTMLInputElement).files?.[0] ?? null
                        "
                    />
                    <Button
                        type="button"
                        variant="secondary"
                        class="text-primary"
                        :disabled="processing"
                        @click="uploadZip"
                    >
                        <Upload class="size-4" /> Unggah ZIP
                    </Button>
                </div>
                <p
                    v-if="zipMessage"
                    class="mt-2 text-small font-semibold text-ink"
                >
                    {{ zipMessage }}
                </p>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Sertifikat Terbit &amp; Pencabutan" :icon="Award" />
                <EmptyState
                    v-if="!issuedDocuments.length"
                    bare
                    :icon="Award"
                    title="Belum ada sertifikat terbit"
                    description="Sertifikat yang sudah ditandatangani akan tampil di sini."
                />
                <div
                    v-else
                    class="overflow-x-auto rounded-inner border border-border"
                >
                    <table class="w-full min-w-[760px] border-collapse text-left">
                        <thead>
                            <tr class="border-b border-border text-table-head text-ink-secondary">
                                <th class="px-3 py-3" scope="col">Nomor</th>
                                <th class="px-3 py-3" scope="col">Peserta</th>
                                <th class="px-3 py-3" scope="col">Kegiatan</th>
                                <th class="px-3 py-3" scope="col">Status</th>
                                <th class="px-3 py-3 text-right" scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="d in issuedDocuments"
                                :key="d.id"
                                class="border-b border-border transition-colors last:border-b-0 hover:bg-surface-soft"
                            >
                                <td class="px-3 py-3 text-table-cell font-semibold text-ink">
                                    {{ d.document_number }}
                                </td>
                                <td class="px-3 py-3 text-table-cell text-ink">
                                    {{ d.recipient_name ?? '-' }}
                                </td>
                                <td class="px-3 py-3 text-table-cell text-ink-secondary">
                                    {{ d.activity_title ?? '-' }}
                                </td>
                                <td class="px-3 py-3">
                                    <StatusPill
                                        :label="
                                            d.tte_status === 'signed' ? 'Valid' : 'Dicabut'
                                        "
                                        :tone="
                                            d.tte_status === 'signed' ? 'green' : 'red'
                                        "
                                    />
                                    <p
                                        v-if="d.revocation_reason"
                                        class="mt-1 text-small text-ink-secondary"
                                    >
                                        {{ d.revocation_reason }}
                                    </p>
                                </td>
                                <td class="px-3 py-3 text-right">
                                    <Button
                                        v-if="d.tte_status === 'signed'"
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="revokeTarget = d"
                                    >
                                        <Ban class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Cabut
                                    </Button>
                                    <Button
                                        v-else
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        class="text-primary"
                                        @click="reissue(d)"
                                    >
                                        <RefreshCw class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Terbitkan Ulang
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </Panel>

        <Modal
            :open="revokeTarget !== null"
            title="Cabut Sertifikat"
            @update:open="setRevokeOpen"
        >
            <template v-if="revokeTarget">
                <p class="text-body text-ink-secondary">
                    Nomor:
                    <span class="font-semibold text-ink">
                        {{ revokeTarget.document_number }}
                    </span>
                </p>
                <div class="mt-4 space-y-1.5">
                    <label
                        for="revoke-reason"
                        class="block text-body font-semibold text-ink"
                    >
                        Alasan Pencabutan (Wajib)
                    </label>
                    <Textarea
                        id="revoke-reason"
                        v-model="revokeReason"
                        rows="3"
                        placeholder="Tuliskan alasan resmi pencabutan..."
                    />
                </div>
            </template>
            <template #footer>
                <Button
                    type="button"
                    variant="secondary"
                    @click="revokeTarget = null"
                >
                    <X class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Batal
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="revokeReason.trim().length < 3"
                    @click="submitRevoke"
                >
                    <Ban class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Cabut Sertifikat
                </Button>
            </template>
        </Modal>

        <PdfPreviewModal
            v-model:open="previewOpen"
            :src="previewSrc"
            :title="previewTitle"
        />
    </div>
</template>
