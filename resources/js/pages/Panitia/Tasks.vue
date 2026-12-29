<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChartColumn,
    CircleCheck,
    ClipboardCheck,
    HardDrive,
    Layers3,
    ListChecks,
    NotebookPen,
    Paperclip,
    Pencil,
    Plus,
    Trash2,
    TriangleAlert,
    Type,
    Upload,
} from '@lucide/vue';
import { reactive, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useActivityBack } from '@/lib/back';
import { confirmAction } from '@/lib/confirm';

const activityBack = useActivityBack();

type TaskRow = {
    id: number;
    title: string;
    instructions: string;
    activity_class_id: number | null;
    activity_class?: { id: number; name: string } | null;
    due_at: string;
    grading_due_at: string | null;
    allowed_mimes?: string[] | null;
    max_size_kb?: number;
    status: string;
    submissions_count?: number;
    graded_count?: number;
};

const props = defineProps<{
    activity: { id: number; title: string; starts_at?: string; ends_at?: string };
    tasks: TaskRow[];
    classes: { id: number; name: string }[];
    canManage: boolean;
    config: { allowed_mimes: string[]; max_size_kb: number };
    embedded?: boolean;
}>();

const pad = (n: number) => String(n).padStart(2, '0');
const toLocalInput = (value?: string | null): string => {
    if (!value) return '';
    if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) return value;
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value).slice(0, 16);
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};
const formatDateTime = (value?: string | null): string => {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value).slice(0, 16);
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const newForm = () => ({
    id: null as number | null,
    hasSubmissions: false,
    title: '',
    instructions: '',
    activity_class_id: '' as string | number,
    due_at: toLocalInput(new Date(Date.now() + 3 * 86400_000).toISOString()),
    grading_due_at: '',
    allowed_mimes: [...props.config.allowed_mimes],
    max_size_kb: Number(props.config.max_size_kb ?? 20480),
});
const form = reactive(newForm());
const formErrors = ref<Record<string, string>>({});
const formOpen = ref(false);
const processing = ref(false);

const openForm = () => {
    Object.assign(form, newForm());
    formErrors.value = {};
    formOpen.value = true;
};

const openEditForm = (task: TaskRow) => {
    Object.assign(form, {
        id: task.id,
        hasSubmissions: (task.submissions_count ?? 0) > 0,
        title: task.title,
        instructions: task.instructions,
        activity_class_id: task.activity_class_id ?? '',
        due_at: toLocalInput(task.due_at),
        grading_due_at: toLocalInput(task.grading_due_at),
        allowed_mimes: [...(task.allowed_mimes ?? props.config.allowed_mimes)],
        max_size_kb: Number(task.max_size_kb ?? props.config.max_size_kb ?? 20480),
    });
    formErrors.value = {};
    formOpen.value = true;
};

const toggleMime = (mime: string) => {
    const idx = form.allowed_mimes.indexOf(mime);
    if (idx === -1) form.allowed_mimes.push(mime);
    else form.allowed_mimes.splice(idx, 1);
};

const submitTask = () => {
    processing.value = true;
    formErrors.value = {};
    const callbacks = {
        preserveScroll: true,
        onSuccess: () => {
            Object.assign(form, newForm());
            formOpen.value = false;
        },
        onError: (errors: Record<string, string>) => {
            formErrors.value = errors;
        },
        onFinish: () => {
            processing.value = false;
        },
    };

    if (form.id) {
        router.patch(
            `/panitia/tugas-definisi/${form.id}`,
            {
                title: form.title,
                instructions: form.instructions,
                due_at: form.due_at,
                grading_due_at: form.grading_due_at || null,
            },
            callbacks,
        );
        return;
    }

    router.post(
        `/panitia/kegiatan/${props.activity.id}/tugas`,
        {
            ...form,
            activity_class_id: form.activity_class_id || null,
            grading_due_at: form.grading_due_at || null,
            allowed_mimes: form.allowed_mimes.length ? form.allowed_mimes : null,
        },
        callbacks,
    );
};

const deleteTask = async (task: TaskRow) => {
    if (
        !(await confirmAction({
            title: 'Hapus tugas?',
            description: `Tugas "${task.title}" akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/panitia/tugas-definisi/${task.id}`, { preserveScroll: true });
};

const isPastDue = (task: TaskRow): boolean => new Date(task.due_at).getTime() < Date.now();
</script>

<template>
    <Head v-if="!embedded" title="Tugas Pembelajaran" />
    <div>
        <PageHeader
            :back-href="embedded ? undefined : activityBack(activity.id, 'tugas')" back-label="Kembali ke daftar kegiatan" title="Tugas Peserta" :icon="NotebookPen" :description="activity.title">
            <template v-if="!embedded">
                <Link
                    :href="`/panitia/kegiatan/${activity.id}/pembelajaran`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <Layers3 class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Kelas & Sesi
                </Link>
                <Link
                    :href="`/panitia/kegiatan/${activity.id}/bank-soal`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <ListChecks class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Bank Soal
                </Link>
                <Link
                    :href="`/panitia/kegiatan/${activity.id}/penilaian`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <ClipboardCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Penilaian
                </Link>
                <Link
                    :href="`/panitia/kegiatan/${activity.id}/rekap-nilai`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <ChartColumn class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Rekap Nilai
                </Link>
            </template>
            <Button v-if="canManage" type="button" size="sm" @click="openForm">
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Buat Tugas
            </Button>
        </PageHeader>

        <FormModal
            :open="formOpen"
            :title="form.id ? 'Ubah Tugas' : 'Buat Tugas Baru'"
            :description="form.id ? 'Perbarui instruksi atau tenggat tugas.' : 'Tugas tanpa kelas berlaku untuk semua peserta aktif. Tugas kelas hanya untuk peserta di kelas tersebut.'"
            form-id="task-create-form"
            size="lg"
            :submit-label="form.id ? 'Simpan Perubahan' : 'Simpan Tugas'"
            :processing="processing"
            @update:open="formOpen = $event"
        >
            <form id="task-create-form" class="grid gap-3" @submit.prevent="submitTask">
                        <FormField label="Judul" for-id="task-title" :error="formErrors.title">
                            <Input
                                id="task-title"
                                v-model="form.title"
                                :icon="Type"
                                required
                                :readonly="form.hasSubmissions"
                                maxlength="200"
                                type="text"
                            />
                        </FormField>
                        <FormField label="Instruksi" for-id="task-instructions" :error="formErrors.instructions">
                            <Textarea
                                id="task-instructions"
                                v-model="form.instructions"
                                required
                                rows="3"
                                maxlength="5000"
                            />
                        </FormField>
                        <FormField v-if="!form.id" label="Kelas (opsional)" for-id="task-class" :error="formErrors.activity_class_id">
                            <InputIcon :icon="Layers3">
                                <select
                                    id="task-class"
                                    v-model="form.activity_class_id"
                                    :class="selectClass"
                                >
                                    <option value="">Semua peserta aktif</option>
                                    <option v-for="c in classes" :key="c.id" :value="c.id">
                                        {{ c.name }}
                                    </option>
                                </select>
                            </InputIcon>
                        </FormField>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <FormField label="Tenggat pengumpulan" for-id="task-due" :error="formErrors.due_at">
                                <Input
                                    id="task-due"
                                    v-model="form.due_at"
                                    :icon="CalendarDays"
                                    required
                                    type="datetime-local"
                                />
                            </FormField>
                            <FormField
                                label="Tenggat penilaian (opsional)"
                                for-id="task-grading-due"
                                :error="formErrors.grading_due_at"
                            >
                                <Input
                                    id="task-grading-due"
                                    v-model="form.grading_due_at"
                                    :icon="CalendarDays"
                                    type="datetime-local"
                                />
                            </FormField>
                        </div>
                        <div v-if="!form.id" class="grid gap-2">
                            <p class="flex items-center gap-1.5 text-body font-semibold text-ink">
                                <Paperclip class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Format berkas yang diizinkan
                            </p>
                            <div class="flex flex-wrap gap-1.5">
                                <label
                                    v-for="mime in config.allowed_mimes"
                                    :key="mime"
                                    class="flex min-h-11 cursor-pointer items-center gap-2 rounded-pill border px-3 py-1.5 text-small font-medium transition-colors md:min-h-9"
                                    :class="
                                        form.allowed_mimes.includes(mime)
                                            ? 'border-primary bg-tag-blue-bg text-tag-blue-text'
                                            : 'border-input-border bg-surface text-ink-secondary'
                                    "
                                >
                                    <Checkbox
                                        :model-value="form.allowed_mimes.includes(mime)"
                                        :aria-label="`Izinkan ${mime}`"
                                        @update:model-value="toggleMime(mime)"
                                    />
                                    {{ mime }}
                                </label>
                            </div>
                        </div>
                        <FormField v-if="!form.id" label="Ukuran maksimal (KB)" for-id="task-max-size" :error="formErrors.max_size_kb">
                            <Input
                                id="task-max-size"
                                v-model.number="form.max_size_kb"
                                :icon="HardDrive"
                                required
                                min="100"
                                max="51200"
                                type="number"
                            />
                        </FormField>
            </form>
        </FormModal>

        <div class="grid gap-3">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Daftar Tugas" :icon="NotebookPen" />
                    <EmptyState
                        v-if="!tasks.length"
                        bare
                        :icon="NotebookPen"
                        title="Belum ada tugas"
                        description="Buat tugas untuk peserta setelah sesi pembelajaran disiapkan."
                    />

                    <div v-else class="space-y-3">
                        <article
                            v-for="task in tasks"
                            :key="task.id"
                            class="item-surface p-4"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="flex items-center gap-1.5 font-bold text-ink">
                                        <NotebookPen class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        {{ task.title }}
                                    </p>
                                    <p class="mt-1 flex flex-wrap items-center gap-1.5 text-small text-ink-muted">
                                        <Layers3 class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                        {{ task.activity_class?.name ?? 'Semua peserta aktif' }}
                                        · <CalendarDays class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />tenggat {{ formatDateTime(task.due_at) }}
                                    </p>
                                    <p
                                        v-if="isPastDue(task)"
                                        class="mt-1 inline-flex items-center gap-1 rounded-pill bg-tag-amber-bg px-2 py-0.5 text-tag text-tag-amber-text"
                                    >
                                        <TriangleAlert class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                        Lewat tenggat
                                    </p>
                                    <p
                                        v-if="task.grading_due_at"
                                        class="mt-1 flex items-center gap-1.5 text-small text-ink-muted"
                                    >
                                        <CalendarDays class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                        Tenggat penilaian:
                                        {{ formatDateTime(task.grading_due_at) }}
                                    </p>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <Link
                                        :href="`/panitia/kegiatan/${activity.id}/penilaian?task=${task.id}`"
                                        :class="
                                            buttonVariants({ variant: 'secondary', size: 'sm' })
                                        "
                                    >
                                        <ChartColumn class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Nilai
                                    </Link>
                                    <Button
                                        v-if="canManage"
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        @click="openEditForm(task)"
                                    >
                                        <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Ubah
                                    </Button>
                                    <Button
                                        v-if="canManage && (task.submissions_count ?? 0) === 0"
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="deleteTask(task)"
                                    >
                                        <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Hapus
                                    </Button>
                                </div>
                            </div>
                            <p class="mt-2 whitespace-pre-wrap text-body text-ink-secondary">
                                {{ task.instructions }}
                            </p>
                            <div class="mt-3 flex flex-wrap items-center gap-2 text-small">
                                <span
                                    class="inline-flex items-center gap-1 rounded-pill bg-tag-blue-bg px-2.5 py-1 font-semibold text-tag-blue-text"
                                >
                                    <Upload class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                    {{ task.submissions_count ?? 0 }} pengumpulan
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-pill bg-tag-blue-bg px-2.5 py-1 font-semibold text-tag-blue-text"
                                >
                                    <CircleCheck class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                    {{ task.graded_count ?? 0 }} sudah dinilai
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-pill border border-border bg-surface-soft px-2.5 py-1 text-ink-secondary"
                                >
                                    <Paperclip class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                    {{ (task.allowed_mimes ?? []).join(', ') || 'format default' }}
                                    · maks
                                    {{ Math.round((task.max_size_kb ?? 20480) / 1024) }} MB
                                </span>
                            </div>
                            <p
                                v-if="canManage && (task.submissions_count ?? 0) > 0"
                                class="mt-2 text-small text-ink-muted"
                            >
                                Tugas yang sudah memiliki pengumpulan tidak dapat dihapus (hanya instruksi/tenggat yang dapat diubah).
                            </p>
                        </article>
                    </div>
                </div>
            </Panel>
        </div>
    </div>
</template>
