<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChartColumn,
    CircleCheck,
    Download,
    Eye,
    Layers3,
    Paperclip,
    Save,
    Search,
    Target,
    Users,
} from '@lucide/vue';
import { reactive, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DetailItem from '@/components/DetailItem.vue';
import EmptyState from '@/components/EmptyState.vue';
import FilterPanel from '@/components/FilterPanel.vue';
import FormField from '@/components/FormField.vue';
import InputIcon from '@/components/InputIcon.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import type { TagTone } from '@/components/TagChip.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useActivityBack } from '@/lib/back';
import { formatDateTime } from '@/lib/date';

const activityBack = useActivityBack();

const props = defineProps<{
    activity: { id: number; title: string; ends_at: string | null; rtl_due_date: string | null; remaining_days: number | null };    rows: any[];
    summary: Record<string, number>;
    classes: Array<{ id: number; name: string }>;
    filters: { state: string; class_id: string | number; search: string };
    stateLabels: Record<string, string>;
    canSetDueDate: boolean;
    embedded?: boolean;
}>();

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const dueForm = useForm({ rtl_due_date: props.activity.rtl_due_date ?? '' });
const filterForm = reactive({ state: props.filters.state ?? '', class_id: props.filters.class_id ?? '', search: props.filters.search ?? '' });
const detailRow = ref<any | null>(null);

const stateTone = (state: string): TagTone => {
    switch (state) {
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
};

const queryString = (): string => {
    const params = new URLSearchParams();
    if (filterForm.state) params.set('state', filterForm.state);
    if (filterForm.class_id) params.set('class_id', String(filterForm.class_id));
    if (filterForm.search) params.set('search', filterForm.search);
    const value = params.toString();
    return value ? `?${value}` : '';
};

const page = usePage();
const applyFilter = () => {
    router.get(
        props.embedded ? page.url.split('?')[0] : `/panitia/kegiatan/${props.activity.id}/rtl`,
        {
            ...(props.embedded ? { menu: 'rtl' } : {}),
            state: filterForm.state || undefined,
            class_id: filterForm.class_id || undefined,
            search: filterForm.search || undefined,
        },
    );
};

const resetFilter = () => {
    filterForm.state = '';
    filterForm.class_id = '';
    filterForm.search = '';
    applyFilter();
};

const saveDueDate = () => {
    dueForm.patch(`/panitia/kegiatan/${props.activity.id}/rtl/tenggat`, { preserveScroll: true });
};
</script>

<template>
    <Head v-if="!embedded" title="Monitoring RTL" />
    <div>
        <PageHeader
            :compact="embedded"
            :back-href="embedded ? undefined : activityBack(activity.id, 'operasional')"
            title="Monitoring Kepatuhan RTL"
            :icon="Target"
            :description="embedded ? undefined : activity.title"
        >
            <a
                :href="`/panitia/kegiatan/${activity.id}/rtl/export${queryString()}`"
                :class="buttonVariants({ size: 'sm' })"
            >
                <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                Ekspor Excel
            </a>
        </PageHeader>

        <div class="space-y-3">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Tenggat RTL" :icon="CalendarDays" />
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="min-w-0">
                            <p class="text-card-title font-bold text-ink">
                                {{ activity.rtl_due_date || 'Belum ditetapkan' }}
                            </p>
                            <p
                                v-if="activity.remaining_days !== null"
                                class="mt-1 text-small text-ink-secondary"
                            >
                                {{
                                    activity.remaining_days >= 0
                                        ? `Sisa ${activity.remaining_days} hari`
                                        : `Terlambat ${Math.abs(activity.remaining_days)} hari`
                                }}
                            </p>
                            <p v-else class="mt-1 text-small text-ink-secondary">
                                Tanpa tenggat, RTL tidak dimaterialisasi untuk peserta.
                            </p>
                        </div>
                        <form
                            v-if="canSetDueDate"
                            class="grid gap-3 sm:col-span-2 sm:grid-cols-[1fr_auto] sm:items-end"
                            @submit.prevent="saveDueDate"
                        >
                            <FormField
                                label="Atur tenggat RTL (minimal tanggal selesai kegiatan)"
                                for-id="rtl-due-date"
                                class="min-w-0"
                            >
                                <Input
                                    id="rtl-due-date"
                                    v-model="dueForm.rtl_due_date"
                                    :icon="CalendarDays"
                                    type="date"
                                    :min="activity.ends_at ?? undefined"
                                    required
                                />
                                <p v-if="dueForm.errors.rtl_due_date" class="mt-1 text-small text-danger">
                                    {{ dueForm.errors.rtl_due_date }}
                                </p>
                            </FormField>
                            <Button
                                type="submit"
                                variant="secondary"
                                class="text-primary"
                            >
                                <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Simpan tenggat
                            </Button>
                        </form>
                    </div>
                </div>
            </Panel>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <StatCard
                    label="Total"
                    :value="summary.total ?? rows.length"
                    :icon="Users"
                />
                <StatCard
                    v-for="(label, key) in stateLabels"
                    :key="key"
                    :label="label"
                    :value="summary[key] ?? 0"
                    :icon="Target"
                />
            </div>

            <FilterPanel
                title="Filter peserta RTL"
                @apply="applyFilter"
                @reset="resetFilter"
            >
                <FormField label="Status" for-id="rtl-filter-state">
                    <InputIcon :icon="CircleCheck">
                        <select
                            id="rtl-filter-state"
                            v-model="filterForm.state"
                            :class="selectClass"
                        >
                            <option value="">Semua status</option>
                            <option
                                v-for="(label, key) in stateLabels"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Kelas" for-id="rtl-filter-class">
                    <InputIcon :icon="Layers3">
                        <select
                            id="rtl-filter-class"
                            v-model="filterForm.class_id"
                            :class="selectClass"
                        >
                            <option value="">Semua kelas</option>
                            <option v-for="kelas in classes" :key="kelas.id" :value="kelas.id">
                                {{ kelas.name }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Cari peserta" for-id="rtl-filter-search">
                    <Input
                        id="rtl-filter-search"
                        v-model="filterForm.search"
                        type="text"
                        :icon="Search"
                        placeholder="Nama atau email"
                    />
                </FormField>
            </FilterPanel>

            <Panel>
                <div class="card-surface">
                    <CardHeader title="Daftar peserta RTL" :icon="Users" />

                    <EmptyState
                        v-if="!rows.length"
                        bare
                        :icon="Target"
                        title="Tidak ada data peserta RTL"
                        description="Tidak ada data peserta RTL untuk filter ini."
                    />

                    <template v-else>
                        <div class="hidden overflow-x-auto rounded-inner border border-border lg:block">
                            <table class="w-full border-collapse text-left">
                                <thead>
                                    <tr class="border-b border-border text-table-head text-ink-secondary">
                                        <th class="px-3 py-3" scope="col">Peserta</th>
                                        <th class="px-3 py-3" scope="col">Kelas</th>
                                        <th class="px-3 py-3" scope="col">Status</th>
                                        <th class="px-3 py-3" scope="col">Dikirim</th>
                                        <th class="px-3 py-3 text-right" scope="col">Nilai</th>
                                        <th class="px-3 py-3" scope="col">Penilai</th>
                                        <th class="px-3 py-3 text-right" scope="col">Bukti</th>
                                        <th class="px-3 py-3 text-right" scope="col">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="row in rows"
                                        :key="row.id"
                                        class="border-b border-border transition-colors last:border-b-0 hover:bg-surface-soft"
                                    >
                                        <td class="px-3 py-3">
                                            <p class="text-table-cell font-semibold text-ink">
                                                {{ row.participant_name }}
                                            </p>
                                            <p class="text-small text-ink-muted">
                                                {{ row.participant_email }}
                                            </p>
                                        </td>
                                        <td class="px-3 py-3 text-table-cell text-ink-secondary">
                                            {{ row.class_name || '-' }}
                                        </td>
                                        <td class="px-3 py-3">
                                            <StatusPill
                                                :label="row.state_label"
                                                :tone="stateTone(row.state)"
                                            />
                                        </td>
                                        <td class="px-3 py-3 text-table-cell text-ink-secondary">
                                            <CalendarDays class="mr-1 inline size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />{{ formatDateTime(row.submitted_at) }}
                                        </td>
                                        <td class="px-3 py-3 text-right text-table-cell font-semibold tabular-nums text-ink">
                                            {{ row.score_label }}
                                        </td>
                                        <td class="px-3 py-3 text-table-cell text-ink-secondary">
                                            {{ row.grader_name || '-' }}
                                        </td>
                                        <td class="px-3 py-3 text-right text-table-cell tabular-nums text-ink-secondary">
                                            <Paperclip class="mr-1 inline size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />{{ row.attachments_count }}
                                        </td>
                                        <td class="px-3 py-3 text-right">
                                            <Button type="button" variant="secondary" size="sm" @click="detailRow = row">
                                                <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                                Detail
                                            </Button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="grid gap-3 lg:hidden">
                            <div
                                v-for="row in rows"
                                :key="row.id"
                                class="item-surface p-4"
                            >
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-semibold text-ink">
                                            {{ row.participant_name }}
                                        </p>
                                        <p class="text-small text-ink-muted">
                                            {{ row.participant_email }}
                                        </p>
                                    </div>
                                    <StatusPill
                                        :label="row.state_label"
                                        :tone="stateTone(row.state)"
                                    />
                                </div>
                                <dl class="mt-3 grid grid-cols-2 gap-3 text-body">
                                    <DetailItem label="Kelas" :value="row.class_name || '-'" :icon="Layers3" />
                                    <DetailItem label="Nilai" :value="row.score_label" :icon="ChartColumn" />
                                    <DetailItem label="Dikirim" :value="formatDateTime(row.submitted_at)" :icon="CalendarDays" />
                                    <DetailItem label="Bukti" :icon="Paperclip">
                                        {{ row.attachments_count }} berkas
                                    </DetailItem>
                                </dl>
                                <div class="mt-3">
                                    <Button type="button" variant="secondary" size="sm" @click="detailRow = row">
                                        <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Detail RTL
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </Panel>
        </div>

        <Modal
            :open="detailRow !== null"
            :title="`Detail RTL: ${detailRow?.participant_name ?? ''}`"
            @update:open="(open) => { if (!open) detailRow = null; }"
        >
            <template v-if="detailRow">
                <dl class="grid gap-3 sm:grid-cols-2">
                    <DetailItem label="Kelas" :value="detailRow.class_name || '-'" :icon="Layers3" />
                    <DetailItem label="Status" :value="detailRow.state_label" :icon="CircleCheck" />
                    <DetailItem label="Dikirim" :value="formatDateTime(detailRow.submitted_at)" :icon="CalendarDays" />
                    <DetailItem label="Nilai" :value="detailRow.score_label" :icon="ChartColumn" />
                    <DetailItem label="Penilai" :value="detailRow.grader_name || '-'" :icon="Users" />
                    <DetailItem label="Umpan balik" :value="detailRow.feedback || '-'" :icon="Paperclip" />
                </dl>
                <div class="mt-4 space-y-3">
                    <div>
                        <p class="text-table-head text-ink-secondary">Rencana</p>
                        <p class="mt-1 whitespace-pre-wrap text-body text-ink">{{ detailRow.plan_text || '-' }}</p>
                    </div>
                    <div>
                        <p class="text-table-head text-ink-secondary">Pelaksanaan</p>
                        <p class="mt-1 whitespace-pre-wrap text-body text-ink">{{ detailRow.implementation_text || '-' }}</p>
                    </div>
                    <div>
                        <p class="text-table-head text-ink-secondary">Hasil</p>
                        <p class="mt-1 whitespace-pre-wrap text-body text-ink">{{ detailRow.result_text || '-' }}</p>
                    </div>
                    <div>
                        <p class="text-table-head text-ink-secondary">Bukti ({{ detailRow.attachments?.length ?? 0 }})</p>
                        <div v-if="detailRow.attachments?.length" class="mt-2 flex flex-wrap gap-2">
                            <a
                                v-for="att in detailRow.attachments"
                                :key="att.id"
                                :href="att.url"
                                class="inline-flex items-center gap-1.5 rounded-pill border border-border bg-surface-soft px-3 py-1.5 text-small font-semibold text-primary hover:underline"
                            >
                                <Paperclip class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                {{ att.original_name }}
                            </a>
                        </div>
                        <p v-else class="mt-1 text-small text-ink-muted">Belum ada bukti diunggah.</p>
                    </div>
                </div>
            </template>
            <template #footer>
                <Button type="button" variant="secondary" @click="detailRow = null">Tutup</Button>
            </template>
        </Modal>
    </div>
</template>
