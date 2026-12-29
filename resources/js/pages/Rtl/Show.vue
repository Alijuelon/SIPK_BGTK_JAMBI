<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import {
    ArrowLeft,
    CalendarDays,
    ChartColumn,
    CircleCheck,
    Clock,
    Download,
    FileText,
    MessageSquareText,
    Paperclip,
    RefreshCw,
    Save,
    Send,
    Star,
    Target,
    Trash2,
    TriangleAlert,
    Type,
    Upload,
} from '@lucide/vue';
import DetailItem from '@/components/DetailItem.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusPill from '@/components/StatusPill.vue';
import type { TagTone } from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/date';

const props = defineProps<{ report: any; can_view_own: boolean; backHref: string }>();

const form = reactive({
    title: props.report.title ?? '',
    plan_text: props.report.plan_text ?? '',
    implementation_text: props.report.implementation_text ?? '',
    result_text: props.report.result_text ?? '',
});

const fileInput = ref<HTMLInputElement | null>(null);
const uploadError = ref('');

const stateTone = computed<TagTone>(() => {
    switch (props.report.state) {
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
});

const countdown = computed(() => {
    const days = props.report.remaining_days;
    if (days === null || days === undefined) return 'Tenggat belum ditetapkan';
    if (days > 0) return `Sisa ${days} hari`;
    if (days === 0) return 'Tenggat hari ini';
    return `Terlambat ${Math.abs(days)} hari`;
});

const accept = computed(() => (props.report.upload?.allowed_mimes ?? []).map((m: string) => `.${m}`).join(','));

const saveDraft = () => {
    router.post(`/rtl/${props.report.id}/draf`, { ...form }, { preserveScroll: true });
};

const submit = () => {
    router.post(`/rtl/${props.report.id}/ajukan`, { ...form }, { preserveScroll: true });
};

const upload = () => {
    const file = fileInput.value?.files?.[0];
    if (!file) return;

    const maxKb = Number(props.report.upload?.max_size_kb ?? 10240);
    const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
    const allowed = props.report.upload?.allowed_mimes ?? [];

    if (!allowed.includes(ext)) {
        uploadError.value = `Jenis berkas tidak diizinkan. Gunakan: ${allowed.join(', ')}.`;
        return;
    }
    if (file.size > maxKb * 1024) {
        uploadError.value = `Ukuran berkas melebihi batas ${maxKb} KB.`;
        return;
    }

    uploadError.value = '';
    router.post(`/rtl/${props.report.id}/bukti`, { file }, { forceFormData: true, preserveScroll: true, onSuccess: () => {
        if (fileInput.value) fileInput.value.value = '';
    } });
};

const removeAttachment = (attachmentId: number) => {
    router.delete(`/rtl/${props.report.id}/bukti/${attachmentId}`, { preserveScroll: true });
};
</script>

<template>
    <Head title="Laporan RTL" />
    <div>
        <PageHeader title="Laporan RTL" :description="report.activity_title" :icon="Target">
            <Link :href="backHref" class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-button font-semibold text-primary transition hover:bg-surface-soft active:bg-surface-soft/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35 md:min-h-10">
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>

        <div class="space-y-3">
            <Panel><div class="card-surface">
                <dl class="grid gap-3 sm:grid-cols-3">
                    <DetailItem label="Status" :icon="CircleCheck">
                        <StatusPill :label="report.state_label" :tone="stateTone" />
                    </DetailItem>
                    <DetailItem label="Tenggat" :icon="CalendarDays" :value="`${report.due_date || '-'} · ${countdown}`" />
                    <DetailItem label="Terakhir dikirim" :icon="Clock" :value="formatDateTime(report.submitted_at)" />
                </dl>
                <p v-if="report.is_late" class="mt-3 flex items-start gap-1.5 rounded-input border border-danger/20 bg-tag-red-bg p-3 text-body font-semibold text-tag-red-text">
                    <TriangleAlert class="mt-0.5 size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
                    Laporan ini dikirim setelah tenggat.
                </p>
            </div></Panel>

            <Panel v-if="report.revision_count > 0"><div class="card-surface">
                <h2 class="flex items-center gap-2 text-card-title text-ink">
                    <RefreshCw class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Permintaan revisi
                </h2>
                <p class="mt-2 flex items-start gap-1.5 text-body text-ink-secondary">
                    <MessageSquareText class="mt-1 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    <span>{{ report.feedback }}</span>
                </p>
                <p class="mt-2 flex items-center gap-1.5 text-body font-semibold text-warning">
                    <CalendarDays class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Batas revisi: {{ formatDateTime(report.revision_due_at) }}
                </p>
                <p v-if="!report.editable" class="mt-1 text-body text-danger">Batas revisi telah lewat, laporan terkunci.</p>
            </div></Panel>

            <Panel v-if="report.status === 'graded' || report.score !== null"><div class="card-surface">
                <h2 class="flex items-center gap-2 text-card-title text-ink">
                    <ChartColumn class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Hasil penilaian
                </h2>
                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <div class="soft-inner p-4">
                        <p class="flex items-center gap-1.5 text-small text-ink-secondary">
                            <Star class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Nilai (0–100)
                        </p>
                        <p class="mt-1 text-stat text-ink">{{ report.score_label }}</p>
                    </div>
                    <div class="soft-inner p-4 sm:col-span-2">
                        <p class="flex items-center gap-1.5 text-small text-ink-secondary">
                            <MessageSquareText class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Umpan balik fasilitator
                        </p>
                        <p class="mt-1 text-body text-ink">{{ report.feedback || '-' }}</p>
                        <p class="mt-1 text-small text-ink-secondary">Dinilai {{ formatDateTime(report.graded_at) }}</p>
                    </div>
                </div>
            </div></Panel>

            <Panel><div class="card-surface">
                <h2 class="flex items-center gap-2 text-card-title text-ink">
                    <FileText class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Isi laporan
                </h2>
                <form class="mt-4 grid gap-3" @submit.prevent="submit">
                    <FormField label="Judul laporan" for-id="rtl-title" required>
                        <Input id="rtl-title" v-model="form.title" type="text" maxlength="255" required :disabled="!report.can_edit" :icon="Type" />
                    </FormField>
                    <FormField label="Uraian rencana tindak lanjut" for-id="rtl-plan" required>
                        <Textarea id="rtl-plan" v-model="form.plan_text" rows="4" required :disabled="!report.can_edit" />
                    </FormField>
                    <FormField label="Uraian pelaksanaan" for-id="rtl-implementation" required>
                        <Textarea id="rtl-implementation" v-model="form.implementation_text" rows="4" required :disabled="!report.can_edit" />
                    </FormField>
                    <FormField label="Hasil yang dicapai" for-id="rtl-result" required>
                        <Textarea id="rtl-result" v-model="form.result_text" rows="4" required :disabled="!report.can_edit" />
                    </FormField>

                    <div v-if="report.can_edit" class="flex flex-wrap gap-2">
                        <Button type="button" variant="secondary" @click="saveDraft">
                            <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Simpan draf
                        </Button>
                        <Button type="submit">
                            <Send class="size-4" stroke-width="1.75" aria-hidden="true" />
                            {{ report.status === 'submitted' || report.status === 'revision' ? 'Kirim ulang laporan' : 'Ajukan laporan' }}
                        </Button>
                    </div>
                    <p v-else-if="report.status !== 'graded'" class="text-body text-warning">
                        Laporan terkunci karena melewati batas revisi.
                    </p>
                    <p v-else class="text-body text-ink-secondary">Laporan sudah dinilai dan tidak dapat diubah.</p>
                </form>
            </div></Panel>

            <Panel><div class="card-surface">
                <h2 class="flex items-center gap-2 text-card-title text-ink">
                    <Paperclip class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Bukti pendukung
                </h2>
                <p class="mt-1 text-small text-ink-secondary">
                    Maksimal {{ report.upload?.max_files }} berkas, masing-masing maksimal {{ report.upload?.max_size_kb }} KB.
                    Jenis: {{ (report.upload?.allowed_mimes ?? []).join(', ') }}.
                </p>

                <p v-if="!report.attachments?.length" class="mt-3 text-body text-ink-muted">Belum ada bukti diunggah.</p>
                <ul v-else class="mt-3 space-y-2">
                    <li v-for="att in report.attachments" :key="att.id" class="item-surface flex flex-wrap items-center justify-between gap-2 p-3">
                        <div class="min-w-0">
                            <p class="flex items-center gap-1.5 truncate text-body font-semibold text-ink">
                                <Paperclip class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                <span class="truncate">{{ att.original_name }}</span>
                            </p>
                            <p class="text-small text-ink-secondary tabular-nums">{{ att.mime }} · {{ Math.ceil(Number(att.size) / 1024) }} KB</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a :href="att.url" class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-button font-semibold text-primary transition hover:bg-surface-soft md:min-h-9">
                                <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Unduh
                            </a>
                            <Button v-if="report.can_edit" type="button" variant="destructive" size="sm" @click="removeAttachment(att.id)">
                                <Trash2 class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                Hapus
                            </Button>
                        </div>
                    </li>
                </ul>

                <div v-if="report.can_edit" class="mt-4 grid gap-2">
                    <FormField label="Unggah bukti baru" for-id="rtl-file">
                        <input
                            id="rtl-file"
                            ref="fileInput"
                            type="file"
                            :accept="accept"
                            class="block h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink file:mr-2 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1 file:text-small file:font-semibold file:text-primary disabled:opacity-60"
                        />
                    </FormField>
                    <p v-if="uploadError" class="text-body font-semibold text-danger">{{ uploadError }}</p>
                    <div>
                        <Button type="button" variant="secondary" @click="upload">
                            <Upload class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Unggah bukti
                        </Button>
                    </div>
                </div>
            </div></Panel>
        </div>
    </div>
</template>
