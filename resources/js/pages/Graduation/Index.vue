<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Archive,
    ArrowLeft,
    Award,
    BadgeCheck,
    ChartColumn,
    Check,
    CircleCheck,
    ClipboardCheck,
    Download,
    Eye,
    FileText,
    GraduationCap,
    Layers3,
    ListChecks,
    Lock,
    LockOpen,
    Mail,
    NotebookPen,
    Pencil,
    Play,
    RefreshCw,
    Save,
    Send,
    TriangleAlert,
    UserCheck,
    Users,
    UserX,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
    type DataTableRow,
} from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import Modal from '@/components/Modal.vue';
import { Input } from '@/components/ui/input';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/date';
import { confirmAction } from '@/lib/confirm';

interface GraduationRow {
    application_id: number;
    user_id: string;
    name: string;
    email: string;
    application_status: string;
    attendance_pct: number;
    pre_test_score: number | null;
    post_test_score: number | null;
    task_average: number | null;
    final_score: number | null;
    min_attendance: number;
    passing_score: number;
    system_recommendation: 'passed' | 'failed';
    recommendation_reasons: string[];
    result: 'passed' | 'failed' | null;
    is_override: boolean;
    override_reason: string | null;
    reason: string | null;
    is_finalized: boolean;
    document_number: string | null;
    tte_status_label: string | null;
    tte_document: {
        id: number;
        document_number: string;
        verification_code: string;
        tte_status: string;
        render_status?: string;
        render_error?: string | null;
        status_label: string | null;
    } | null;
}

interface InactiveRow {
    application_id: number;
    name: string;
    email: string;
    status: string;
    inactive_label: string;
}

const props = defineProps<{
    activity: {
        id: number;
        title: string;
        status: string;
        approval_status: string;
        minimum_attendance: number;
        passing_score: number;
        graduation_finalized_at: string | null;
        forwarded_to_finance_at: string | null;
    };
    rows: GraduationRow[];
    inactiveParticipants: InactiveRow[];
    blockers: {
        blocked: boolean;
        ungraded_essays: number;
        ungraded_tasks: number;
        total_pending: number;
        grading_url: string;
    };
    summary: {
        active_count: number;
        inactive_count: number;
        decided_count: number;
        passed_count: number;
        failed_count: number;
        tte_submitted_count: number;
        all_decided: boolean;
        is_finalized: boolean;
        has_signed_certificate: boolean;
        forwarded_to_finance: boolean;
    };
    permissions: {
        position: string | null;
        can_decide: boolean;
        can_finalize: boolean;
        can_reopen: boolean;
        can_submit_certificates: boolean;
        can_forward_to_finance: boolean;
        can_transition_status: boolean;
        can_export: boolean;
    };
    finalReport: {
        status: string | null;
        path: string | null;
        submitted_at: string | null;
        internal_approved_at: string | null;
        internal_note: string | null;
        approved_at: string | null;
        note: string | null;
        spj_approved_at: string | null;
    };
    canSubmitFinalReport: boolean;
    canUploadFinalReport: boolean;
    canApproveInternalFinalReport: boolean;
    canApproveFinalReport: boolean;
    canReturnFinalReport: boolean;
    canApproveSpj: boolean;
    /** Panel yang ditampilkan; kosong berarti semua. */
    parts?: ('kelulusan' | 'laporan')[];
    embedded?: boolean;
}>();

const showGraduation = computed(
    () => props.parts?.includes('kelulusan') ?? true,
);
const showReport = computed(() => props.parts?.includes('laporan') ?? true);

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const page = usePage();
const backHref = computed(() => {
    const qs = page.url.split('?')[1]?.split('#')[0] ?? '';
    const dari = new URLSearchParams(qs).get('dari');
    if (dari === 'riwayat') return '/panitia/riwayat';
    if (dari === 'kegiatan') return '/panitia/kegiatan';
    if (dari === 'monitoring') return '/admin-bgtk/monitoring';
    if (dari === 'rekap') return '/pimpinan/arsip';
    if (props.permissions.position) {
        return `/panitia/kegiatan/${props.activity.id}?menu=kelulusan`;
    }
    return '/panitia';
});

const overrideTarget = ref<GraduationRow | null>(null);
const overrideChoice = ref<'passed' | 'failed'>('passed');
const overrideReason = ref('');

const previewOpen = ref(false);
const previewSrc = ref<string | null>(null);
const previewTitle = ref('Pratinjau Sertifikat');
const openPreview = (src: string, title = 'Pratinjau Sertifikat') => {
    previewSrc.value = src;
    previewTitle.value = title;
    previewOpen.value = true;
};
const previewFinalReport = () =>
    openPreview(
        `/kegiatan/${props.activity.id}/laporan-akhir/pratinjau`,
        'Pratinjau Laporan Akhir',
    );

const showReopenModal = ref(false);
const reopenReason = ref('');

const setOverrideOpen = (open: boolean) => {
    if (!open) overrideTarget.value = null;
};

const setReopenOpen = (open: boolean) => {
    if (!open) showReopenModal.value = false;
};

const decideRecommended = async (row: GraduationRow) => {
    const saved = await confirmAction({
        title: 'Tetapkan rekomendasi?',
        description: `${row.name} akan ditetapkan ${row.system_recommendation === 'passed' ? 'LULUS' : 'TIDAK LULUS'} sesuai rekomendasi sistem.`,
        confirmLabel: 'Tetapkan',
    });
    if (!saved) return;
    router.post(
        `/kegiatan/${props.activity.id}/kelulusan/${row.application_id}`,
        { result: row.system_recommendation },
        { preserveScroll: true },
    );
};

const openOverrideModal = (row: GraduationRow, choice: 'passed' | 'failed') => {
    overrideTarget.value = row;
    overrideChoice.value = choice;
    overrideReason.value = row.override_reason ?? '';
};

const submitOverride = () => {
    if (!overrideTarget.value) return;
    router.post(
        `/kegiatan/${props.activity.id}/kelulusan/${overrideTarget.value.application_id}`,
        { result: overrideChoice.value, reason: overrideReason.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                overrideTarget.value = null;
                overrideReason.value = '';
            },
        },
    );
};

const decideBulk = async () => {
    const saved = await confirmAction({
        title: 'Tetapkan massal?',
        description:
            'Seluruh peserta aktif akan ditetapkan sesuai rekomendasi sistem.',
        confirmLabel: 'Tetapkan Massal',
    });
    if (!saved) return;
    router.post(
        `/kegiatan/${props.activity.id}/kelulusan/massal`,
        {},
        { preserveScroll: true },
    );
};

const finalizeGraduation = async () => {
    const saved = await confirmAction({
        title: 'Finalisasi kelulusan?',
        description:
            'Hasil kelulusan akan dikunci dalam snapshot dan tidak dapat diubah tanpa buka kembali.',
        confirmLabel: 'Finalisasi',
        variant: 'destructive',
    });
    if (!saved) return;
    router.post(
        `/kegiatan/${props.activity.id}/kelulusan/finalisasi`,
        {},
        { preserveScroll: true },
    );
};

const submitReopen = () => {
    router.post(
        `/kegiatan/${props.activity.id}/kelulusan/buka-kembali`,
        { reason: reopenReason.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                showReopenModal.value = false;
                reopenReason.value = '';
            },
        },
    );
};

const submitCertificates = async () => {
    const saved = await confirmAction({
        title: 'Ajukan sertifikat?',
        description: 'Sertifikat peserta lulus akan diajukan untuk TTE.',
        confirmLabel: 'Ajukan',
    });
    if (!saved) return;
    router.post(
        `/kegiatan/${props.activity.id}/sertifikat/ajukan`,
        {},
        { preserveScroll: true },
    );
};

const regenerateCertificate = async (documentId: number) => {
    const saved = await confirmAction({
        title: 'Buat ulang sertifikat?',
        description: 'Sertifikat akan dibuat ulang dengan data terbaru.',
        confirmLabel: 'Buat Ulang',
    });
    if (!saved) return;
    router.post(
        `/kegiatan/${props.activity.id}/sertifikat/${documentId}/buat-ulang`,
        {},
        { preserveScroll: true },
    );
};

const forwardToFinance = async () => {
    const saved = await confirmAction({
        title: 'Teruskan ke Keuangan?',
        description:
            'Data kelulusan akan diteruskan ke bagian keuangan untuk diproses.',
        confirmLabel: 'Teruskan',
    });
    if (!saved) return;
    router.post(
        `/kegiatan/${props.activity.id}/kelulusan/teruskan-keuangan`,
        {},
        { preserveScroll: true },
    );
};

const transitionConfirm: Record<
    'ongoing' | 'completed' | 'archived',
    {
        title: string;
        description: string;
        confirmLabel: string;
        variant?: 'destructive';
    }
> = {
    ongoing: {
        title: 'Mulai pelaksanaan?',
        description: 'Kegiatan akan ditandai sedang berlangsung.',
        confirmLabel: 'Mulai',
    },
    completed: {
        title: 'Tutup kegiatan?',
        description: 'Kegiatan akan ditandai selesai.',
        confirmLabel: 'Tutup Kegiatan',
    },
    archived: {
        title: 'Arsipkan kegiatan?',
        description: 'Bundel arsip akan dibuat otomatis.',
        confirmLabel: 'Arsipkan',
        variant: 'destructive',
    },
};

const transitionActivity = async (
    status: 'ongoing' | 'completed' | 'archived',
) => {
    const saved = await confirmAction(transitionConfirm[status]);
    if (!saved) return;
    router.patch(
        `/kegiatan/${props.activity.id}/status`,
        { status },
        { preserveScroll: true },
    );
};

const submitFinalReport = async () => {
    const saved = await confirmAction({
        title: 'Ajukan laporan akhir?',
        description:
            'Laporan akhir akan diajukan untuk persetujuan internal PJ dan pengesahan Pimpinan.',
        confirmLabel: 'Ajukan',
    });
    if (!saved) return;
    router.post(
        `/kegiatan/${props.activity.id}/laporan-akhir/ajukan`,
        {},
        { preserveScroll: true },
    );
};

const uploadFinalOpen = ref(false);
const uploadFinalBusy = ref(false);
const uploadFinalFile = ref<File | null>(null);
const uploadFinalNote = ref('');
const openUploadFinal = () => {
    uploadFinalFile.value = null;
    uploadFinalNote.value = '';
    uploadFinalOpen.value = true;
};
const setUploadFinalOpen = (open: boolean) => {
    uploadFinalOpen.value = open;
    if (!open) {
        uploadFinalFile.value = null;
        uploadFinalNote.value = '';
    }
};
const onUploadFinalFile = (event: Event) => {
    uploadFinalFile.value =
        (event.target as HTMLInputElement).files?.[0] ?? null;
};
const uploadFinalReport = () => {
    if (!uploadFinalFile.value || uploadFinalBusy.value) return;
    const data = new FormData();
    data.append('file', uploadFinalFile.value);
    if (uploadFinalNote.value.trim())
        data.append('note', uploadFinalNote.value.trim());
    uploadFinalBusy.value = true;
    router.post(`/kegiatan/${props.activity.id}/laporan-akhir/unggah`, data, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => setUploadFinalOpen(false),
        onFinish: () => (uploadFinalBusy.value = false),
    });
};

const approveInternalFinalReport = async () => {
    const saved = await confirmAction({
        title: 'Setujui laporan akhir (internal PJ)?',
        description:
            'Laporan akhir akan diteruskan ke Pimpinan untuk pengesahan.',
        confirmLabel: 'Setujui',
    });
    if (!saved) return;
    router.post(
        `/kegiatan/${props.activity.id}/laporan-akhir/setujui-internal`,
        {},
        { preserveScroll: true },
    );
};

const approveFinalReport = async () => {
    const saved = await confirmAction({
        title: 'Sahkan laporan akhir?',
        description: 'Laporan akhir akan disahkan oleh Pimpinan.',
        confirmLabel: 'Sahkan',
    });
    if (!saved) return;
    router.post(
        `/kegiatan/${props.activity.id}/laporan-akhir/sahkan`,
        {},
        { preserveScroll: true },
    );
};

const approveSpj = async () => {
    const saved = await confirmAction({
        title: 'Sahkan SPJ?',
        description: 'SPJ kegiatan akan disahkan.',
        confirmLabel: 'Sahkan SPJ',
    });
    if (!saved) return;
    router.post(
        `/kegiatan/${props.activity.id}/spj/sahkan`,
        {},
        { preserveScroll: true },
    );
};

import { formatStatusLabel } from '@/lib/status';

const formatScore = (val: number | null) =>
    val === null || val === undefined ? '-' : Number(val).toFixed(2);

const activeColumns = computed<DataTableColumn[]>(() => [
    { key: 'name', label: 'Peserta' },
    {
        key: 'attendance_pct',
        label: 'Kehadiran',
        align: 'right',
        sortable: false,
    },
    {
        key: 'pre_test_score',
        label: 'Pre-test',
        align: 'right',
        sortable: false,
    },
    {
        key: 'post_test_score',
        label: 'Post-test',
        align: 'right',
        sortable: false,
    },
    { key: 'task_average', label: 'Tugas', align: 'right', sortable: false },
    {
        key: 'final_score',
        label: 'Nilai akhir',
        align: 'right',
        sortable: false,
    },
    { key: 'recommendation', label: 'Rekomendasi', sortable: false },
    { key: 'result', label: 'Status', sortable: false },
    { key: 'certificate', label: 'Sertifikat', sortable: false },
    ...(props.permissions.can_decide && !props.summary.is_finalized
        ? [{ key: 'actions', label: 'Aksi', sortable: false }]
        : []),
]);
const activeRows = computed<DataTableRow[]>(() =>
    props.rows.map((row) => ({ ...row, id: row.application_id })),
);
const graduationRow = (row: DataTableRow) => row as unknown as GraduationRow;
const inactiveColumns: DataTableColumn[] = [
    { key: 'name', label: 'Peserta' },
    { key: 'status', label: 'Status', sortable: false },
    { key: 'inactive_label', label: 'Keterangan', sortable: false },
];
const inactiveRows = computed<DataTableRow[]>(() =>
    props.inactiveParticipants.map((row) => ({
        ...row,
        id: row.application_id,
    })),
);

const finalReportStatusLabel = (status?: string | null): string => {
    if (!status) return 'Belum diajukan';
    return formatStatusLabel(status);
};

const returnFinalOpen = ref(false);
const returnFinalNote = ref('');
const returnFinalBusy = ref(false);
const submitReturnFinal = () => {
    if (!returnFinalNote.value.trim() || returnFinalBusy.value) return;
    returnFinalBusy.value = true;
    router.post(
        `/kegiatan/${props.activity.id}/laporan-akhir/kembalikan`,
        { note: returnFinalNote.value.trim() },
        {
            preserveScroll: true,
            onSuccess: () => {
                returnFinalOpen.value = false;
                returnFinalNote.value = '';
            },
            onFinish: () => (returnFinalBusy.value = false),
        },
    );
};
</script>

<template>
    <Head v-if="!embedded" :title="`Kelulusan — ${activity.title}`" />
    <div class="dashboard-compact space-y-3">
        <PageHeader
            :compact="embedded"
            :title="
                embedded
                    ? showGraduation
                        ? 'Penetapan Kelulusan'
                        : 'Laporan Akhir'
                    : `Penetapan Kelulusan — ${activity.title}`
            "
            :description="`Ambang kelulusan: Kehadiran ≥ ${activity.minimum_attendance}% dan Nilai Akhir ≥ ${activity.passing_score}. Posisi Anda: ${(permissions.position ?? '-').toUpperCase()}.`"
            :icon="GraduationCap"
        >
            <StatusPill :status="activity.status" />
            <a
                v-if="permissions.can_export"
                :href="`/kegiatan/${activity.id}/kelulusan/export`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <Download class="size-4" stroke-width="1.75" />
                Ekspor Excel
            </a>
            <a
                v-if="permissions.can_export"
                :href="`/kegiatan/${activity.id}/kelulusan/berita-acara`"
                target="_blank"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <FileText
                    class="size-4"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Berita Acara
            </a>
            <Button
                v-if="permissions.can_export && finalReport.path"
                type="button"
                variant="secondary"
                size="sm"
                @click="previewFinalReport"
            >
                <FileText
                    class="size-4"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Laporan Akhir
            </Button>
            <Link
                v-if="!embedded"
                :href="backHref"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <ArrowLeft
                    class="size-4"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Kembali
            </Link>
        </PageHeader>

        <Panel>
            <div class="card-surface space-y-4">
                <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div>
                        <dt class="text-small text-ink-secondary">
                            Peserta Aktif
                        </dt>
                        <dd
                            class="text-card-title mt-0.5 font-semibold text-ink tabular-nums"
                        >
                            {{ summary.active_count }}
                        </dd>
                        <dd class="text-small text-ink-muted">
                            Sudah ditetapkan: {{ summary.decided_count }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-small text-ink-secondary">
                            Dinyatakan Lulus
                        </dt>
                        <dd
                            class="text-card-title mt-0.5 font-semibold text-ink tabular-nums"
                        >
                            {{ summary.passed_count }}
                        </dd>
                        <dd class="text-small text-ink-muted">
                            Tidak lulus: {{ summary.failed_count }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-small text-ink-secondary">
                            Status Kelulusan
                        </dt>
                        <dd
                            class="text-card-title mt-0.5 font-semibold text-ink"
                        >
                            {{ summary.is_finalized ? 'Final' : 'Draft' }}
                        </dd>
                        <dd class="text-small text-ink-muted">
                            {{
                                summary.is_finalized
                                    ? 'Terkunci dalam snapshot'
                                    : 'Belum difinalkan'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-small text-ink-secondary">
                            Sertifikat (TTE)
                        </dt>
                        <dd
                            class="text-card-title mt-0.5 font-semibold text-ink tabular-nums"
                        >
                            {{ summary.tte_submitted_count }}
                        </dd>
                        <dd class="text-small text-ink-muted">
                            {{
                                summary.forwarded_to_finance
                                    ? 'Sudah diteruskan ke Keuangan'
                                    : 'Belum diteruskan ke Keuangan'
                            }}
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="blockers.blocked"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-inner border border-warning/30 bg-tag-amber-bg p-3"
                >
                    <div class="flex items-start gap-3">
                        <TriangleAlert
                            class="mt-0.5 size-5 shrink-0 text-warning"
                            stroke-width="1.75"
                            aria-hidden="true"
                        />
                        <div class="min-w-0">
                            <p class="font-bold text-ink">
                                Penetapan Kelulusan Diblokir Sementara
                            </p>
                            <p class="text-body mt-1 text-ink-secondary">
                                Masih terdapat
                                {{ blockers.ungraded_essays }} jawaban uraian
                                dan {{ blockers.ungraded_tasks }} tugas melewati
                                tenggat yang belum dinilai (total
                                {{ blockers.total_pending }}).
                            </p>
                        </div>
                    </div>
                    <Link
                        :href="blockers.grading_url"
                        :class="buttonVariants({ size: 'sm' })"
                    >
                        <ClipboardCheck
                            class="size-4"
                            stroke-width="1.75"
                            aria-hidden="true"
                        />
                        Buka Antrean Penilaian
                    </Link>
                </div>

                <section
                    id="laporan-akhir"
                    v-if="
                        showReport &&
                        (canSubmitFinalReport ||
                            canUploadFinalReport ||
                            canApproveInternalFinalReport ||
                            canApproveFinalReport ||
                            canApproveSpj ||
                            finalReport.status)
                    "
                    class="border-t border-border pt-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <h2
                                class="text-card-title inline-flex items-center gap-1.5 text-ink"
                            >
                                <FileText
                                    class="size-4 shrink-0 text-ink-muted"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Laporan Akhir &amp; SPJ
                            </h2>
                            <p class="text-small mt-1 text-ink-secondary">
                                Status laporan akhir:
                                {{ finalReportStatusLabel(finalReport.status) }}
                                <span v-if="finalReport.submitted_at">
                                    · Diajukan
                                    {{
                                        formatDateTime(finalReport.submitted_at)
                                    }}</span
                                >
                                <span v-if="finalReport.internal_approved_at">
                                    · Disetujui internal PJ
                                    {{
                                        formatDateTime(
                                            finalReport.internal_approved_at,
                                        )
                                    }}</span
                                >
                                <span v-if="finalReport.approved_at">
                                    · Disahkan
                                    {{
                                        formatDateTime(finalReport.approved_at)
                                    }}</span
                                >
                                <span v-if="finalReport.spj_approved_at">
                                    · SPJ disahkan
                                    {{
                                        formatDateTime(
                                            finalReport.spj_approved_at,
                                        )
                                    }}</span
                                >
                            </p>
                            <p
                                v-if="finalReport.internal_note"
                                class="text-small mt-1 text-ink-secondary"
                            >
                                Catatan internal PJ:
                                {{ finalReport.internal_note }}
                            </p>
                            <p
                                v-if="finalReport.note"
                                class="text-small mt-1 text-warning"
                            >
                                Catatan laporan akhir: {{ finalReport.note }}
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="canUploadFinalReport"
                                type="button"
                                size="sm"
                                variant="secondary"
                                @click="openUploadFinal"
                            >
                                <FileText
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                {{
                                    permissions.position === 'anggota'
                                        ? 'Bantu Unggah Draf'
                                        : 'Unggah Draf Laporan'
                                }}
                            </Button>
                            <Button
                                v-if="canSubmitFinalReport"
                                type="button"
                                size="sm"
                                @click="submitFinalReport"
                            >
                                <Send
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Ajukan Laporan Akhir
                            </Button>
                            <Button
                                v-if="canApproveInternalFinalReport"
                                type="button"
                                size="sm"
                                @click="approveInternalFinalReport"
                            >
                                <BadgeCheck
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Setujui Internal
                            </Button>
                            <Button
                                v-if="canApproveFinalReport"
                                type="button"
                                size="sm"
                                @click="approveFinalReport"
                            >
                                <BadgeCheck
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Sahkan Laporan Akhir
                            </Button>
                            <Button
                                v-if="canReturnFinalReport"
                                type="button"
                                size="sm"
                                variant="destructive"
                                @click="returnFinalOpen = true"
                            >
                                <X
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Kembalikan untuk Revisi
                            </Button>
                            <Button
                                v-if="canApproveSpj"
                                type="button"
                                size="sm"
                                variant="secondary"
                                @click="approveSpj"
                            >
                                Sahkan SPJ
                            </Button>
                            <Button
                                v-if="finalReport.path"
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="previewFinalReport"
                            >
                                <Eye
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Pratinjau Laporan
                            </Button>
                        </div>
                    </div>
                </section>

                <section
                    v-if="
                        showGraduation &&
                        (permissions.can_decide ||
                            permissions.can_finalize ||
                            permissions.can_reopen ||
                            permissions.can_submit_certificates ||
                            permissions.can_forward_to_finance ||
                            permissions.can_transition_status)
                    "
                    class="border-t border-border pt-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <h2
                                class="text-card-title inline-flex items-center gap-1.5 text-ink"
                            >
                                <Layers3
                                    class="size-4 shrink-0 text-ink-muted"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Aksi Kelulusan &amp; Alur Lanjutan
                            </h2>
                            <p class="text-small mt-1 text-ink-secondary">
                                {{
                                    permissions.can_decide
                                        ? 'Tetapkan kelulusan sesuai rekomendasi. Finalisasi kelulusan dilakukan oleh PJ.'
                                        : permissions.can_finalize ||
                                            permissions.can_reopen
                                          ? 'Finalisasi atau buka kembali kelulusan oleh PJ.'
                                          : permissions.can_submit_certificates
                                            ? summary.is_finalized
                                                ? 'Ajukan e-sertifikat peserta lulus untuk ditandatangani Pimpinan.'
                                                : 'E-sertifikat dapat diterbitkan setelah kelulusan ditetapkan Ketua dan disahkan PJ.'
                                            : 'Mode baca saja.'
                                }}
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="
                                    permissions.can_decide &&
                                    !summary.is_finalized
                                "
                                type="button"
                                variant="secondary"
                                class="text-primary"
                                :disabled="
                                    blockers.blocked ||
                                    summary.active_count === 0
                                "
                                @click="decideBulk"
                            >
                                <CircleCheck
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Tetapkan Massal Sesuai Rekomendasi
                            </Button>

                            <Button
                                v-if="
                                    permissions.can_finalize &&
                                    !summary.is_finalized
                                "
                                type="button"
                                :disabled="
                                    blockers.blocked || !summary.all_decided
                                "
                                @click="finalizeGraduation"
                            >
                                <Lock
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Finalisasi Kelulusan
                            </Button>

                            <Button
                                v-if="
                                    permissions.can_reopen &&
                                    summary.is_finalized
                                "
                                type="button"
                                variant="destructive"
                                :disabled="summary.has_signed_certificate"
                                @click="showReopenModal = true"
                            >
                                <LockOpen
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Buka Kembali (Khusus PJ)
                            </Button>

                            <Button
                                v-if="
                                    permissions.can_submit_certificates &&
                                    summary.is_finalized &&
                                    summary.passed_count >
                                        summary.tte_submitted_count
                                "
                                type="button"
                                variant="secondary"
                                class="border-success/35 text-success"
                                @click="submitCertificates"
                            >
                                <Award
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Ajukan Sertifikat
                            </Button>

                            <Button
                                v-if="
                                    permissions.can_forward_to_finance &&
                                    summary.is_finalized &&
                                    !summary.forwarded_to_finance
                                "
                                type="button"
                                variant="secondary"
                                class="text-primary"
                                @click="forwardToFinance"
                            >
                                <Send
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Teruskan ke Keuangan
                            </Button>

                            <Button
                                v-if="
                                    permissions.can_transition_status &&
                                    activity.status === 'open' &&
                                    activity.approval_status === 'approved'
                                "
                                type="button"
                                variant="secondary"
                                @click="transitionActivity('ongoing')"
                            >
                                <Play
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Mulai Pelaksanaan (Ongoing)
                            </Button>

                            <Button
                                v-if="
                                    permissions.can_transition_status &&
                                    activity.status === 'ongoing' &&
                                    summary.is_finalized
                                "
                                type="button"
                                @click="transitionActivity('completed')"
                            >
                                <CircleCheck
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Tutup Kegiatan (Completed)
                            </Button>

                            <Button
                                v-if="
                                    permissions.can_transition_status &&
                                    activity.status === 'completed'
                                "
                                type="button"
                                variant="secondary"
                                :disabled="!finalReport.approved_at"
                                :title="
                                    finalReport.approved_at
                                        ? ''
                                        : 'Laporan akhir harus disahkan Pimpinan sebelum diarsipkan.'
                                "
                                @click="transitionActivity('archived')"
                            >
                                <Archive
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Arsipkan Kegiatan
                            </Button>
                        </div>
                    </div>
                </section>
            </div>
        </Panel>

        <Panel v-if="showGraduation">
            <div class="card-surface space-y-4">
                <section>
                    <CardHeader title="Daftar Peserta Aktif" :icon="Users">
                        <template #actions>
                            <span
                                v-if="!permissions.can_decide"
                                class="text-small inline-flex items-center gap-1.5 font-semibold text-ink-secondary"
                            >
                                <Lock
                                    class="size-3.5 shrink-0"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Mode Baca Saja ({{
                                    (permissions.position ?? '-').toUpperCase()
                                }})
                            </span>
                        </template>
                    </CardHeader>

                    <DataTable
                        :columns="activeColumns"
                        :rows="activeRows"
                        row-key="id"
                        :searchable="false"
                        empty-title="Belum ada peserta aktif"
                        empty-description="Hanya peserta berstatus active_participant yang dinilai pada penetapan kelulusan."
                    >
                        <template #cell-name="{ row }">
                            <p class="font-semibold text-ink">{{ row.name }}</p>
                            <p class="text-small text-ink-muted">
                                {{ row.email }}
                            </p>
                        </template>
                        <template #cell-attendance_pct="{ row }"
                            >{{ row.attendance_pct }}%</template
                        >
                        <template #cell-pre_test_score="{ row }">{{
                            formatScore(row.pre_test_score as number | null)
                        }}</template>
                        <template #cell-post_test_score="{ row }">{{
                            formatScore(row.post_test_score as number | null)
                        }}</template>
                        <template #cell-task_average="{ row }">{{
                            formatScore(row.task_average as number | null)
                        }}</template>
                        <template #cell-final_score="{ row }">{{
                            formatScore(row.final_score as number | null)
                        }}</template>
                        <template #cell-recommendation="{ row }">
                            <StatusPill
                                :status="
                                    row.system_recommendation === 'passed'
                                        ? 'Lulus'
                                        : 'Ditolak'
                                "
                            />
                            <ul
                                v-if="
                                    (row.recommendation_reasons as string[])
                                        ?.length
                                "
                                class="text-small mt-1.5 space-y-0.5 text-danger"
                            >
                                <li
                                    v-for="(
                                        reason, index
                                    ) in row.recommendation_reasons as string[]"
                                    :key="index"
                                >
                                    {{ reason }}
                                </li>
                            </ul>
                        </template>
                        <template #cell-result="{ row }">
                            <StatusPill
                                v-if="row.result"
                                :status="String(row.result)"
                            />
                            <span v-else class="text-small text-ink-secondary"
                                >Belum ditetapkan</span
                            >
                            <p
                                v-if="row.is_override"
                                class="text-small mt-1 font-medium text-warning"
                            >
                                Override: {{ row.override_reason }}
                            </p>
                        </template>
                        <template #cell-certificate="{ row }">
                            <template v-if="row.document_number">
                                <p class="text-small font-semibold text-ink">
                                    {{ row.document_number }}
                                </p>
                                <p class="text-small text-ink-muted">
                                    {{ row.tte_status_label }}
                                </p>
                                <p
                                    v-if="
                                        (
                                            row.tte_document as GraduationRow['tte_document']
                                        )?.render_status === 'failed'
                                    "
                                    class="text-small mt-0.5 font-semibold text-danger"
                                >
                                    PDF gagal dibuat
                                </p>
                                <div
                                    v-if="row.tte_document"
                                    class="mt-1.5 flex flex-wrap gap-1.5"
                                >
                                    <button
                                        type="button"
                                        :class="
                                            buttonVariants({
                                                variant: 'secondary',
                                                size: 'sm',
                                            })
                                        "
                                        @click="
                                            openPreview(
                                                `/sertifikat/${(row.tte_document as GraduationRow['tte_document'])!.id}/pratinjau`,
                                                `Pratinjau Sertifikat ${row.document_number ?? ''}`.trim(),
                                            )
                                        "
                                    >
                                        <Eye
                                            class="size-3.5"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        Pratinjau
                                    </button>
                                    <Button
                                        v-if="
                                            permissions.can_submit_certificates &&
                                            (
                                                row.tte_document as GraduationRow['tte_document']
                                            )?.tte_status === 'pending_tte'
                                        "
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        class="border-warning/40 text-warning"
                                        @click="
                                            regenerateCertificate(
                                                (row.tte_document as GraduationRow['tte_document'])!
                                                    .id,
                                            )
                                        "
                                    >
                                        <RefreshCw
                                            class="size-3.5"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        Buat Ulang PDF
                                    </Button>
                                </div>
                            </template>
                            <span v-else class="text-small text-ink-muted"
                                >-</span
                            >
                        </template>
                        <template #cell-actions="{ row }">
                            <div class="flex flex-wrap justify-end gap-1.5">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    class="text-primary"
                                    :disabled="blockers.blocked"
                                    @click="
                                        decideRecommended(graduationRow(row))
                                    "
                                >
                                    <Check
                                        class="size-4"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    Sesuai Rekomendasi
                                </Button>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    class="border-warning/40 text-warning"
                                    :disabled="blockers.blocked"
                                    @click="
                                        openOverrideModal(
                                            graduationRow(row),
                                            row.system_recommendation ===
                                                'passed'
                                                ? 'failed'
                                                : 'passed',
                                        )
                                    "
                                >
                                    <Pencil
                                        class="size-4"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    Override
                                </Button>
                            </div>
                        </template>
                    </DataTable>
                </section>

                <section class="border-t border-border pt-4">
                    <CardHeader
                        title="Peserta Tidak Aktif (Tidak Ikut Dinilai)"
                        subtitle="Peserta yang tidak pernah presensi, mengundurkan diri, atau digantikan peserta cadangan."
                        :icon="UserX"
                    />

                    <DataTable
                        :columns="inactiveColumns"
                        :rows="inactiveRows"
                        row-key="id"
                        empty-title="Tidak ada peserta tidak aktif"
                        empty-description="Seluruh peserta terpilih aktif mengikuti kegiatan."
                    >
                        <template #cell-name="{ row }"
                            ><p class="font-semibold text-ink">
                                {{ row.name }}
                            </p>
                            <p class="text-small text-ink-muted">
                                {{ row.email }}
                            </p></template
                        >
                        <template #cell-status="{ row }"
                            ><StatusPill :status="String(row.status)"
                        /></template>
                    </DataTable>
                </section>
            </div>
        </Panel>

        <Modal
            :open="overrideTarget !== null"
            title="Override Keputusan Kelulusan"
            @update:open="setOverrideOpen"
        >
            <template v-if="overrideTarget">
                <p class="text-body text-ink-secondary">
                    Peserta:
                    <span class="font-semibold text-ink">{{
                        overrideTarget.name
                    }}</span
                    >. Rekomendasi sistem:
                    {{
                        overrideTarget.system_recommendation === 'passed'
                            ? 'Lulus'
                            : 'Tidak Lulus'
                    }}.
                </p>
                <div class="mt-4 space-y-3">
                    <div class="space-y-1.5">
                        <label
                            for="override-choice"
                            class="text-body block font-semibold text-ink"
                        >
                            Keputusan Baru
                        </label>
                        <InputIcon :icon="GraduationCap">
                            <select
                                id="override-choice"
                                v-model="overrideChoice"
                                :class="selectClass"
                            >
                                <option value="passed">Lulus</option>
                                <option value="failed">Tidak Lulus</option>
                            </select>
                        </InputIcon>
                    </div>
                    <div class="space-y-1.5">
                        <label
                            for="override-reason"
                            class="text-body block font-semibold text-ink"
                        >
                            Alasan Override (Wajib)
                        </label>
                        <Textarea
                            id="override-reason"
                            v-model="overrideReason"
                            rows="3"
                            placeholder="Tuliskan pertimbangan resmi perubahan rekomendasi..."
                        />
                    </div>
                </div>
            </template>
            <template #footer>
                <Button
                    type="button"
                    variant="secondary"
                    @click="overrideTarget = null"
                >
                    <X class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Batal
                </Button>
                <Button
                    type="button"
                    :disabled="!overrideReason.trim()"
                    @click="submitOverride"
                >
                    <Save
                        class="size-4"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Simpan Override
                </Button>
            </template>
        </Modal>

        <Modal
            :open="showReopenModal"
            title="Buka Kembali Kelulusan"
            @update:open="setReopenOpen"
        >
            <p class="text-body text-ink-secondary">
                Hanya Penanggung Jawab (PJ) yang dapat membuka kembali kelulusan
                selama sertifikat belum ditandatangani (TTE).
            </p>
            <div class="mt-4 space-y-1.5">
                <label
                    for="reopen-reason"
                    class="text-body block font-semibold text-ink"
                >
                    Alasan Pembukaan Kembali (Wajib)
                </label>
                <Textarea
                    id="reopen-reason"
                    v-model="reopenReason"
                    rows="3"
                    placeholder="Jelaskan alasan revisi kelulusan..."
                />
            </div>
            <template #footer>
                <Button
                    type="button"
                    variant="secondary"
                    @click="showReopenModal = false"
                >
                    <X class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Batal
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="reopenReason.trim().length < 3"
                    @click="submitReopen"
                >
                    <LockOpen
                        class="size-4"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Buka Kembali
                </Button>
            </template>
        </Modal>

        <FormModal
            :open="uploadFinalOpen"
            title="Unggah Draf Laporan Akhir"
            description="Unggah laporan akhir dalam format PDF. Draf ini menggantikan laporan hasil generate otomatis saat diajukan."
            form-id="upload-final-report-form"
            :processing="uploadFinalBusy"
            submit-label="Unggah"
            @update:open="setUploadFinalOpen"
        >
            <form
                id="upload-final-report-form"
                class="grid gap-3"
                @submit.prevent="uploadFinalReport"
            >
                <FormField
                    label="Berkas laporan akhir (PDF)"
                    for-id="final-report-file"
                    required
                    hint="Maksimal 10 MB."
                >
                    <input
                        id="final-report-file"
                        type="file"
                        accept=".pdf"
                        required
                        class="text-body file:text-small block h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 py-2 text-ink file:mr-2 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1 file:font-semibold file:text-primary"
                        @change="onUploadFinalFile"
                    />
                </FormField>
                <FormField
                    label="Catatan (opsional)"
                    for-id="final-report-note"
                >
                    <Input
                        id="final-report-note"
                        v-model="uploadFinalNote"
                        placeholder="Catatan untuk Pimpinan"
                    />
                </FormField>
            </form>
        </FormModal>

        <Modal
            :open="returnFinalOpen"
            title="Kembalikan Laporan Akhir untuk Revisi"
            @update:open="
                (open) => {
                    returnFinalOpen = open;
                    if (!open) returnFinalNote = '';
                }
            "
        >
            <p class="text-body text-ink-secondary">
                Laporan akhir akan dikembalikan ke Ketua Panitia untuk
                diperbaiki dan diajukan ulang.
            </p>
            <div class="mt-4 space-y-1.5">
                <label
                    for="return-final-note"
                    class="text-body block font-semibold text-ink"
                >
                    Catatan Revisi (Wajib)
                </label>
                <Textarea
                    id="return-final-note"
                    v-model="returnFinalNote"
                    rows="3"
                    placeholder="Tuliskan bagian laporan akhir yang perlu direvisi..."
                />
            </div>
            <template #footer>
                <Button
                    type="button"
                    variant="secondary"
                    @click="returnFinalOpen = false"
                >
                    <X class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Batal
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    :disabled="!returnFinalNote.trim() || returnFinalBusy"
                    @click="submitReturnFinal"
                >
                    Kembalikan Laporan
                </Button>
            </template>
        </Modal>

        <PdfPreviewModal
            v-model:open="previewOpen"
            :src="previewSrc"
            :title="previewTitle"
        />
    </div>
</template>
