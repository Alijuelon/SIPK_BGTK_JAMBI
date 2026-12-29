<script setup lang="ts">
import {
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
    ChevronsUpDown,
    Inbox,
    Search,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';

export type DataTableColumn = {
    key: string;
    label: string;
    sortable?: boolean;
    align?: 'left' | 'right' | 'center';
    class?: string;
};

export type DataTableRow = Record<string, unknown>;

const props = withDefaults(
    defineProps<{
        columns: DataTableColumn[];
        rows: DataTableRow[];
        rowKey?: string;
        title?: string;
        subtitle?: string;
        searchable?: boolean;
        searchPlaceholder?: string;
        selectable?: boolean;
        pageSize?: number;
        emptyTitle?: string;
        emptyDescription?: string;
        mobileTable?: boolean;
    }>(),
    {
        rowKey: 'id',
        searchable: true,
        searchPlaceholder: 'Cari data...',
        selectable: false,
        pageSize: 10,
        emptyTitle: 'Belum ada data',
        emptyDescription: 'Data akan tampil di sini setelah tersedia.',
        mobileTable: false,
    },
);

const emit = defineEmits<{
    (e: 'selectionChange', keys: Array<string | number>): void;
}>();

const search = ref('');
const sortKey = ref<string | null>(null);
const sortDir = ref<'asc' | 'desc'>('asc');
const page = ref(1);
const selected = ref<Array<string | number>>([]);

const rowId = (row: DataTableRow, index: number): string | number => {
    const value = row[props.rowKey];
    if (typeof value === 'string' || typeof value === 'number') return value;
    return index;
};

const filtered = computed(() => {
    const query = search.value.trim().toLowerCase();
    if (!query) return props.rows;
    return props.rows.filter((row) =>
        props.columns.some((column) =>
            String(row[column.key] ?? '')
                .toLowerCase()
                .includes(query),
        ),
    );
});

const sorted = computed(() => {
    if (!sortKey.value) return filtered.value;
    const key = sortKey.value;
    const direction = sortDir.value === 'asc' ? 1 : -1;
    return [...filtered.value].sort((a, b) => {
        const left = a[key];
        const right = b[key];
        if (typeof left === 'number' && typeof right === 'number') {
            return (left - right) * direction;
        }
        return (
            String(left ?? '').localeCompare(String(right ?? ''), 'id', {
                numeric: true,
                sensitivity: 'base',
            }) * direction
        );
    });
});

const total = computed(() => sorted.value.length);
const totalPages = computed(() =>
    Math.max(1, Math.ceil(total.value / props.pageSize)),
);
const currentPage = computed(() => Math.min(page.value, totalPages.value));
const paged = computed(() => {
    const start = (currentPage.value - 1) * props.pageSize;
    return sorted.value.slice(start, start + props.pageSize);
});
const rangeStart = computed(() =>
    total.value === 0 ? 0 : (currentPage.value - 1) * props.pageSize + 1,
);
const rangeEnd = computed(() =>
    Math.min(total.value, currentPage.value * props.pageSize),
);

watch(search, () => {
    page.value = 1;
});
watch(
    () => props.rows,
    () => {
        page.value = 1;
    },
);

const toggleSort = (column: DataTableColumn) => {
    if (column.sortable === false) return;
    if (sortKey.value === column.key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortKey.value = column.key;
        sortDir.value = 'asc';
    }
    page.value = 1;
};

const isSelected = (id: string | number) => selected.value.includes(id);
const toggleRow = (id: string | number) => {
    selected.value = isSelected(id)
        ? selected.value.filter((item) => item !== id)
        : [...selected.value, id];
    emit('selectionChange', selected.value);
};
const pagedIds = computed(() =>
    paged.value.map((row, index) => rowId(row, index)),
);
const allPagedSelected = computed(
    () =>
        paged.value.length > 0 &&
        pagedIds.value.every((id) => selected.value.includes(id)),
);
const toggleAllPaged = () => {
    if (allPagedSelected.value) {
        selected.value = selected.value.filter(
            (id) => !pagedIds.value.includes(id),
        );
    } else {
        selected.value = Array.from(
            new Set([...selected.value, ...pagedIds.value]),
        );
    }
    emit('selectionChange', selected.value);
};

const alignOf = (column: DataTableColumn): 'left' | 'right' | 'center' => {
    if (column.align) return column.align;
    const sample = props.rows[0]?.[column.key];
    return typeof sample === 'number' ? 'right' : 'left';
};

const alignClass = (column: DataTableColumn) => {
    const align = alignOf(column);
    return align === 'right'
        ? 'text-right tabular-nums'
        : align === 'center'
          ? 'text-center'
          : 'text-left';
};

const display = (value: unknown) => {
    if (value === null || value === undefined || value === '') return '—';
    return String(value);
};

const goTo = (next: number) => {
    page.value = Math.min(totalPages.value, Math.max(1, next));
};
</script>

<template>
    <div>
        <div
            v-if="title || subtitle || $slots.actions"
            class="mb-4 flex flex-wrap items-start justify-between gap-3"
        >
            <div class="min-w-0">
                <h2 v-if="title" class="text-card-title text-ink">
                    {{ title }}
                </h2>
                <p v-if="subtitle" class="text-body mt-1 text-ink-muted">
                    {{ subtitle }}
                </p>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <slot name="actions" />
            </div>
        </div>

        <div
            v-if="searchable || $slots.toolbar"
            class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center"
        >
            <div v-if="searchable" class="relative w-full sm:max-w-xs">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-muted"
                    stroke-width="1.75"
                />
                <label class="sr-only" for="data-table-search">Cari data</label>
                <Input
                    id="data-table-search"
                    v-model="search"
                    type="search"
                    :placeholder="searchPlaceholder"
                    class="pl-9"
                />
            </div>
            <slot name="toolbar" />
        </div>

        <!-- Desktop: tabel -->
        <div
            class="overflow-x-auto"
            :class="mobileTable ? 'block' : 'hidden md:block'"
        >
            <table class="w-full border-collapse">
                <thead>
                    <tr class="border-b border-border">
                        <th
                            v-if="selectable"
                            class="w-10 px-3 py-3 text-left"
                            scope="col"
                        >
                            <Checkbox
                                :model-value="allPagedSelected"
                                aria-label="Pilih semua baris"
                                @update:model-value="toggleAllPaged"
                            />
                        </th>
                        <th
                            v-for="column in columns"
                            :key="column.key"
                            scope="col"
                            class="text-table-head px-3 py-3 text-ink-muted"
                            :class="[alignClass(column), column.class]"
                            :aria-sort="
                                sortKey === column.key
                                    ? sortDir === 'asc'
                                        ? 'ascending'
                                        : 'descending'
                                    : 'none'
                            "
                        >
                            <button
                                v-if="column.sortable !== false"
                                type="button"
                                class="text-table-head inline-flex min-h-11 items-center gap-1 rounded-input text-ink-muted transition-colors hover:text-ink focus-visible:ring-2 focus-visible:ring-primary/35 focus-visible:outline-none"
                                :class="
                                    alignOf(column) === 'right'
                                        ? 'flex-row-reverse'
                                        : ''
                                "
                                @click="toggleSort(column)"
                            >
                                {{ column.label }}
                                <ChevronUp
                                    v-if="
                                        sortKey === column.key &&
                                        sortDir === 'asc'
                                    "
                                    class="size-3.5"
                                />
                                <ChevronDown
                                    v-else-if="
                                        sortKey === column.key &&
                                        sortDir === 'desc'
                                    "
                                    class="size-3.5"
                                />
                                <ChevronsUpDown
                                    v-else
                                    class="size-3.5 opacity-50"
                                />
                            </button>
                            <span v-else>{{ column.label }}</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(row, index) in paged"
                        :key="rowId(row, index)"
                        class="h-[52px] border-b border-border transition-colors last:border-b-0 hover:bg-surface-soft"
                    >
                        <td v-if="selectable" class="px-3 py-3">
                            <Checkbox
                                :model-value="isSelected(rowId(row, index))"
                                :aria-label="`Pilih baris ${index + 1}`"
                                @update:model-value="
                                    toggleRow(rowId(row, index))
                                "
                            />
                        </td>
                        <td
                            v-for="column in columns"
                            :key="column.key"
                            class="text-table-cell px-3 py-3 text-ink"
                            :class="[alignClass(column), column.class]"
                        >
                            <slot
                                :name="`cell-${column.key}`"
                                :row="row"
                                :value="row[column.key]"
                                :index="index"
                            >
                                {{ display(row[column.key]) }}
                            </slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Mobile: kartu daftar -->
        <div v-if="!mobileTable" class="space-y-2 md:hidden">
            <div
                v-for="(row, index) in paged"
                :key="`card-${rowId(row, index)}`"
                class="item-surface p-4"
            >
                <div v-if="selectable" class="mb-2 flex items-center gap-2">
                    <Checkbox
                        :model-value="isSelected(rowId(row, index))"
                        :aria-label="`Pilih baris ${index + 1}`"
                        @update:model-value="toggleRow(rowId(row, index))"
                    />
                    <span class="text-small text-ink-muted">Pilih</span>
                </div>
                <dl class="space-y-2">
                    <div
                        v-for="(column, columnIndex) in columns"
                        :key="column.key"
                        :class="
                            columnIndex === 0
                                ? 'flex flex-col gap-1'
                                : 'flex items-start justify-between gap-3'
                        "
                    >
                        <dt
                            v-if="columnIndex !== 0"
                            class="text-table-head text-ink-muted"
                        >
                            {{ column.label }}
                        </dt>
                        <dd
                            class="text-table-cell text-ink"
                            :class="
                                columnIndex === 0
                                    ? 'text-body font-semibold'
                                    : 'text-right'
                            "
                        >
                            <slot
                                :name="`cell-${column.key}`"
                                :row="row"
                                :value="row[column.key]"
                                :index="index"
                            >
                                {{ display(row[column.key]) }}
                            </slot>
                        </dd>
                    </div>
                </dl>
            </div>
        </div>

        <!-- Empty -->
        <div
            v-if="paged.length === 0"
            class="item-surface flex flex-col items-center justify-center gap-2 px-4 py-10 text-center"
        >
            <span
                class="inline-flex size-11 items-center justify-center rounded-pill bg-surface-soft text-ink-muted"
            >
                <Inbox class="size-5" stroke-width="1.75" />
            </span>
            <p class="text-body font-semibold text-ink">{{ emptyTitle }}</p>
            <p class="text-body max-w-sm text-ink-muted">
                {{ emptyDescription }}
            </p>
            <slot name="empty-action" />
        </div>

        <!-- Paginasi -->
        <div
            v-if="total > 0"
            class="mt-4 flex flex-wrap items-center justify-between gap-3"
        >
            <p class="text-small font-medium text-ink-secondary">
                Menampilkan {{ rangeStart }}–{{ rangeEnd }} dari {{ total }}
            </p>
            <div v-if="totalPages > 1" class="flex items-center gap-2">
                <button
                    type="button"
                    class="btn-icon"
                    aria-label="Halaman sebelumnya"
                    :disabled="currentPage <= 1"
                    @click="goTo(currentPage - 1)"
                >
                    <ChevronLeft class="size-4" stroke-width="1.75" />
                </button>
                <span class="text-small font-semibold text-ink-secondary">
                    {{ currentPage }} / {{ totalPages }}
                </span>
                <button
                    type="button"
                    class="btn-icon"
                    aria-label="Halaman berikutnya"
                    :disabled="currentPage >= totalPages"
                    @click="goTo(currentPage + 1)"
                >
                    <ChevronRight class="size-4" stroke-width="1.75" />
                </button>
            </div>
        </div>
    </div>
</template>
