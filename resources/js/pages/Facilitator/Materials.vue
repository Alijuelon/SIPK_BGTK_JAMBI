<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import {
    BookOpen,
    ChartColumn,
    Download,
    FileText,
    FolderOpen,
    Layers3,
    RefreshCw,
    Trash2,
    Type,
    Upload,
} from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/date';
import { confirmAction } from '@/lib/confirm';

type MaterialRow = {
    id: number;
    material_type: string;
    title: string;
    description: string | null;
    mime: string;
    size: number;
    created_at: string | null;
};

const props = defineProps<{
    session: { id: number; activity_id: number; activity_class_id: number | null; title: string };
    materials: MaterialRow[];
    readOnly?: boolean;
    config: { allowed_mimes: string[]; max_size_kb: number };
    workspace?: 'fasilitator' | 'panitia';
    embedded?: boolean;
}>();

const isPanitia = props.workspace === 'panitia';
const basePath = isPanitia ? '/panitia' : '/fasilitator';
const backHref = isPanitia
    ? `/panitia/kegiatan/${props.session.activity_id}?menu=pembelajaran`
    : `/fasilitator/kelas/${props.session.activity_id}${props.session.activity_class_id ? `/${props.session.activity_class_id}` : ''}`;

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const fileClass =
    'block w-full rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink outline-none file:mr-3 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1.5 file:text-body file:font-semibold file:text-ink focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35';

const uploadForm = reactive({ title: '', description: '', material_type: 'materi' });
const file = ref<File | null>(null);
const busy = ref(false);
const errors = ref<Record<string, string>>({});
const uploadOpen = ref(false);
const replaceOpen = ref(false);
const replaceTarget = ref<MaterialRow | null>(null);
const replaceTitle = ref('');
const replaceFile = ref<File | null>(null);

const openUpload = () => {
    uploadForm.title = '';
    uploadForm.description = '';
    uploadForm.material_type = 'materi';
    file.value = null;
    errors.value = {};
    uploadOpen.value = true;
};

const typeLabels: Record<string, string> = { materi: 'Materi', bahan_tayang: 'Bahan Tayang' };

const formatSize = (bytes?: number | null): string => {
    if (!bytes) return '-';
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${Math.round((bytes / 1024 / 1024) * 10) / 10} MB`;
};

const acceptAttr = props.config.allowed_mimes.map((m) => `.${m}`).join(',');

const pickFile = (event: Event) => {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    errors.value = {};
};

const upload = () => {
    if (!file.value || busy.value) return;
    const form = new FormData();
    form.append('title', uploadForm.title);
    form.append('description', uploadForm.description);
    form.append('material_type', uploadForm.material_type);
    form.append('file', file.value);
    busy.value = true;
    router.post(`${basePath}/sesi/${props.session.id}/materi`, form, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            uploadForm.title = '';
            uploadForm.description = '';
            uploadForm.material_type = 'materi';
            file.value = null;
            errors.value = {};
            uploadOpen.value = false;
        },
        onError: (err) => {
            errors.value = err as Record<string, string>;
        },
        onFinish: () => {
            busy.value = false;
        },
    });
};

const startReplace = (material: MaterialRow) => {
    replaceTarget.value = material;
    replaceTitle.value = material.title;
    replaceFile.value = null;
    errors.value = {};
    replaceOpen.value = true;
};

const cancelReplace = () => {
    replaceOpen.value = false;
    replaceTarget.value = null;
    replaceFile.value = null;
    errors.value = {};
};

const replace = (material: MaterialRow) => {
    if (!replaceFile.value || busy.value) return;
    const form = new FormData();
    form.append('_method', 'patch');
    form.append('title', replaceTitle.value || material.title);
    form.append('description', material.description ?? '');
    form.append('material_type', material.material_type);
    form.append('file', replaceFile.value);
    busy.value = true;
    router.post(`${basePath}/sesi/${props.session.id}/materi/${material.id}`, form, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            cancelReplace();
            errors.value = {};
        },
        onError: (err) => {
            errors.value = err as Record<string, string>;
        },
        onFinish: () => {
            busy.value = false;
        },
    });
};

const destroy = async (material: MaterialRow) => {
    if (
        !(await confirmAction({
            title: 'Hapus materi?',
            description: `Materi "${material.title}" akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`${basePath}/sesi/${props.session.id}/materi/${material.id}`, { preserveScroll: true });
};
</script>

<template>
    <Head v-if="!props.embedded" title="Materi Sesi" />
    <div>
        <PageHeader
            title="Materi Pembelajaran"
            :description="session.title"
            :icon="BookOpen"
            :back-href="props.embedded ? undefined : backHref"
        >
            <Link
                v-if="!props.embedded"
                :href="`${basePath}/kegiatan/${session.activity_id}/rekap-nilai`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <ChartColumn class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                Rekap Nilai
            </Link>
            <Button v-if="!readOnly" type="button" size="sm" @click="openUpload">
                <Upload class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                Unggah Materi
            </Button>
        </PageHeader>

        <FormModal
            :open="uploadOpen"
            title="Unggah Materi"
            :description="`Format: ${config.allowed_mimes.join(', ')} · maks ${Math.round(config.max_size_kb / 1024)} MB.`"
            form-id="material-upload-form"
            size="lg"
            submit-label="Unggah Materi"
            processing-label="Mengunggah..."
            :processing="busy"
            :submit-disabled="!file"
            @update:open="uploadOpen = $event"
        >
            <form id="material-upload-form" class="grid gap-3" @submit.prevent="upload">
                        <FormField label="Judul" for-id="material-title">
                            <Input
                                id="material-title"
                                v-model="uploadForm.title"
                                required
                                maxlength="200"
                                type="text"
                                :icon="Type"
                            />
                        </FormField>
                        <FormField
                            label="Deskripsi (opsional)"
                            for-id="material-description"
                        >
                            <Textarea
                                id="material-description"
                                v-model="uploadForm.description"
                                rows="2"
                                maxlength="2000"
                            />
                        </FormField>
                        <FormField label="Jenis" for-id="material-type">
                            <InputIcon :icon="Layers3">
                                <select
                                    id="material-type"
                                    v-model="uploadForm.material_type"
                                    :class="selectClass"
                                >
                                    <option value="materi">Materi</option>
                                    <option value="bahan_tayang">Bahan Tayang</option>
                                </select>
                            </InputIcon>
                        </FormField>
                        <FormField label="Berkas" for-id="material-file">
                            <input
                                id="material-file"
                                required
                                type="file"
                                :accept="acceptAttr"
                                :class="fileClass"
                                @change="pickFile"
                            />
                        </FormField>
                        <p
                            v-if="errors.file"
                            class="text-small font-semibold text-danger"
                            role="alert"
                        >
                            {{ errors.file }}
                        </p>
            </form>
        </FormModal>

        <div class="grid gap-3">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Daftar Materi" :icon="FolderOpen" />
                    <EmptyState
                        v-if="!materials.length"
                        bare
                        title="Belum ada materi"
                        description="Unggah materi atau bahan tayang untuk sesi ini agar peserta dapat mengunduhnya."
                        :icon="BookOpen"
                    />

                    <div v-else class="space-y-3">
                        <article
                            v-for="material in materials"
                            :key="material.id"
                            class="item-surface p-4"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="flex items-center gap-1.5 font-bold text-ink">
                                        <FileText
                                            class="size-4 shrink-0 text-ink-muted"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        <span>{{ material.title }}</span>
                                    </p>
                                    <p class="mt-1 text-small text-ink-muted">
                                        {{ typeLabels[material.material_type] ?? material.material_type }}
                                        · {{ formatSize(material.size) }} · diunggah
                                        {{ formatDateTime(material.created_at) }}
                                    </p>
                                    <p
                                        v-if="material.description"
                                        class="mt-2 text-body text-ink-secondary"
                                    >
                                        {{ material.description }}
                                    </p>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <a
                                        :href="`${basePath}/sesi/${session.id}/materi/${material.id}`"
                                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                    >
                                        <Download class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        Unduh
                                    </a>
                                    <Button
                                        v-if="!readOnly"
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        @click="startReplace(material)"
                                    >
                                        <RefreshCw class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        Ganti
                                    </Button>
                                    <Button
                                        v-if="!readOnly"
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="destroy(material)"
                                    >
                                        <Trash2 class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        Hapus
                                    </Button>
                                </div>
                            </div>

                        </article>
                    </div>
                </div>
            </Panel>
        </div>

        <FormModal
            :open="replaceOpen"
            :title="`Ganti berkas: ${replaceTarget?.title ?? ''}`"
            description="Unggah berkas pengganti. Judul dapat disesuaikan sebelum disimpan."
            form-id="material-replace-form"
            submit-label="Simpan Penggantian"
            processing-label="Menyimpan..."
            :processing="busy"
            :submit-disabled="!replaceFile"
            @update:open="(open) => (open ? replaceOpen = true : cancelReplace())"
        >
            <form id="material-replace-form" class="grid gap-3" @submit.prevent="replaceTarget && replace(replaceTarget)">
                <FormField label="Judul" for-id="replace-title">
                    <Input id="replace-title" v-model="replaceTitle" type="text" maxlength="200" :icon="Type" />
                </FormField>
                <FormField label="Berkas pengganti" for-id="replace-file">
                    <input
                        id="replace-file"
                        required
                        type="file"
                        :accept="acceptAttr"
                        :class="fileClass"
                        @change="replaceFile = ($event.target as HTMLInputElement).files?.[0] ?? null"
                    />
                </FormField>
                <p v-if="errors.file" class="text-small font-semibold text-danger" role="alert">
                    {{ errors.file }}
                </p>
            </form>
        </FormModal>
    </div>
</template>
