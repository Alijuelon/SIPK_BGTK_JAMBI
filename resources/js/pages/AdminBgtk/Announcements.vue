<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { CalendarDays, FileText, Megaphone, Pencil, Pin, Plus, Trash2, Type } from '@lucide/vue';
import { computed, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/date';
import { confirmAction } from '@/lib/confirm';

type Announcement = {
    id: number;
    title: string;
    category: string;
    summary: string;
    body?: string;
    status: string;
    pinned: boolean;
    published_at: string | null;
    created_at?: string | null;
};

const props = defineProps<{ announcements: Announcement[]; categories: string[] }>();

const page = usePage();
const errors = computed(() => page.props.errors as Record<string, string | undefined>);

const editingId = ref<number | null>(null);
const title = ref('');
const category = ref('Umum');
const summary = ref('');
const body = ref('');
const status = ref<'draft' | 'published'>('published');
const pinned = ref(false);
const formOpen = ref(false);
const processing = ref(false);
const deletingId = ref<number | null>(null);

const resetForm = () => {
    editingId.value = null;
    title.value = '';
    category.value = 'Umum';
    summary.value = '';
    body.value = '';
    status.value = 'published';
    pinned.value = false;
};

const openForm = (item?: Announcement) => {
    resetForm();
    if (item) {
        editingId.value = item.id;
        title.value = item.title;
        category.value = item.category;
        summary.value = item.summary;
        body.value = item.body ?? '';
        status.value = item.status === 'draft' ? 'draft' : 'published';
        pinned.value = Boolean(item.pinned);
    }
    formOpen.value = true;
};

const setFormOpen = (open: boolean) => {
    formOpen.value = open;
    if (!open) resetForm();
};

const submit = () => {
    if (processing.value) return;
    processing.value = true;

    const payload = {
        title: title.value,
        category: category.value,
        summary: summary.value,
        body: body.value,
        status: status.value,
        pinned: pinned.value,
    };

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            resetForm();
            formOpen.value = false;
        },
        onFinish: () => {
            processing.value = false;
        },
    };

    if (editingId.value !== null) {
        router.patch(`/admin-bgtk/announcements/${editingId.value}`, payload, options);
    } else {
        router.post('/admin-bgtk/announcements', payload, options);
    }
};

const destroy = async (item: Announcement) => {
    if (deletingId.value !== null) return;
    if (
        !(await confirmAction({
            title: 'Hapus pengumuman?',
            description: `Pengumuman "${item.title}" akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    ) {
        return;
    }
    deletingId.value = item.id;
    router.delete(`/admin-bgtk/announcements/${item.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deletingId.value = null;
        },
    });
};

const statusLabel = (value: string): string =>
    ({ published: 'Terbit', draft: 'Draf' })[value] ?? value;
</script>

<template>
    <Head title="Kelola Pengumuman" />
    <div class="space-y-3">
        <PageHeader
            title="Kelola Pengumuman"
            :icon="Megaphone"
            description="Tulis pengumuman untuk GTK dan publik, lalu terbitkan dari panel ini."
            back-href="/admin-bgtk"
        >
            <Button type="button" @click="openForm()">
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Tulis Pengumuman
            </Button>
        </PageHeader>

        <FormModal
            :open="formOpen"
            :title="editingId === null ? 'Tulis Pengumuman' : 'Ubah Pengumuman'"
            description="Judul, ringkasan, dan isi pengumuman wajib diisi."
            form-id="announcement-form"
            size="lg"
            :submit-label="editingId === null ? 'Simpan Pengumuman' : 'Simpan Perubahan'"
            :processing="processing"
            @update:open="setFormOpen"
        >
            <form id="announcement-form" class="grid gap-3" @submit.prevent="submit">
                <div class="grid gap-3 sm:grid-cols-2">
                    <FormField
                        label="Judul pengumuman"
                        for-id="announcement-title"
                        class="sm:col-span-2"
                        required
                        :error="errors.title"
                    >
                        <Input
                            id="announcement-title"
                            v-model="title"
                            :icon="Type"
                            required
                            placeholder="Judul pengumuman"
                        />
                    </FormField>
                    <FormField
                        label="Kategori"
                        for-id="announcement-category"
                        required
                        :error="errors.category"
                    >
                        <Select v-model="category">
                            <SelectTrigger id="announcement-category" class="w-full">
                                <SelectValue placeholder="Pilih kategori" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="item in props.categories" :key="item" :value="item">
                                    {{ item }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField
                        label="Ringkasan"
                        for-id="announcement-summary"
                        required
                        :error="errors.summary"
                    >
                        <Input
                            id="announcement-summary"
                            v-model="summary"
                            :icon="FileText"
                            required
                            placeholder="Ringkasan"
                        />
                    </FormField>
                </div>
                <FormField
                    label="Isi pengumuman"
                    for-id="announcement-body"
                    required
                    :error="errors.body"
                >
                    <Textarea
                        id="announcement-body"
                        v-model="body"
                        required
                        rows="5"
                        placeholder="Isi pengumuman"
                    />
                </FormField>
                <div class="grid gap-3 sm:grid-cols-2 sm:items-end">
                    <FormField label="Status" for-id="announcement-status" :error="errors.status">
                        <Select
                            :model-value="status"
                            @update:model-value="
                                (value) =>
                                    (status =
                                        value === 'draft'
                                            ? 'draft'
                                            : 'published')
                            "
                        >
                            <SelectTrigger id="announcement-status" class="w-full">
                                <SelectValue placeholder="Pilih status" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="published">Terbitkan</SelectItem>
                                <SelectItem value="draft">Draft</SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>
                    <div class="flex min-h-11 items-center gap-2 md:min-h-10">
                        <Checkbox
                            id="announcement-pinned"
                            :model-value="pinned"
                            @update:model-value="
                                (value) => (pinned = value === true)
                            "
                        />
                        <Label for="announcement-pinned">Sematkan</Label>
                    </div>
                </div>
            </form>
        </FormModal>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Daftar Pengumuman"
                    :icon="Megaphone"
                    :subtitle="`${props.announcements.length} pengumuman tersimpan`"
                />
                <div v-if="props.announcements.length" class="space-y-3">
                    <div
                        v-for="a in props.announcements"
                        :key="a.id"
                        class="soft-inner p-4"
                    >
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="flex min-w-0 items-center gap-1.5 font-bold text-ink">
                                        <Megaphone class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        <span class="break-words">{{ a.title }}</span>
                                    </p>
                                    <TagChip v-if="a.pinned" tone="blue">
                                        <Pin class="size-3.5" stroke-width="2" aria-hidden="true" />
                                        Disematkan
                                    </TagChip>
                                    <StatusPill
                                        :label="statusLabel(a.status)"
                                        :tone="a.status === 'published' ? 'green' : 'slate'"
                                    />
                                </div>
                                <p class="mt-1 text-body text-ink-secondary">
                                    {{ a.summary }}
                                </p>
                                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-small text-ink-muted">
                                    <span class="inline-flex items-center gap-1">
                                        <FileText class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        {{ a.category }}
                                    </span>
                                    <span class="inline-flex items-center gap-1">
                                        <CalendarDays class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        {{ formatDateTime(a.published_at ?? a.created_at) }}
                                    </span>
                                </div>
                            </div>
                            <div class="grid shrink-0 grid-cols-2 gap-2 sm:flex sm:items-center">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    :disabled="deletingId !== null"
                                    @click="openForm(a)"
                                >
                                    <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Ubah
                                </Button>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    :disabled="deletingId === a.id"
                                    @click="destroy(a)"
                                >
                                    <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    {{ deletingId === a.id ? 'Menghapus...' : 'Hapus' }}
                                </Button>
                            </div>
                        </div>
                    </div>
                </div>
                <EmptyState
                    v-else
                    bare
                    :icon="Megaphone"
                    title="Belum ada pengumuman"
                    description="Pengumuman yang Anda simpan akan tampil di sini."
                />
            </div>
        </Panel>
    </div>
</template>
