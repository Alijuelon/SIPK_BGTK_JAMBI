<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, ChartColumn, ClipboardCheck, Clock, Download, NotebookPen, Paperclip, Upload } from '@lucide/vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';

type SubmissionRow = {
    id: number;
    status: string;
    score: number | null;
    feedback: string | null;
    submitted_at: string | null;
    is_late: boolean;
    auto_submitted: boolean;
};

type FileRow = { id: number; mime: string; size: number; updated_at: string | null };

const props = defineProps<{
    task: {
        id: number;
        activity_id: number;
        activity_class_id: number | null;
        title: string;
        instructions: string;
        due_at: string;
        allowed_mimes: string[] | null;
        max_size_kb: number;
        activity_class?: { id: number; name: string } | null;
    };
    submission: SubmissionRow | null;
    file: FileRow | null;
    isPastDue: boolean;
    isLate: boolean;
    backHref: string;
}>();

const fileInput = ref<HTMLInputElement | null>(null);
const selected = ref<File | null>(null);
const uploading = ref(false);
const errors = ref<Record<string, string>>({});

const formatDateTime = (value?: string | null): string => {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value).slice(0, 16);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const formatSize = (bytes?: number | null): string => {
    if (!bytes) return '-';
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${Math.round((bytes / 1024 / 1024) * 10) / 10} MB`;
};

const acceptAttr = computed(() =>
    (props.task.allowed_mimes ?? ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip']).map((m) => `.${m}`).join(','),
);

const pickFile = (event: Event) => {
    selected.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    errors.value = {};
};

const submit = () => {
    if (!selected.value || uploading.value) return;
    const form = new FormData();
    form.append('file', selected.value);
    uploading.value = true;
    router.post(`/tugas/${props.task.id}`, form, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            selected.value = null;
            errors.value = {};
            if (fileInput.value) fileInput.value.value = '';
        },
        onError: (err) => {
            errors.value = err as Record<string, string>;
        },
        onFinish: () => {
            uploading.value = false;
        },
    });
};
</script>

<template>
    <Head :title="task.title" />
    <div class="space-y-3">
        <PageHeader title="Detail Tugas" :description="task.title" :icon="NotebookPen">
            <Link
                :href="backHref"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
            <Link
                :href="`/kegiatan/${task.activity_id}/nilai`"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ChartColumn class="size-4" stroke-width="1.75" aria-hidden="true" />
                Nilai Saya
            </Link>
        </PageHeader>

        <Panel><div class="card-surface">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <h2 class="flex items-center gap-2 text-card-title text-ink">
                        <NotebookPen class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        {{ task.title }}
                    </h2>
                    <p class="mt-1 flex flex-wrap items-center gap-1.5 text-small text-ink-muted">
                        <CalendarDays class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                        <span>{{ task.activity_class?.name ?? 'Semua peserta aktif' }} · tenggat {{ formatDateTime(task.due_at) }}</span>
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <StatusPill v-if="submission" :status="submission.status" />
                    <StatusPill v-if="isPastDue" label="Lewat tenggat" tone="amber" />
                </div>
            </div>
            <p class="mt-3 whitespace-pre-wrap text-body text-ink-secondary">{{ task.instructions }}</p>
            <p class="mt-3 flex flex-wrap items-center gap-1.5 text-small text-ink-muted">
                <Paperclip class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                <span>
                    Format: {{ (task.allowed_mimes ?? ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip']).join(', ') }} ·
                    maksimal {{ Math.round((task.max_size_kb ?? 20480) / 1024) }} MB
                </span>
            </p>
        </div></Panel>

        <Panel v-if="submission"><div class="card-surface">
            <h3 class="flex items-center gap-2 text-card-title text-ink">
                <ClipboardCheck class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Status Pengumpulan
            </h3>
            <div class="mt-3 grid gap-2 text-small sm:grid-cols-2">
                <p class="flex items-center gap-1.5 text-ink-secondary">
                    <Clock class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                    <span>Dikumpulkan: <b class="font-semibold text-ink">{{ formatDateTime(submission.submitted_at) }}</b></span>
                </p>
                <p class="flex items-center gap-1.5 text-ink-secondary">
                    <ChartColumn class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                    <span>Nilai: <b class="font-semibold text-ink tabular-nums">{{ submission.score ?? 'Belum dinilai' }}</b></span>
                </p>
                <p v-if="file" class="flex items-center gap-1.5 text-ink-secondary">
                    <Paperclip class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                    <span>Berkas: <b class="font-semibold text-ink">{{ formatSize(file.size) }}</b> ({{ file.mime }})</span>
                </p>
                <p v-if="isLate" class="font-semibold text-tag-amber-text">Ditandai terlambat</p>
            </div>
            <p v-if="submission.feedback" class="soft-inner mt-3 px-3 py-2 text-small text-ink">
                Umpan balik: {{ submission.feedback }}
            </p>
            <a
                v-if="file"
                :href="`/tugas/${task.id}/unduh`"
                class="mt-3 inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-9"
            >
                <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                Unduh Berkas Tersimpan
            </a>
        </div></Panel>

        <Panel><div class="card-surface">
            <h3 class="flex items-center gap-2 text-card-title text-ink">
                <Upload class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                {{ submission ? 'Ganti Berkas Pengumpulan' : 'Unggah Berkas Tugas' }}
            </h3>
            <p v-if="isPastDue" class="mt-2 rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-small text-tag-amber-text">
                Tenggat tugas sudah lewat. Pengumpulan atau penggantian berkas ditutup.
            </p>
            <template v-else>
                <FormField label="Berkas tugas" for-id="task-file" :error="errors.file" class="mt-3">
                    <input
                        id="task-file"
                        ref="fileInput"
                        type="file"
                        :accept="acceptAttr"
                        class="block h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink file:mr-2 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1 file:text-small file:font-semibold file:text-primary"
                        @change="pickFile"
                    />
                </FormField>
                <p v-if="selected" class="mt-2 text-small text-ink-muted">
                    Dipilih: {{ selected.name }} ({{ formatSize(selected.size) }})
                </p>
                <Button
                    type="button"
                    class="mt-3"
                    :disabled="!selected || uploading"
                    @click="submit"
                >
                    <Upload class="size-4" stroke-width="1.75" aria-hidden="true" />
                    {{ uploading ? 'Mengunggah...' : 'Unggah Tugas' }}
                </Button>
                <p class="mt-2 text-tag text-ink-muted">
                    Mengunggah ulang sebelum tenggat akan mengganti berkas sebelumnya dan mereset penilaian bila sudah dinilai.
                </p>
            </template>
        </div></Panel>
    </div>
</template>
