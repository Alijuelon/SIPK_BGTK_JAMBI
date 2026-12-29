<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import type { Component } from 'vue';
import { reactive } from 'vue';
import {
    CalendarDays,
    ChartColumn,
    CircleCheck,
    ClipboardCheck,
    Filter,
    History,
    ListChecks,
    ListFilter,
    MessageSquareText,
    NotebookPen,
    Paperclip,
    RefreshCw,
    Save,
    Send,
    Star,
    Target,
    Type,
    UserRound,
} from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import type { TagTone } from '@/components/TagChip.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/date';

const props = defineProps<{
    reports: any[];
    activities: any[];
    filters: { status: string; activity_id: string | number };
    counts: { queue: number; graded: number; revision: number };
    score_range: { min: number; max: number };
    embedded?: boolean;
}>();

const page = usePage();

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const grades = reactive<Record<number, { score: string | number; feedback: string; reason: string }>>({});
const revisions = reactive<Record<number, { feedback: string; revision_due_at: string }>>({});

const defaultRevisionDue = (): string => {
    const date = new Date();
    date.setDate(date.getDate() + 7);
    return date.toISOString().slice(0, 10);
};

const gradeForm = (id: number, report: any) => {
    if (!grades[id]) {
        grades[id] = {
            score: report.score ?? '',
            feedback: report.feedback ?? '',
            reason: '',
        };
    }
    return grades[id];
};

const revisionForm = (id: number) => {
    if (!revisions[id]) {
        revisions[id] = { feedback: '', revision_due_at: defaultRevisionDue() };
    }
    return revisions[id];
};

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

const tabs = [
    { key: 'queue', label: 'Perlu dinilai' },
    { key: 'revision', label: 'Menunggu revisi' },
    { key: 'graded', label: 'Sudah dinilai' },
    { key: 'all', label: 'Semua' },
];

const tabIcons: Record<string, Component> = {
    queue: ClipboardCheck,
    revision: RefreshCw,
    graded: CircleCheck,
    all: ListFilter,
};

const tabHref = (key: string): string => {
    if (props.embedded) {
        return `${page.url.split('?')[0]}?menu=rtl&status=${encodeURIComponent(key)}`;
    }
    const params = new URLSearchParams();
    params.set('status', key);
    if (props.filters.activity_id) params.set('activity_id', String(props.filters.activity_id));
    return `/fasilitator/rtl?${params.toString()}`;
};

const applyActivity = (event: Event) => {
    if (props.embedded) return;
    const value = (event.target as HTMLSelectElement).value;
    router.get('/fasilitator/rtl', { status: props.filters.status, activity_id: value || undefined });
};

const saveGrade = (report: any) => {
    const data = gradeForm(report.id, report);
    router.post(`/fasilitator/rtl/${report.id}/nilai`, {
        score: data.score,
        feedback: data.feedback,
        reason: data.reason || undefined,
    }, { preserveScroll: true });
};

const requestRevision = (report: any) => {
    const data = revisionForm(report.id);
    router.post(`/fasilitator/rtl/${report.id}/minta-revisi`, { ...data }, { preserveScroll: true });
};
</script>

<template>
    <Head v-if="!props.embedded" title="Penilaian RTL" />
    <div>
        <PageHeader
            :back-href="props.embedded ? undefined : '/fasilitator/kelas'"
            title="Penilaian RTL Peserta"
            description="Antrean diurutkan berdasarkan tenggat terdekat. Hanya laporan dari kelas atau kegiatan yang Anda ampu."
            :icon="Target"
        />

        <Panel class="mb-4">
            <div class="card-surface flex flex-wrap items-end gap-3">
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <Link
                        v-for="tab in tabs"
                        :key="tab.key"
                        :href="tabHref(tab.key)"
                        :class="
                            buttonVariants({
                                variant: filters.status === tab.key ? 'default' : 'secondary',
                                size: 'sm',
                            })
                        "
                    >
                        <component
                            :is="tabIcons[tab.key]"
                            class="size-3.5"
                            stroke-width="1.75"
                            aria-hidden="true"
                        />
                        {{ tab.label }}
                        <span v-if="tab.key === 'queue'">({{ counts.queue }})</span>
                        <span v-if="tab.key === 'graded'">({{ counts.graded }})</span>
                        <span v-if="tab.key === 'revision'">({{ counts.revision }})</span>
                    </Link>
                </div>
                <label
                    v-if="!props.embedded"
                    class="grid w-full gap-1 text-small font-semibold text-ink-secondary sm:ml-auto sm:w-auto sm:min-w-56"
                >
                    Filter kegiatan
                    <InputIcon :icon="Filter">
                        <select
                            :value="filters.activity_id"
                            :class="selectClass"
                            @change="applyActivity"
                        >
                            <option value="">Semua kegiatan</option>
                            <option v-for="activity in activities" :key="activity.id" :value="activity.id">
                                {{ activity.title }}
                            </option>
                        </select>
                    </InputIcon>
                </label>
            </div>
        </Panel>

        <EmptyState
            v-if="!reports.length"
            title="Tidak ada laporan RTL pada filter ini"
            description="Laporan muncul setelah peserta dengan sertifikat terbit mengirimkan RTL."
            :icon="Target"
        />

        <div v-else class="space-y-3">
            <Panel v-for="report in reports" :key="report.id">
                <div class="card-surface">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="flex items-center gap-2 text-card-title text-ink">
                                    <UserRound
                                        class="size-4 shrink-0 text-ink-muted"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    <span>{{ report.participant_name }}</span>
                                </h2>
                                <StatusPill
                                    :label="report.state_label"
                                    :tone="stateTone(report.state)"
                                />
                                <TagChip v-if="report.is_late" tone="red">
                                    Terlambat
                                </TagChip>
                            </div>
                            <p class="mt-1 text-body text-ink-secondary">
                                {{ report.activity_title
                                }}<span v-if="report.class_name">
                                    · {{ report.class_name }}</span
                                >
                                · Tenggat {{ report.due_date || '-' }}
                            </p>
                            <p class="mt-1 text-small text-ink-muted">
                                Dikirim: {{ formatDateTime(report.submitted_at) }}
                                <span
                                    v-if="
                                        report.remaining_days !== null &&
                                        report.remaining_days !== undefined
                                    "
                                >
                                    · Sisa {{ report.remaining_days }} hari
                                </span>
                            </p>
                        </div>
                        <div class="text-left sm:text-right">
                            <p class="flex items-center gap-1.5 text-small text-ink-muted sm:justify-end">
                                <Star class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Nilai saat ini
                            </p>
                            <p class="text-card-title font-bold tabular-nums text-ink">
                                {{ report.score_label }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 grid gap-3 soft-inner p-4">
                        <div>
                            <p class="flex items-center gap-1.5 text-table-head text-ink-secondary">
                                <Type class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Judul
                            </p>
                            <p class="text-body font-semibold text-ink">
                                {{ report.title || '-' }}
                            </p>
                        </div>
                        <div>
                            <p class="flex items-center gap-1.5 text-table-head text-ink-secondary">
                                <NotebookPen class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Rencana
                            </p>
                            <p class="whitespace-pre-line text-body text-ink">
                                {{ report.plan_text || '-' }}
                            </p>
                        </div>
                        <div>
                            <p class="flex items-center gap-1.5 text-table-head text-ink-secondary">
                                <ListChecks class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Pelaksanaan
                            </p>
                            <p class="whitespace-pre-line text-body text-ink">
                                {{ report.implementation_text || '-' }}
                            </p>
                        </div>
                        <div>
                            <p class="flex items-center gap-1.5 text-table-head text-ink-secondary">
                                <ChartColumn class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Hasil
                            </p>
                            <p class="whitespace-pre-line text-body text-ink">
                                {{ report.result_text || '-' }}
                            </p>
                        </div>
                        <div v-if="report.attachments?.length">
                            <p class="flex items-center gap-1.5 text-table-head text-ink-secondary">
                                <Paperclip class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Bukti ({{ report.attachments.length }})
                            </p>
                            <ul class="mt-1 space-y-1">
                                <li v-for="att in report.attachments" :key="att.id">
                                    <a
                                        :href="att.url"
                                        class="inline-flex min-h-11 items-center gap-1.5 text-body font-semibold text-primary underline decoration-primary/35 underline-offset-4"
                                    >
                                        <Paperclip class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        {{ att.original_name }}
                                        ({{ Math.ceil(Number(att.size) / 1024) }} KB)
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <p v-if="report.feedback" class="flex items-start gap-1.5 text-body text-ink-secondary">
                            <MessageSquareText class="mt-1 size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            <span>
                                Umpan balik terakhir:
                                <span class="font-semibold text-ink">{{ report.feedback }}</span>
                            </span>
                        </p>
                    </div>

                    <form
                        v-if="report.can_grade"
                        class="mt-4 grid gap-3 soft-inner p-4"
                        @submit.prevent="saveGrade(report)"
                    >
                        <h3 class="flex items-center gap-1.5 text-body font-bold text-ink">
                            <Star class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            {{ report.is_regrade ? 'Ubah nilai (setelah final)' : 'Beri nilai' }}
                        </h3>
                        <div class="grid gap-3 sm:grid-cols-4">
                            <FormField
                                :label="`Skor (${score_range.min}–${score_range.max})`"
                                :for-id="`rtl-score-${report.id}`"
                            >
                                <Input
                                    :id="`rtl-score-${report.id}`"
                                    v-model="gradeForm(report.id, report).score"
                                    type="number"
                                    :min="score_range.min"
                                    :max="score_range.max"
                                    step="0.01"
                                    required
                                    :icon="Star"
                                />
                            </FormField>
                            <FormField
                                label="Umpan balik"
                                :for-id="`rtl-feedback-${report.id}`"
                                class="sm:col-span-3"
                            >
                                <Textarea
                                    :id="`rtl-feedback-${report.id}`"
                                    v-model="gradeForm(report.id, report).feedback"
                                    rows="2"
                                    required
                                />
                            </FormField>
                        </div>
                        <FormField
                            v-if="report.is_regrade"
                            label="Alasan perubahan nilai (dicatat di audit log)"
                            :for-id="`rtl-reason-${report.id}`"
                        >
                            <Input
                                :id="`rtl-reason-${report.id}`"
                                v-model="gradeForm(report.id, report).reason"
                                type="text"
                                :icon="History"
                            />
                        </FormField>
                        <div>
                            <Button type="submit">
                                <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                                {{
                                    report.is_regrade
                                        ? 'Simpan perubahan nilai'
                                        : 'Simpan nilai'
                                }}
                            </Button>
                        </div>
                    </form>

                    <form
                        v-if="report.can_request_revision"
                        class="mt-4 grid gap-3 soft-inner border-warning/30 p-4"
                        @submit.prevent="requestRevision(report)"
                    >
                        <h3 class="flex items-center gap-1.5 text-body font-bold text-ink">
                            <RefreshCw class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Minta revisi (satu putaran)
                        </h3>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <FormField
                                label="Tenggat revisi"
                                :for-id="`rtl-revision-due-${report.id}`"
                            >
                                <Input
                                    :id="`rtl-revision-due-${report.id}`"
                                    v-model="revisionForm(report.id).revision_due_at"
                                    type="date"
                                    required
                                    :icon="CalendarDays"
                                />
                            </FormField>
                            <FormField
                                label="Catatan revisi"
                                :for-id="`rtl-revision-feedback-${report.id}`"
                                class="sm:col-span-2"
                            >
                                <Textarea
                                    :id="`rtl-revision-feedback-${report.id}`"
                                    v-model="revisionForm(report.id).feedback"
                                    rows="2"
                                    required
                                />
                            </FormField>
                        </div>
                        <div>
                            <Button
                                type="submit"
                                variant="secondary"
                                class="border-warning/40 text-warning"
                            >
                                <Send class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Kirim permintaan revisi
                            </Button>
                        </div>
                    </form>
                </div>
            </Panel>
        </div>
    </div>
</template>
