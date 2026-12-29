<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { CalendarDays, ExternalLink, Paperclip } from '@lucide/vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip, { type TagTone } from '@/components/TagChip.vue';
import { buttonVariants } from '@/components/ui/button';
import { dateKey } from '@/lib/date';

export type PanitiaActivity = {
    id: number;
    title: string;
    code: string | null;
    status: string;
    status_label: string;
    starts_at: string | null;
    ends_at: string | null;
    location: string;
    mode: string;
    quota: number;
    fiscal_year: number | null;
    position: string;
    position_label: string;
    nomor_st: string | null;
    tgl_st: string | null;
    file_st_url: string | null;
    applicants_count: number;
    pending_applications: number;
    selected_count: number;
    passed_count: number;
    failed_count: number;
    sessions_count: number;
    attendance_total: number;
    pending_attendance: number;
    graduation_finalized: boolean;
    final_report_status: string;
    final_report_available?: boolean;
    final_report_submitted_at?: string | null;
    final_report_internal_approved_at?: string | null;
    final_report_approved_at?: string | null;
    spj_approved_at?: string | null;
    final_report_note?: string | null;
    final_report_internal_note?: string | null;
    nominative_status: string | null;
    draft_claims: number;
    verified_claims: number;
};

const props = defineProps<{
    activity: PanitiaActivity;
}>();

const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
];

const roleTone: Record<string, TagTone> = {
    pj: 'rose',
    ketua: 'blue',
    keuangan: 'teal',
    anggota: 'amber',
};

const statusTone: Record<string, TagTone> = {
    draft: 'slate',
    pending_approval: 'amber',
    approved: 'blue',
    open: 'green',
    ongoing: 'blue',
    completed: 'green',
    archived: 'slate',
};

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

const fmtDate = (value: string | null | undefined): string => {
    if (!value) return '-';
    const parsed = new Date(`${dateKey(value)}T00:00:00Z`);
    return Number.isNaN(parsed.getTime())
        ? String(value)
        : dateFormat.format(parsed);
};

const dateRange = computed(() => {
    const { starts_at, ends_at } = props.activity;
    if (!starts_at) return '-';
    return ends_at && ends_at !== starts_at
        ? `${fmtDate(starts_at)} – ${fmtDate(ends_at)}`
        : fmtDate(starts_at);
});
</script>

<template>
    <Panel>
        <div class="card-surface space-y-2">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <TagChip
                            :tone="roleTone[props.activity.position] ?? 'slate'"
                        >
                            {{ props.activity.position_label }}
                        </TagChip>
                        <StatusPill
                            :label="props.activity.status_label"
                            :tone="statusTone[props.activity.status] ?? 'slate'"
                        />
                    </div>
                    <h3
                        class="text-card-title mt-2 min-w-0 text-ink"
                        style="overflow-wrap: break-word"
                    >
                        {{ props.activity.title }}
                    </h3>
                </div>
                <Link
                    v-if="props.activity.file_st_url"
                    :href="props.activity.file_st_url"
                    target="_blank"
                    rel="noopener"
                    :class="linkSecondary"
                >
                    <Paperclip
                        class="size-4"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Unduh Surat Tugas
                </Link>
            </div>

            <dl class="text-small text-ink-secondary">
                <div class="flex items-center gap-1.5">
                    <CalendarDays
                        class="size-4 shrink-0 text-ink-muted"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    <dt class="sr-only">Tanggal</dt>
                    <dd>{{ dateRange }}</dd>
                </div>
            </dl>

            <div class="flex flex-wrap gap-2">
                <Link
                    :href="`/panitia/kegiatan/${props.activity.id}`"
                    :class="buttonVariants({ size: 'sm' })"
                >
                    <ExternalLink
                        class="size-4"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Masuk
                </Link>
            </div>
        </div>
    </Panel>
</template>
