<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    CircleCheck,
    Eye,
    Filter,
    ListChecks,
    MapPin,
    Pencil,
    Plus,
    RotateCcw,
    Search,
    Send,
    SlidersHorizontal,
    Trash2,
    UsersRound,
} from '@lucide/vue';
import type { TagTone } from '@/components/TagChip.vue';
import DummyFillButton from '@/components/DummyFillButton.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputError from '@/components/InputError.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { alertAction, confirmAction } from '@/lib/confirm';

type Option = { value: string; label: string };
type ActivityRow = {
    id: number;
    code: string | null;
    title: string;
    type: string;
    mode: string;
    location: string;
    starts_at: string;
    ends_at: string;
    quota: number;
    status: string;
    approval_status: string;
    budget_validated_at: string | null;
    return_reason: string | null;
    committees_count?: number;
    applications_count?: number;
    creator?: { id: string; name: string } | null;
};

const props = defineProps<{
    activities: ActivityRow[];
    pagination: { page: number; total: number; per_page: number };
    filters: {
        q: string;
        status: string;
        type?: string;
        mode?: string;
        level?: string;
        region?: string;
        gtk_type?: string;
        registration_mode?: string;
    };
    statuses: string[];
    filterOptions?: {
        types: string[];
        modes: string[];
        levels: Option[];
        regions: string[];
        gtk_types: string[];
        registration_modes: Option[];
    };
}>();

const page = usePage();
const filterKeys = [
    'q',
    'status',
    'type',
    'mode',
    'level',
    'region',
    'gtk_type',
    'registration_mode',
] as const;
const filterForm = reactive<Record<string, string>>({});
const syncFilters = () => {
    for (const key of filterKeys) {
        filterForm[key] = props.filters[key] ?? '';
    }
};
syncFilters();
watch(() => props.filters, syncFilters, { deep: true });

const hasFilter = computed(() =>
    filterKeys.some((key) => Boolean(filterForm[key])),
);
const activeAdvancedCount = computed(
    () =>
        (
            [
                'type',
                'mode',
                'level',
                'region',
                'gtk_type',
                'registration_mode',
            ] as const
        ).filter((key) => Boolean(filterForm[key])).length,
);
const filterOpen = ref(false);
const deleting = ref<number | null>(null);
const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const statusLabel = (value: string): string =>
    ({
        draft: 'Draf',
        pending_approval: 'Menunggu Persetujuan',
        approved: 'Disetujui',
        open: 'Dibuka',
        ongoing: 'Berjalan',
        completed: 'Selesai',
        archived: 'Diarsipkan',
        returned: 'Dikembalikan',
    })[value] ?? value;

const displayStatus = (activity: ActivityRow): string =>
    activity.approval_status === 'draft'
        ? activity.status
        : activity.approval_status;

const statusTone = (value: string): TagTone =>
    value === 'pending_approval'
        ? 'amber'
        : ['open', 'ongoing', 'approved'].includes(value)
          ? 'green'
          : value === 'draft'
            ? 'slate'
            : 'blue';

const buildFilterQuery = (extra?: Record<string, number>) => {
    const query: Record<string, string | number> = {};
    for (const key of filterKeys) {
        if (filterForm[key]) query[key] = filterForm[key];
    }
    if (extra) Object.assign(query, extra);
    return query;
};

const applyFilter = () => {
    filterOpen.value = false;
    router.get('/admin-bgtk/activities', buildFilterQuery(), {
        preserveState: true,
        replace: true,
    });
};

const resetFilter = () => {
    filterOpen.value = false;
    for (const key of filterKeys) {
        filterForm[key] = '';
    }
    router.get(
        '/admin-bgtk/activities',
        {},
        { preserveState: true, replace: true },
    );
};

const goToPage = (next: number) => {
    router.get('/admin-bgtk/activities', buildFilterQuery({ page: next }), {
        preserveState: true,
    });
};

const submitActivity = async (activity: ActivityRow) => {
    if (!activity.budget_validated_at) {
        await alertAction('Validasi keuangan wajib dilakukan sebelum kegiatan dapat diajukan ke Kasubbag.', 'Pengajuan belum dapat dilakukan');
        return;
    }
    if (
        !(await confirmAction({
            title: 'Ajukan kegiatan ke Kasubbag?',
            description: `Kegiatan "${activity.title}" akan dikirim ke Kasubbag untuk persetujuan.`,
            confirmLabel: 'Ajukan kegiatan',
        }))
    )
        return;
    router.post(
        `/admin-bgtk/activities/${activity.id}/submit`,
        {},
        {
            preserveScroll: true,
            onError: () => window.scrollTo({ top: 0, behavior: 'smooth' }),
        },
    );
};

const deleteActivity = async (activity: ActivityRow) => {
    if (
        !(await confirmAction({
            title: 'Hapus draf kegiatan?',
            description: `Draf kegiatan "${activity.title}" akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    ) {
        return;
    }
    deleting.value = activity.id;
    router.delete(`/admin-bgtk/activities/${activity.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = null;
        },
    });
};

const totalPages = computed(() =>
    Math.max(1, Math.ceil(props.pagination.total / props.pagination.per_page)),
);
const errors = computed(
    () => page.props.errors as Record<string, string | undefined>,
);
const submitErrors = computed(() =>
    Object.entries(errors.value)
        .filter(([key, message]) => key !== 'q' && Boolean(message))
        .map(([, message]) => message as string),
);
const formatScheduleDate = (value: string): string =>
    new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(value));
</script>

<template>
    <Head title="Kegiatan" />
    <div class="space-y-3">
        <PageHeader
            title="Kegiatan"
            :icon="CalendarDays"
            description="Kelola kegiatan, sasaran, syarat, panitia, lalu ajukan ke Kasubbag untuk disetujui."
        >
            <DummyFillButton scope="admin_bgtk" menu="kegiatan" label="Kegiatan" />
            <Link
                href="/admin-bgtk/activities/create"
                class="text-body inline-flex min-h-11 items-center gap-1.5 rounded-pill bg-primary px-5 font-semibold text-primary-foreground shadow-item transition hover:bg-primary/90"
            >
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Tambah Kegiatan
            </Link>
        </PageHeader>

        <div
            v-if="submitErrors.length"
            class="text-body rounded-input border border-danger/30 bg-tag-red-bg px-4 py-3 text-danger"
            role="alert"
        >
            <ul class="list-disc space-y-1 pl-5">
                <li v-for="(message, index) in submitErrors" :key="index">
                    {{ message }}
                </li>
            </ul>
        </div>

        <Panel>
            <form class="card-surface !p-3" @submit.prevent="applyFilter">
                <div
                    class="grid gap-2 sm:grid-cols-[1fr_220px_auto] sm:items-end"
                >
                    <FormField label="Cari" for-id="q">
                        <Input
                            id="q"
                            v-model="filterForm.q"
                            :icon="Search"
                            placeholder="Judul, kode, atau lokasi..."
                        />
                    </FormField>
                    <FormField label="Status" for-id="status">
                        <InputIcon :icon="CircleCheck">
                            <select
                                id="status"
                                v-model="filterForm.status"
                                :class="selectClass"
                            >
                                <option value="">Semua status</option>
                                <option
                                    v-for="status in statuses"
                                    :key="status"
                                    :value="status"
                                >
                                    {{ statusLabel(status) }}
                                </option>
                            </select>
                        </InputIcon>
                    </FormField>
                    <div class="flex flex-wrap gap-2 sm:pb-0.5">
                        <Button
                            type="button"
                            variant="secondary"
                            @click="filterOpen = true"
                        >
                            <SlidersHorizontal
                                class="size-4"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Filter{{
                                activeAdvancedCount
                                    ? ` (${activeAdvancedCount})`
                                    : ''
                            }}
                        </Button>
                        <Button type="submit" variant="secondary">
                            <Search
                                class="size-4"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Terapkan
                        </Button>
                        <Button
                            v-if="hasFilter"
                            type="button"
                            variant="ghost"
                            @click="resetFilter"
                        >
                            <RotateCcw
                                class="size-4"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Reset
                        </Button>
                    </div>
                </div>
            </form>
        </Panel>

        <FormModal
            :open="filterOpen"
            title="Filter Kegiatan"
            description="Saring daftar kegiatan berdasarkan jenis, moda, jenjang, wilayah, dan sasaran."
            form-id="activity-filter-form"
            submit-label="Terapkan Filter"
            size="lg"
            @update:open="filterOpen = $event"
        >
            <form
                id="activity-filter-form"
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="applyFilter"
            >
                <FormField label="Jenis" for-id="filter-type">
                    <InputIcon :icon="Filter">
                        <select
                            id="filter-type"
                            v-model="filterForm.type"
                            :class="selectClass"
                        >
                            <option value="">Semua jenis</option>
                            <option
                                v-for="item in filterOptions?.types ?? []"
                                :key="item"
                                :value="item"
                            >
                                {{ item }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Moda" for-id="filter-mode">
                    <InputIcon :icon="Filter">
                        <select
                            id="filter-mode"
                            v-model="filterForm.mode"
                            :class="selectClass"
                        >
                            <option value="">Semua moda</option>
                            <option
                                v-for="item in filterOptions?.modes ?? []"
                                :key="item"
                                :value="item"
                            >
                                {{ item }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Jenjang" for-id="filter-level">
                    <InputIcon :icon="Filter">
                        <select
                            id="filter-level"
                            v-model="filterForm.level"
                            :class="selectClass"
                        >
                            <option value="">Semua jenjang</option>
                            <option
                                v-for="item in filterOptions?.levels ?? []"
                                :key="item.value"
                                :value="item.value"
                            >
                                {{ item.label }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Wilayah" for-id="filter-region">
                    <InputIcon :icon="MapPin">
                        <select
                            id="filter-region"
                            v-model="filterForm.region"
                            :class="selectClass"
                        >
                            <option value="">Semua wilayah</option>
                            <option
                                v-for="item in filterOptions?.regions ?? []"
                                :key="item"
                                :value="item"
                            >
                                {{ item }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Sasaran GTK" for-id="filter-gtk-type">
                    <InputIcon :icon="UsersRound">
                        <select
                            id="filter-gtk-type"
                            v-model="filterForm.gtk_type"
                            :class="selectClass"
                        >
                            <option value="">Semua jenis GTK</option>
                            <option
                                v-for="item in filterOptions?.gtk_types ?? []"
                                :key="item"
                                :value="item"
                            >
                                {{ item }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField
                    label="Jalur pendaftaran"
                    for-id="filter-registration-mode"
                >
                    <InputIcon :icon="Filter">
                        <select
                            id="filter-registration-mode"
                            v-model="filterForm.registration_mode"
                            :class="selectClass"
                        >
                            <option value="">Semua jalur</option>
                            <option
                                v-for="item in filterOptions?.registration_modes ??
                                []"
                                :key="item.value"
                                :value="item.value"
                            >
                                {{ item.label }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
            </form>
            <template #footer>
                <Button
                    v-if="hasFilter"
                    type="button"
                    variant="ghost"
                    @click="resetFilter"
                >
                    <RotateCcw
                        class="size-4"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Reset Semua
                </Button>
            </template>
        </FormModal>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Daftar Kegiatan"
                    :icon="ListChecks"
                    :subtitle="`${pagination.total} kegiatan ditemukan`"
                />

                <div
                    v-if="activities.length"
                    class="mt-3 overflow-x-auto rounded-inner border border-border"
                    tabindex="0"
                    role="region"
                    aria-label="Tabel daftar kegiatan, geser untuk melihat kolom lainnya"
                >
                    <table
                        class="text-small w-full min-w-[1000px] table-fixed border-collapse text-left"
                    >
                        <colgroup>
                            <col class="w-[27%]" />
                            <col class="w-[14%]" />
                            <col class="w-[19%]" />
                            <col class="w-[12%]" />
                            <col class="w-[28%]" />
                        </colgroup>
                        <thead
                            class="text-table-head bg-surface-soft text-ink-secondary"
                        >
                            <tr>
                                <th scope="col" class="px-3 py-3 font-semibold">
                                    Kegiatan
                                </th>
                                <th scope="col" class="px-3 py-3 font-semibold">
                                    Jenis dan moda
                                </th>
                                <th scope="col" class="px-3 py-3 font-semibold">
                                    Pelaksanaan
                                </th>
                                <th scope="col" class="px-3 py-3 font-semibold">
                                    Status
                                </th>
                                <th scope="col" class="px-3 py-3 font-semibold">
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="activity in activities"
                                :key="activity.id"
                                class="align-top transition-colors hover:bg-surface-soft/70"
                            >
                                <td class="px-3 py-3">
                                    <Link
                                        :href="`/admin-bgtk/activities/${activity.id}`"
                                        class="font-semibold text-ink underline-offset-2 hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                                    >
                                        {{ activity.title }}
                                    </Link>
                                    <p
                                        class="text-small mt-1 text-ink-secondary"
                                    >
                                        {{ activity.code ?? 'Tanpa kode' }}
                                    </p>
                                    <p
                                        class="text-small mt-1 text-ink-secondary"
                                    >
                                        {{ activity.location }}
                                    </p>
                                    <p
                                        v-if="activity.return_reason"
                                        class="text-small mt-1 max-w-xs text-danger"
                                    >
                                        Catatan pengembalian:
                                        {{ activity.return_reason }}
                                    </p>
                                </td>
                                <td class="px-3 py-3">
                                    <span class="font-medium text-ink">{{
                                        activity.type
                                    }}</span>
                                    <span class="block text-ink-secondary">{{
                                        activity.mode
                                    }}</span>
                                </td>
                                <td class="px-3 py-3 whitespace-nowrap">
                                    <span class="font-medium text-ink">{{
                                        formatScheduleDate(activity.starts_at)
                                    }}</span>
                                    <span class="mx-1 text-ink-muted"
                                        >hingga</span
                                    >
                                    <span class="text-ink-secondary">{{
                                        formatScheduleDate(activity.ends_at)
                                    }}</span>
                                </td>
                                <td class="px-3 py-3">
                                    <TagChip
                                        :tone="
                                            statusTone(displayStatus(activity))
                                        "
                                        >{{
                                            statusLabel(displayStatus(activity))
                                        }}</TagChip
                                    >
                                </td>
                                <td class="px-3 py-3">
                                    <div
                                        class="flex min-w-0 flex-col items-stretch gap-2"
                                    >
                                        <Link
                                            :href="`/admin-bgtk/activities/${activity.id}`"
                                            class="text-button inline-flex min-h-11 w-full shrink-0 items-center justify-start gap-1.5 rounded-button border border-border bg-surface px-3 font-semibold whitespace-nowrap text-ink transition hover:bg-surface-soft active:bg-surface-soft md:min-h-10"
                                        >
                                            <Eye
                                                class="size-4"
                                                stroke-width="1.75"
                                                aria-hidden="true"
                                            />
                                            Detail
                                        </Link>
                                        <Link
                                            v-if="
                                                activity.status === 'draft' &&
                                                activity.approval_status ===
                                                    'draft'
                                            "
                                            :href="`/admin-bgtk/activities/${activity.id}/edit`"
                                            class="text-button inline-flex min-h-11 w-full shrink-0 items-center justify-start gap-1.5 rounded-button border border-border bg-surface px-3 font-semibold whitespace-nowrap text-ink transition hover:bg-surface-soft active:bg-surface-soft md:min-h-10"
                                        >
                                            <Pencil
                                                class="size-4"
                                                stroke-width="1.75"
                                                aria-hidden="true"
                                            />
                                            Ubah
                                        </Link>
                                        <Button
                                            v-if="
                                                activity.status === 'draft' &&
                                                activity.approval_status ===
                                                    'draft'
                                            "
                                            type="button"
                                            size="sm"
                                            class="w-full shrink-0 justify-start whitespace-nowrap"
                                            @click="submitActivity(activity)"
                                        >
                                            <Send
                                                class="size-4"
                                                stroke-width="1.75"
                                                aria-hidden="true"
                                            />
                                            Ajukan ke Kasubbag
                                        </Button>
                                        <Button
                                            v-if="
                                                activity.status === 'draft' &&
                                                activity.approval_status ===
                                                    'draft'
                                            "
                                            type="button"
                                            variant="destructive"
                                            size="sm"
                                            class="w-full shrink-0 justify-start whitespace-nowrap active:opacity-80 disabled:cursor-not-allowed disabled:opacity-60"
                                            :disabled="deleting === activity.id"
                                            @click="deleteActivity(activity)"
                                        >
                                            <Trash2
                                                class="size-4"
                                                stroke-width="1.75"
                                                aria-hidden="true"
                                            />
                                            {{
                                                deleting === activity.id
                                                    ? 'Menghapus...'
                                                    : 'Hapus'
                                            }}
                                        </Button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <EmptyState
                    v-else
                    bare
                    :icon="CalendarDays"
                    title="Belum ada kegiatan"
                    description='Klik "Tambah Kegiatan" untuk membuat draf baru.'
                />

                <div
                    v-if="pagination.total > pagination.per_page"
                    class="text-body mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4"
                >
                    <span class="text-ink-secondary">
                        Total {{ pagination.total }} kegiatan
                    </span>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            variant="secondary"
                            size="sm"
                            :disabled="pagination.page <= 1"
                            @click="goToPage(pagination.page - 1)"
                        >
                            <ChevronLeft
                                class="size-4"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Sebelumnya
                        </Button>
                        <Button
                            variant="secondary"
                            size="sm"
                            :disabled="pagination.page >= totalPages"
                            @click="goToPage(pagination.page + 1)"
                        >
                            Berikutnya
                            <ChevronRight
                                class="size-4"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                        </Button>
                    </div>
                </div>
            </div>
        </Panel>
        <InputError :message="errors.q" />
    </div>
</template>
