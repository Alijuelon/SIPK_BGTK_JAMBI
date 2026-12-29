<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Ban, CalendarDays, ChevronLeft, ChevronRight, Database, Filter, Hash, Pencil, Plus, RotateCcw, Search, Trash2, Type } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type FieldDef = {
    name: string;
    label: string;
    type: 'text' | 'date' | 'select' | 'textarea' | 'checkbox' | 'file' | 'number';
    required?: boolean;
    nullable?: boolean;
    options?: string;
};
type ColumnDef = { key: string; label: string; option?: string };
type Option = { value: string | number; label: string };
type Meta = { label: string; description: string; columns: ColumnDef[]; fields: FieldDef[] };
type FilterDef = {
    key: string;
    label: string;
    type: 'select' | 'date';
    options?: Option[];
    placeholder?: string;
};

const props = defineProps<{
    table: string;
    tables?: Option[];
    meta: Meta;
    options: Record<string, Option[]>;
    items: Record<string, unknown>[];
    pagination: { page: number; total: number; per_page: number };
    query: Record<string, string>;
}>();

const editingId = ref<number | null>(null);
const formOpen = ref(false);
const filterKeys = [
    'q',
    'status',
    'type',
    'parent_id',
    'region_id',
    'education_level_id',
    'school_id',
    'employment_status',
    'rank_grade',
    'is_active',
    'valid_on',
] as const;
const filters = reactive<Record<string, string>>({});
const syncFilters = () => {
    for (const key of filterKeys) {
        filters[key] = props.query[key] ?? '';
    }
};
syncFilters();
watch(() => [props.table, props.query], syncFilters, { deep: true });

const errors = ref<Record<string, string>>({});
const processing = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);
const disableTarget = ref<Record<string, unknown> | null>(null);
const disabling = ref(false);
const deleteTarget = ref<Record<string, unknown> | null>(null);
const deleting = ref(false);

const form = reactive<Record<string, string | boolean | File | null>>({});

const nativeSelectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const statusOptions: Option[] = [
    { value: 'active', label: 'Aktif' },
    { value: 'inactive', label: 'Nonaktif' },
];

const tableFilterDefs = computed<FilterDef[]>(() => {
    const defs: FilterDef[] = [
        { key: 'status', label: 'Status', type: 'select', options: statusOptions, placeholder: 'Semua status' },
    ];

    if (props.table === 'regions') {
        defs.push(
            { key: 'type', label: 'Jenis wilayah', type: 'select', options: props.options.region_types ?? [], placeholder: 'Semua jenis' },
            { key: 'parent_id', label: 'Wilayah induk', type: 'select', options: props.options.regions ?? [], placeholder: 'Semua induk' },
        );
    } else if (props.table === 'schools') {
        defs.push(
            { key: 'region_id', label: 'Wilayah', type: 'select', options: props.options.regions ?? [], placeholder: 'Semua wilayah' },
            { key: 'education_level_id', label: 'Jenjang', type: 'select', options: props.options.education_levels ?? [], placeholder: 'Semua jenjang' },
        );
    } else if (props.table === 'gtk_profiles') {
        defs.push(
            { key: 'school_id', label: 'Sekolah', type: 'select', options: props.options.schools ?? [], placeholder: 'Semua sekolah' },
            { key: 'employment_status', label: 'Kepegawaian', type: 'select', options: props.options.employment_statuses ?? [], placeholder: 'Semua status' },
            { key: 'rank_grade', label: 'Pangkat/Golongan', type: 'select', options: props.options.rank_grades ?? [], placeholder: 'Semua golongan' },
        );
    } else if (props.table === 'sbm_rates' || props.table === 'tax_rules') {
        defs.push({ key: 'valid_on', label: 'Berlaku pada tanggal', type: 'date' });
    } else if (props.table === 'document_templates') {
        defs.push(
            { key: 'type', label: 'Jenis dokumen', type: 'select', options: props.options.template_types ?? [], placeholder: 'Semua jenis' },
            {
                key: 'is_active',
                label: 'Penggunaan',
                type: 'select',
                options: [
                    { value: '1', label: 'Aktif digunakan' },
                    { value: '0', label: 'Nonaktif' },
                ],
                placeholder: 'Semua penggunaan',
            },
        );
    }

    return defs;
});

const hasFilter = computed(() => filterKeys.some((key) => Boolean(filters[key])));

const buildFilterQuery = (extra?: Record<string, number>) => {
    const query: Record<string, string | number> = {};
    if (filters.q) query.q = filters.q;
    for (const def of tableFilterDefs.value) {
        if (filters[def.key]) query[def.key] = filters[def.key];
    }
    if (extra) Object.assign(query, extra);
    return query;
};

const blankForm = () => {
    const next: Record<string, string | boolean | File | null> = {};
    for (const field of props.meta.fields) {
        next[field.name] = field.type === 'checkbox' ? false : '';
    }
    return next;
};

const resetForm = () => {
    const blank = blankForm();
    for (const key of Object.keys(form)) delete form[key];
    Object.assign(form, blank);
    editingId.value = null;
    errors.value = {};
    if (fileInput.value) fileInput.value.value = '';
};

const openCreate = () => {
    resetForm();
    formOpen.value = true;
};

const setFormOpen = (open: boolean) => {
    formOpen.value = open;
    if (!open) resetForm();
};

const startEdit = (item: Record<string, unknown>) => {
    resetForm();
    editingId.value = Number(item.id);
    formOpen.value = true;
    for (const field of props.meta.fields) {
        const value = item[field.name];
        if (field.type === 'checkbox') {
            form[field.name] = Boolean(value);
        } else if (field.type === 'file') {
            form[field.name] = null;
        } else {
            form[field.name] = value === null || value === undefined ? '' : String(value);
        }
    }
};

const submit = () => {
    processing.value = true;
    errors.value = {};

    const payload = new FormData();
    for (const field of props.meta.fields) {
        const value = form[field.name];
        if (field.type === 'file') {
            if (value instanceof File) payload.append(field.name, value);
            continue;
        }
        if (field.type === 'checkbox') {
            payload.append(field.name, value ? '1' : '0');
            continue;
        }
        payload.append(field.name, (value as string) ?? '');
    }

    if (editingId.value) {
        payload.append('_method', 'patch');
    }

    const url = editingId.value
        ? `/super-admin/master/${props.table}/${editingId.value}`
        : `/super-admin/master/${props.table}`;

    router.post(url, payload, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            formOpen.value = false;
            resetForm();
        },
        onError: (e) => {
            errors.value = e as Record<string, string>;
        },
        onFinish: () => {
            processing.value = false;
        },
    });
};

const confirmDisable = () => {
    if (!disableTarget.value) return;
    disabling.value = true;
    router.patch(`/super-admin/master/${props.table}/${disableTarget.value.id}/disable`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            disableTarget.value = null;
        },
        onFinish: () => {
            disabling.value = false;
        },
    });
};

const confirmDelete = () => {
    if (!deleteTarget.value) return;
    deleting.value = true;
    router.delete(`/super-admin/master/${props.table}/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            deleteTarget.value = null;
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
};

const applySearch = () => {
    router.get(`/super-admin/master/${props.table}`, buildFilterQuery(), { preserveState: true, replace: true });
};

const resetFilter = () => {
    for (const key of filterKeys) {
        filters[key] = '';
    }
    router.get(`/super-admin/master/${props.table}`, {}, { preserveState: true, replace: true });
};

const goToPage = (page: number) => {
    router.get(`/super-admin/master/${props.table}`, buildFilterQuery({ page }), { preserveState: true });
};

const optionLabel = (key: string, value: unknown): string => {
    if (value === null || value === undefined || value === '') return '-';
    if (typeof value === 'boolean') return value ? 'Ya' : 'Tidak';
    const options = props.options[key] ?? [];
    const match = options.find((item) => String(item.value) === String(value));
    return match?.label ?? String(value);
};

const totalPages = computed(() => Math.max(1, Math.ceil(props.pagination.total / props.pagination.per_page)));
</script>

<template>
    <Head :title="`Master ${meta.label}`" />
    <div class="space-y-3">
        <PageHeader
            :title="`Master ${meta.label}`"
            :description="meta.description"
            :icon="Database"
        >
            <Button type="button" @click="openCreate">
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Tambah {{ meta.label }}
            </Button>
        </PageHeader>

        <div v-if="tables?.length" class="flex flex-wrap gap-2">
            <Link
                v-for="item in tables"
                :key="String(item.value)"
                :href="`/super-admin/master/${item.value}`"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-pill px-4 text-body font-semibold transition md:min-h-10"
                :class="table === String(item.value) ? 'bg-primary text-primary-foreground shadow-item' : 'border border-border bg-surface text-ink-secondary hover:bg-surface-soft'"
            >
                {{ item.label }}
            </Link>
        </div>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Saring data" :subtitle="`Filter ${meta.label.toLowerCase()} berdasarkan kata kunci dan kriteria.`" :icon="Filter" />
                <form class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end" @submit.prevent="applySearch">
                    <FormField label="Cari" for-id="search">
                        <Input id="search" v-model="filters.q" placeholder="Nama/kode..." :icon="Search" />
                    </FormField>
                    <FormField
                        v-for="def in tableFilterDefs"
                        :key="def.key"
                        :label="def.label"
                        :for-id="`filter-${def.key}`"
                    >
                        <InputIcon v-if="def.type === 'select'" :icon="Filter">
                            <select
                                :id="`filter-${def.key}`"
                                v-model="filters[def.key]"
                                :class="nativeSelectClass"
                            >
                                <option value="">{{ def.placeholder ?? 'Semua' }}</option>
                                <option
                                    v-for="option in def.options ?? []"
                                    :key="String(option.value)"
                                    :value="String(option.value)"
                                >
                                    {{ option.label }}
                                </option>
                            </select>
                        </InputIcon>
                        <Input
                            v-else
                            :id="`filter-${def.key}`"
                            v-model="filters[def.key]"
                            type="date"
                            :icon="CalendarDays"
                        />
                    </FormField>
                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" variant="secondary">
                            <Filter class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Terapkan
                        </Button>
                        <Button v-if="hasFilter" type="button" variant="ghost" @click="resetFilter">
                            <RotateCcw class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Reset
                        </Button>
                    </div>
                </form>
            </div>
        </Panel>

        <FormModal
            :open="formOpen"
            :title="editingId ? `Ubah data #${editingId}` : `Tambah ${meta.label}`"
            description="Isi kolom yang tersedia lalu simpan perubahan."
            form-id="master-form"
            size="lg"
            :processing="processing"
            :submit-label="editingId ? 'Simpan Perubahan' : 'Tambah'"
            @update:open="setFormOpen"
        >
            <form
                id="master-form"
                class="grid gap-3 sm:grid-cols-2"
                enctype="multipart/form-data"
                @submit.prevent="submit"
            >
                    <FormField
                        v-for="field in meta.fields"
                        :key="field.name"
                        :label="field.type === 'checkbox' ? undefined : field.label"
                        :for-id="`field-${field.name}`"
                        :required="field.required"
                        :error="errors[field.name]"
                        :class="[
                            field.type === 'textarea' ? 'sm:col-span-2' : '',
                            field.type === 'checkbox' ? 'flex flex-col justify-center' : '',
                        ]"
                    >
                        <InputIcon v-if="field.type === 'select'" :icon="Filter">
                            <select
                                :id="`field-${field.name}`"
                                :value="String(form[field.name] ?? '')"
                                :class="nativeSelectClass"
                                @change="form[field.name] = ($event.target as HTMLSelectElement).value"
                            >
                                <option v-if="field.nullable" value="">- Tidak ada -</option>
                                <option
                                    v-for="option in options[field.options ?? ''] ?? []"
                                    :key="String(option.value)"
                                    :value="String(option.value)"
                                >
                                    {{ option.label }}
                                </option>
                            </select>
                        </InputIcon>

                        <Textarea
                            v-else-if="field.type === 'textarea'"
                            :id="`field-${field.name}`"
                            :model-value="String(form[field.name] ?? '')"
                            rows="4"
                            class="font-mono text-small"
                            @update:model-value="
                                (value) => (form[field.name] = String(value))
                            "
                        />

                        <div
                            v-else-if="field.type === 'checkbox'"
                            class="flex min-h-11 items-center gap-2 md:min-h-10"
                        >
                            <Checkbox
                                :id="`field-${field.name}`"
                                :model-value="Boolean(form[field.name])"
                                @update:model-value="
                                    (value) => (form[field.name] = value === true)
                                "
                            />
                            <Label :for="`field-${field.name}`">
                                {{ field.label }}
                            </Label>
                        </div>

                        <input
                            v-else-if="field.type === 'file'"
                            :id="`field-${field.name}`"
                            ref="fileInput"
                            type="file"
                            class="block w-full cursor-pointer rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink file:mr-3 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1.5 file:text-body file:font-semibold file:text-primary"
                            @change="form[field.name] = (($event.target as HTMLInputElement).files?.[0] ?? null)"
                        />

                        <Input
                            v-else
                            :id="`field-${field.name}`"
                            :model-value="String(form[field.name] ?? '')"
                            :type="field.type === 'number' ? 'number' : field.type === 'date' ? 'date' : 'text'"
                            :icon="field.type === 'date' ? CalendarDays : field.type === 'number' ? Hash : Type"
                            @update:model-value="form[field.name] = String($event)"
                        />
                    </FormField>

            </form>
        </FormModal>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    :title="`Data ${meta.label}`"
                    :subtitle="`${pagination.total} data tersimpan`"
                    :icon="Database"
                />
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] border-collapse">
                        <thead>
                            <tr class="border-b border-border">
                                <th
                                    v-for="column in meta.columns"
                                    :key="column.key"
                                    scope="col"
                                    class="px-4 py-3 text-left text-table-head text-ink-secondary"
                                >
                                    {{ column.label }}
                                </th>
                                <th
                                    scope="col"
                                    class="px-4 py-3 text-right text-table-head text-ink-secondary"
                                >
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in items"
                                :key="String(item.id)"
                                class="border-b border-border transition-colors last:border-0 hover:bg-surface-soft"
                            >
                                <td
                                    v-for="column in meta.columns"
                                    :key="column.key"
                                    class="px-4 py-3 text-table-cell text-ink"
                                >
                                    {{ optionLabel(column.option ?? '', item[column.key]) }}
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-1">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="text-primary hover:bg-surface-soft"
                                            @click="startEdit(item)"
                                        >
                                            <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Ubah
                                        </Button>
                                        <Button
                                            v-if="item.status === 'active'"
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            @click="disableTarget = item"
                                        >
                                            <Ban class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Nonaktifkan
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            size="sm"
                                            @click="deleteTarget = item"
                                        >
                                            <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Hapus
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!items.length">
                                <td
                                    :colspan="meta.columns.length + 1"
                                    class="px-4 py-10 text-center text-body text-ink-muted"
                                >
                                    <span class="inline-flex items-center gap-2">
                                        <Database class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        Belum ada data {{ meta.label.toLowerCase() }}.
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div
                    v-if="pagination.total > pagination.per_page"
                    class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4 text-body"
                >
                    <span class="text-ink-secondary">
                        Total {{ pagination.total }} data
                    </span>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            variant="secondary"
                            size="sm"
                            :disabled="pagination.page <= 1"
                            @click="goToPage(pagination.page - 1)"
                        >
                            <ChevronLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Sebelumnya
                        </Button>
                        <Button
                            variant="secondary"
                            size="sm"
                            :disabled="pagination.page >= totalPages"
                            @click="goToPage(pagination.page + 1)"
                        >
                            Berikutnya
                            <ChevronRight class="size-4" stroke-width="1.75" aria-hidden="true" />
                        </Button>
                    </div>
                </div>
            </div>
        </Panel>
        <FormModal
            :open="disableTarget !== null"
            :title="`Nonaktifkan data ${meta.label}?`"
            :description="`Data ${String(disableTarget?.name ?? '')} tidak akan muncul dalam pilihan aktif baru.`"
            form-id="master-disable-form"
            submit-label="Ya, nonaktifkan"
            processing-label="Menonaktifkan..."
            destructive
            :processing="disabling"
            @update:open="disableTarget = $event ? disableTarget : null"
        >
            <form id="master-disable-form" @submit.prevent="confirmDisable" />
        </FormModal>

        <FormModal
            :open="deleteTarget !== null"
            :title="`Hapus permanen data ${meta.label}?`"
            :description="`Data ${String(deleteTarget?.name ?? '')} akan dihapus permanen. Penghapusan ditolak jika masih direferensikan data lain.`"
            form-id="master-delete-form"
            submit-label="Hapus permanen"
            processing-label="Menghapus..."
            destructive
            :processing="deleting"
            @update:open="deleteTarget = $event ? deleteTarget : null"
        >
            <form id="master-delete-form" @submit.prevent="confirmDelete" />
        </FormModal>
    </div>
</template>
