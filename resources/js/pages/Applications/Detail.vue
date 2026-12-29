<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import jsQR from 'jsqr';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { ArrowLeft, ArrowRight, Award, Banknote, BookOpen, CalendarDays, Camera, CameraOff, ChartColumn, Check, ClipboardCheck, Clock, Download, Eye, GraduationCap, History, LogOut, MapPin, NotebookPen, Paperclip, Pencil, Plus, QrCode, ScanLine, Send, ShieldCheck, Target, Trash2, TriangleAlert, Type, Upload, Video, WalletCards } from '@lucide/vue';
import CertificateQr from '@/components/CertificateQr.vue';
import DetailItem from '@/components/DetailItem.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import StatusPill from '@/components/StatusPill.vue';
import type { TagTone } from '@/components/TagChip.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { alertAction } from '@/lib/confirm';
import { formatDate, formatDateTime } from '@/lib/date';
import { formatRupiah } from '@/lib/status';

type DocumentRow = { id: number; type: string; status: string; review_note: string | null; download_url: string };
type HistoryRow = { from_label: string; to_label: string; note: string | null; created_at: string };
type ClaimRoute = { from: string; to: string; amount: number | string };
type TaskRow = {
    key: string;
    label: string;
    title: string;
    instructions?: string | null;
    due_at?: string | null;
    status?: string | null;
    submitted_at?: string | null;
    score?: number | null;
    feedback?: string | null;
    is_past_due?: boolean;
    download_url?: string | null;
    post_url: string | null;
    accept: string;
    acceptLabel: string;
    maxLabel: string;
};

const props = defineProps<{ application: any }>();

const withdrawReason = reactive<Record<number, string>>({});
const busy = ref<number | null>(null);
const sessionsOpen = ref(false);
const materialsOpen = ref(false);
const tasksOpen = ref(false);
const rtlOpen = ref(false);
const claimsOpen = ref(false);
const historyOpen = ref(false);
const certificatesOpen = ref(false);

const taskFiles = reactive<Record<string, File>>({});
const taskInputVersions = reactive<Record<string, number>>({});
const taskBusy = ref<string | null>(null);
const taskErrors = reactive<Record<string, string>>({});

const claimFormOpen = ref(false);
const claimEditingId = ref<number | null>(null);
const claimAmount = ref(0);
const claimNote = ref('');
const claimRoutes = ref<ClaimRoute[]>([{ from: '', to: '', amount: '' }]);
const claimFiles = ref<File[]>([]);
const claimBusy = ref(false);
const claimErrors = ref<Record<string, string>>({});
const claimErrorList = computed(() => Object.values(claimErrors.value));

const certPreviewOpen = ref(false);
const certPreviewSrc = ref<string | null>(null);
const certPreviewTitle = ref('Pratinjau Sertifikat');

const scanOpen = ref(false);
const scanSessions = computed<any[]>(() => props.application.scan_sessions ?? []);
const scanSessionId = ref<number | string>('');
const scanToken = ref('');
const scanError = ref('');
const scanBusy = ref(false);
const scanning = ref(false);
const scanVideo = ref<HTMLVideoElement | null>(null);
const scanCanvas = ref<HTMLCanvasElement | null>(null);
let scanStream: MediaStream | null = null;
let scanRaf: number | null = null;

const selectedScanSession = computed(() => scanSessions.value.find((s) => String(s.id) === String(scanSessionId.value)));

const defaultTaskMimes = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'zip'];
const taskMimes = (mimes?: string[] | string | null): string[] => {
    if (Array.isArray(mimes) && mimes.length) return mimes;
    if (typeof mimes === 'string' && mimes.trim()) return mimes.replace(/[\[\]"]/g, '').split(',').map((m) => m.trim()).filter(Boolean);
    return defaultTaskMimes;
};
const taskAccept = (mimes?: string[] | string | null): string => taskMimes(mimes).map((m) => `.${m.replace(/^\./, '')}`).join(',');

const taskRows = computed<TaskRow[]>(() => {
    const definitions = (props.application.task_definitions ?? []).map((t: any) => ({
        key: `def-${t.id}`,
        label: 'Tugas kegiatan',
        title: t.title,
        instructions: t.instructions,
        due_at: t.due_at,
        status: t.status,
        submitted_at: t.submitted_at,
        score: t.score,
        feedback: t.feedback,
        is_past_due: t.is_past_due,
        download_url: t.download_url,
        post_url: `/tugas/${t.id}`,
        accept: taskAccept(t.allowed_mimes),
        acceptLabel: taskMimes(t.allowed_mimes).join(', '),
        maxLabel: `Maks ${Math.round((t.max_size_kb ?? 20480) / 1024)} MB`,
    }));
    const sessionTasks = (props.application.session_tasks ?? []).map((t: any) => ({
        key: `ses-${t.task_id}`,
        label: t.session_title ? `Tugas sesi ${t.session_title}` : 'Tugas sesi',
        title: t.title,
        instructions: t.instructions,
        due_at: t.due_at,
        status: t.status,
        submitted_at: t.submitted_at,
        score: t.score,
        feedback: t.feedback,
        is_past_due: t.is_past_due,
        download_url: t.download_url,
        post_url: t.id ? `/sesi/${t.session_id}/tugas/${t.id}` : null,
        accept: taskAccept(null),
        acceptLabel: defaultTaskMimes.join(', '),
        maxLabel: 'Maks 20 MB',
    }));

    return [...definitions, ...sessionTasks];
});

const pickTaskFile = (key: string, event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (file) taskFiles[key] = file;
    taskErrors[key] = '';
};

const uploadTask = (row: TaskRow) => {
    const file = taskFiles[row.key];
    if (!file || !row.post_url || taskBusy.value === row.key) return;
    taskBusy.value = row.key;
    taskErrors[row.key] = '';
    const data = new FormData();
    data.append('file', file);
    router.post(row.post_url, data, {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            delete taskFiles[row.key];
            taskInputVersions[row.key] = (taskInputVersions[row.key] ?? 0) + 1;
        },
        onError: (err) => {
            taskErrors[row.key] = String((err as Record<string, string>).file ?? 'Berkas gagal diunggah.');
        },
        onFinish: () => {
            taskBusy.value = null;
        },
    });
};

const materialTypeLabels: Record<string, string> = {
    materi: 'Materi',
    bahan_tayang: 'Bahan Tayang',
};

const materialTypeLabel = (type?: string): string => materialTypeLabels[type ?? ''] ?? type ?? 'Materi';

const formatSize = (bytes?: number | null): string => {
    if (!bytes) return '-';
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${Math.round((bytes / 1024 / 1024) * 10) / 10} MB`;
};

const taskStatusLabels: Record<string, string> = {
    pending: 'Belum dikumpulkan',
    late: 'Lewat tenggat',
    submitted: 'Dikumpulkan',
    graded: 'Dinilai',
    draft: 'Belum dikumpulkan',
    in_progress: 'Belum dikumpulkan',
};

const taskStatusTones: Record<string, TagTone> = {
    pending: 'slate',
    late: 'red',
    submitted: 'blue',
    graded: 'green',
};

const taskStatusLabel = (status?: string): string => taskStatusLabels[status ?? ''] ?? status ?? 'Belum dikumpulkan';

const rtlTone = (state?: string): TagTone => {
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

const rtlCountdown = (days?: number | null): string => {
    if (days === null || days === undefined) return 'Tenggat belum ditetapkan';
    if (days > 0) return `Sisa ${days} hari`;
    if (days === 0) return 'Tenggat hari ini';
    return `Terlambat ${Math.abs(days)} hari`;
};

const rtlDueLabel = (report: any): string =>
    `${report.due_date ? formatDate(report.due_date) : '-'} · ${rtlCountdown(report.remaining_days)}`;

const confirmPresence = (id: number) => {
    busy.value = id;
    router.post(`/pendaftaran/${id}/konfirmasi`, {}, { preserveScroll: true, onFinish: () => (busy.value = null) });
};

const withdraw = async (id: number) => {
    const reason = (withdrawReason[id] ?? '').trim();
    if (reason.length < 3) {
        await alertAction('Tuliskan alasan pengunduran diri terlebih dahulu.');
        return;
    }
    busy.value = id;
    router.post(
        `/pendaftaran/${id}/mengundurkan-diri`,
        { reason },
        {
            preserveScroll: true,
            onSuccess: () => {
                withdrawReason[id] = '';
            },
            onFinish: () => (busy.value = null),
        },
    );
};

const documentsOf = (app: any): DocumentRow[] => (app.documents ?? []) as DocumentRow[];
const historiesOf = (app: any): HistoryRow[] => (app.histories ?? []) as HistoryRow[];

const documentStatusLabel = (status: string): string => {
    const labels: Record<string, string> = {
        uploaded: 'Terunggah',
        valid: 'Valid',
        needs_revision: 'Perlu Revisi',
        rejected: 'Ditolak',
    };

    return labels[status] ?? status;
};

const claimWindowOpen = computed(() => props.application.claim_window?.is_open ?? true);

function safeParse(value: string): any[] {
    try {
        const parsed = JSON.parse(value);
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

const resetClaimForm = () => {
    claimEditingId.value = null;
    claimAmount.value = 0;
    claimNote.value = '';
    claimRoutes.value = [{ from: '', to: '', amount: '' }];
    claimFiles.value = [];
    claimErrors.value = {};
};

const openClaimCreate = () => {
    resetClaimForm();
    claimFormOpen.value = true;
};

const cancelClaimForm = () => {
    resetClaimForm();
    claimFormOpen.value = false;
};

const editClaim = (claim: any) => {
    resetClaimForm();
    claimEditingId.value = claim.id;
    claimAmount.value = Number(claim.amount ?? 0);
    claimNote.value = claim.note ?? '';
    const parsed = typeof claim.routes === 'string' ? safeParse(claim.routes) : claim.routes;
    claimRoutes.value = Array.isArray(parsed) && parsed.length
        ? parsed.map((r: any) => ({ from: r.from ?? '', to: r.to ?? '', amount: r.amount ?? '' }))
        : [{ from: '', to: '', amount: '' }];
    claimFormOpen.value = true;
};

const addClaimRoute = () => claimRoutes.value.push({ from: '', to: '', amount: '' });

const removeClaimRoute = (index: number) => {
    if (claimRoutes.value.length > 1) claimRoutes.value.splice(index, 1);
};

const onClaimFiles = (event: Event) => {
    const input = event.target as HTMLInputElement;
    claimFiles.value = input.files ? Array.from(input.files) : [];
};

const submitClaim = () => {
    if (claimBusy.value) return;
    claimBusy.value = true;
    claimErrors.value = {};
    const data = new FormData();
    data.append('amount', String(claimAmount.value));
    data.append('note', claimNote.value);
    claimRoutes.value.forEach((route, index) => {
        data.append(`routes[${index}][from]`, route.from);
        data.append(`routes[${index}][to]`, route.to);
        if (route.amount !== '' && route.amount !== null) {
            data.append(`routes[${index}][amount]`, String(route.amount));
        }
    });
    claimFiles.value.forEach((file, index) => data.append(`receipts[${index}]`, file));
    const url = claimEditingId.value
        ? `/kegiatan/${props.application.activity.id}/keuangan/klaim/${claimEditingId.value}/revisi`
        : `/kegiatan/${props.application.activity.id}/keuangan/klaim`;
    router.post(url, data, {
        forceFormData: true,
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            resetClaimForm();
            claimFormOpen.value = false;
        },
        onError: (err) => {
            claimErrors.value = err as Record<string, string>;
        },
        onFinish: () => {
            claimBusy.value = false;
        },
    });
};

const tteStatusLabel = (status: string): string => {
    const labels: Record<string, string> = {
        signed: 'Terbit & Bertanda Tangan',
        revoked: 'Dicabut',
        pending_tte: 'Menunggu Tanda Tangan',
    };

    return labels[status] ?? status;
};

const openCertificatePreview = (cert: any) => {
    certPreviewSrc.value = cert.preview_url;
    certPreviewTitle.value = `Pratinjau Sertifikat — ${props.application.activity.title}`;
    certPreviewOpen.value = true;
};

const stopScanCamera = () => {
    scanning.value = false;
    if (scanRaf) cancelAnimationFrame(scanRaf);
    scanRaf = null;
    scanStream?.getTracks().forEach((track) => track.stop());
    scanStream = null;
};

const submitScan = () => {
    if (!scanSessionId.value || !scanToken.value.trim()) {
        scanError.value = 'Pilih sesi dan masukkan kode QR.';
        return;
    }
    const session = selectedScanSession.value;
    if (session && new Date(session.ends_at).getTime() <= Date.now()) {
        scanError.value = 'Sesi sudah berakhir. Presensi tidak dapat dilakukan.';
        return;
    }
    scanError.value = '';
    scanBusy.value = true;
    router.post(
        `/sesi/${scanSessionId.value}/presensi`,
        { token: scanToken.value.trim() },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (scanBusy.value = false),
            onSuccess: () => {
                scanToken.value = '';
                stopScanCamera();
            },
            onError: (err) => {
                scanError.value = String((err as Record<string, string>).token ?? 'Presensi gagal dikirim.');
            },
        },
    );
};

const scanTick = () => {
    if (!scanning.value || !scanVideo.value || !scanCanvas.value) return;
    if (scanVideo.value.readyState === scanVideo.value.HAVE_ENOUGH_DATA) {
        const width = scanVideo.value.videoWidth;
        const height = scanVideo.value.videoHeight;
        scanCanvas.value.width = width;
        scanCanvas.value.height = height;
        const ctx = scanCanvas.value.getContext('2d');
        if (ctx && width > 0 && height > 0) {
            ctx.drawImage(scanVideo.value, 0, 0, width, height);
            const image = ctx.getImageData(0, 0, width, height);
            const code = jsQR(image.data, image.width, image.height);
            if (code?.data) {
                handleScan(code.data);
                return;
            }
        }
    }
    scanRaf = requestAnimationFrame(scanTick);
};

const handleScan = (text: string) => {
    let scannedToken = text.trim();
    try {
        const parsed = new URL(scannedToken);
        const tokenParam = parsed.searchParams.get('token');
        const sessionParam = parsed.searchParams.get('sesi');
        if (tokenParam) scannedToken = tokenParam;
        if (sessionParam) {
            const known = scanSessions.value.find((item) => String(item.id) === String(sessionParam));
            if (!known) {
                scanError.value = 'Sesi sudah berakhir atau tidak tersedia untuk presensi.';
                stopScanCamera();
                return;
            }
            scanSessionId.value = sessionParam;
        }
    } catch {
        // token mentah (bukan URL)
    }
    scanToken.value = scannedToken;
    stopScanCamera();
    submitScan();
};

const startScanCamera = async () => {
    scanError.value = '';
    if (!navigator.mediaDevices?.getUserMedia) {
        scanError.value = 'Kamera tidak tersedia di perangkat ini. Gunakan input kode QR manual.';
        return;
    }
    try {
        scanStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        if (scanVideo.value) {
            scanVideo.value.srcObject = scanStream;
            await scanVideo.value.play();
        }
        scanning.value = true;
        scanTick();
    } catch {
        scanError.value = 'Izin kamera ditolak atau kamera tidak tersedia. Gunakan input kode QR manual.';
        stopScanCamera();
    }
};

watch(scanOpen, (open) => {
    if (open) {
        scanError.value = '';
        scanToken.value = '';
        if (!scanSessions.value.some((s) => String(s.id) === String(scanSessionId.value))) {
            scanSessionId.value = scanSessions.value[0]?.id ?? '';
        }
    } else {
        stopScanCamera();
    }
});

onBeforeUnmount(stopScanCamera);
</script>

<template>
    <Head :title="`Detail Kegiatan — ${application.activity.title}`" />
    <div class="space-y-3">
        <PageHeader :title="application.activity.title" :description="application.status_label" :icon="CalendarDays">
            <Link
                href="/kegiatan-saya"
                class="inline-flex min-h-11 items-center gap-2 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft active:bg-surface-soft/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35 md:min-h-10"
            >
                <ArrowLeft class="size-4" />Kembali ke Kegiatan Saya
            </Link>
        </PageHeader>

        <Panel><div class="card-surface">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusPill :status="application.status" />
                        <span class="text-small font-semibold text-ink-secondary">
                            {{ application.status_label }}
                            <span v-if="application.registration_code"> · Kode {{ application.registration_code }}</span>
                        </span>
                    </div>
                    <p v-if="application.class_info" class="mt-2 text-body text-ink-secondary">
                        Kelas: <span class="font-semibold text-ink">{{ application.class_info.name }}</span>
                    </p>
                </div>

                <div class="flex flex-wrap gap-2 text-small font-semibold">
                    <Link
                        v-if="application.status === 'draft' || application.status === 'needs_revision'"
                        :href="`/kegiatan/${application.activity.id}/daftar`"
                        :class="buttonVariants({ size: 'sm' })"
                    >
                        <ArrowRight class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Lanjutkan Pendaftaran
                    </Link>
                    <Button
                        v-if="application.sessions?.length"
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="sessionsOpen = true"
                    >
                        <CalendarDays class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Jadwal Sesi
                    </Button>
                    <Button
                        v-if="application.status === 'active_participant'"
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="materialsOpen = true"
                    >
                        <BookOpen class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Materi
                    </Button>
                    <Button
                        v-if="application.task_definitions?.length || application.session_id"
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="tasksOpen = true"
                    >
                        <NotebookPen class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Tugas
                    </Button>
                    <Button
                        v-if="application.status === 'active_participant'"
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="claimsOpen = true"
                    >
                        <Banknote class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Klaim Perjalanan
                    </Button>
                    <Button
                        v-if="application.rtl_report"
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="rtlOpen = true"
                    >
                        <Target class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Laporan RTL · {{ application.rtl_report.state_label }}
                    </Button>
                    <Link
                        v-if="application.graduation_summary"
                        :href="`/pendaftaran/${application.id}/hasil-kelulusan`"
                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                    >
                        <GraduationCap class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Rincian Kelulusan
                    </Link>
                    <template v-if="['selected', 'confirmed', 'active_participant', 'passed', 'failed'].includes(application.status)">
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            @click="scanOpen = true"
                        >
                            <ScanLine class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Scan Presensi
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            @click="historyOpen = true"
                        >
                            <History class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Riwayat Presensi
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            @click="certificatesOpen = true"
                        >
                            <Award class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Sertifikat Saya
                        </Button>
                    </template>
                </div>
            </div>

            <p
                v-if="application.revision_note"
                class="mt-3 rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-small text-tag-amber-text"
            >
                Catatan revisi: {{ application.revision_note }}
            </p>

            <div
                v-if="application.can?.confirm || application.can?.withdraw"
                class="soft-inner mt-3 flex flex-wrap items-center gap-2 p-3"
            >
                <Button
                    v-if="application.can?.confirm"
                    type="button"
                    size="sm"
                    :disabled="busy === application.id"
                    @click="confirmPresence(application.id)"
                >
                    <Check class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Konfirmasi Hadir
                </Button>
                <template v-if="application.can?.withdraw">
                    <Input
                        v-model="withdrawReason[application.id]"
                        type="text"
                        placeholder="Alasan mengundurkan diri"
                        class="min-w-[200px] flex-1 disabled:opacity-60"
                        :icon="Type"
                    />
                    <Button
                        type="button"
                        size="sm"
                        variant="destructive"
                        :disabled="busy === application.id"
                        @click="withdraw(application.id)"
                    >
                        <LogOut class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Mengundurkan Diri
                    </Button>
                </template>
            </div>
        </div></Panel>

        <Panel v-if="application.documents?.length"><div class="card-surface">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <Paperclip class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Berkas Persyaratan
            </h2>
            <div class="mt-3 space-y-1.5">
                <div
                    v-for="doc in documentsOf(application)"
                    :key="doc.id"
                    class="item-surface flex flex-wrap items-center justify-between gap-2 p-3 text-small"
                >
                    <span class="text-ink">
                        <span class="font-semibold">{{ doc.type }}</span> ·
                        {{ documentStatusLabel(doc.status) }}
                        <span v-if="doc.review_note" class="text-ink-secondary">({{ doc.review_note }})</span>
                    </span>
                    <a :href="doc.download_url" class="inline-flex items-center gap-1.5 font-semibold text-primary hover:underline">
                        <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Unduh
                    </a>
                </div>
            </div>
        </div></Panel>

        <Panel v-if="application.score_summary || application.attendance_pct !== null"><div class="card-surface">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <ChartColumn class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Ringkasan Penilaian
            </h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-5">
                <div class="soft-inner p-3">
                    <p class="inline-flex items-center gap-1.5 text-small text-ink-secondary">
                        <ScanLine class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Kehadiran
                    </p>
                    <p class="mt-0.5 text-body font-bold text-ink tabular-nums">{{ application.attendance_pct ?? 0 }}%</p>
                </div>
                <div class="soft-inner p-3">
                    <p class="inline-flex items-center gap-1.5 text-small text-ink-secondary">
                        <ClipboardCheck class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Pre-test
                    </p>
                    <p class="mt-0.5 text-body font-bold text-ink tabular-nums">{{ application.score_summary?.pretest ?? '-' }}</p>
                </div>
                <div class="soft-inner p-3">
                    <p class="inline-flex items-center gap-1.5 text-small text-ink-secondary">
                        <ClipboardCheck class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Post-test
                    </p>
                    <p class="mt-0.5 text-body font-bold text-ink tabular-nums">{{ application.score_summary?.posttest ?? '-' }}</p>
                </div>
                <div class="soft-inner p-3">
                    <p class="inline-flex items-center gap-1.5 text-small text-ink-secondary">
                        <NotebookPen class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Rata-rata Tugas
                    </p>
                    <p class="mt-0.5 text-body font-bold text-ink tabular-nums">{{ application.score_summary?.task_average ?? '-' }}</p>
                </div>
                <div class="soft-inner p-3">
                    <p class="inline-flex items-center gap-1.5 text-small text-ink-secondary">
                        <ChartColumn class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Nilai Akhir
                    </p>
                    <p class="mt-0.5 text-body font-bold text-ink tabular-nums">{{ application.score_summary?.final_score ?? '-' }}</p>
                </div>
            </div>
        </div></Panel>

        <Panel v-if="application.graduation_summary"><div class="card-surface">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 text-table-head text-ink-secondary">
                        <GraduationCap class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Hasil Kelulusan:
                    </span>
                    <StatusPill :status="application.graduation_summary.result" />
                    <span class="text-body font-bold text-ink">{{ application.graduation_summary.result_label }}</span>
                </div>
                <div v-if="application.graduation_summary.certificate_status" class="text-small font-semibold text-primary">
                    Status Sertifikat: {{ application.graduation_summary.certificate_status }}
                    <span v-if="application.graduation_summary.document_number" class="text-ink-secondary">
                        ({{ application.graduation_summary.document_number }})
                    </span>
                </div>
            </div>
            <p
                v-if="application.graduation_summary.result === 'failed' && application.graduation_summary.reason"
                class="mt-2 text-small text-danger"
            >
                Alasan: {{ application.graduation_summary.reason }}
            </p>
        </div></Panel>

        <Panel v-if="application.histories?.length"><div class="card-surface">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <History class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Riwayat Status
            </h2>
            <ul class="mt-3 space-y-1 text-small text-ink-secondary">
                <li v-for="(h, index) in historiesOf(application)" :key="index">
                    {{ h.from_label }} → <span class="font-semibold text-ink">{{ h.to_label }}</span>
                    <span v-if="h.note"> · {{ h.note }}</span>
                </li>
            </ul>
        </div></Panel>

        <Modal
            v-model:open="sessionsOpen"
            title="Jadwal Sesi"
            :description="application.class_info?.name ?? application.activity.title"
        >
            <div v-if="application.sessions?.length" class="space-y-2">
                <div v-for="s in application.sessions" :key="s.id" class="item-surface p-3 text-small">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="font-semibold text-ink">{{ s.title }}</p>
                            <p class="mt-1 text-ink-secondary">
                                Mulai {{ formatDateTime(s.starts_at) }}
                                <span class="block">Selesai {{ formatDateTime(s.ends_at) }}</span>
                            </p>
                            <p v-if="s.total_jp" class="mt-1 text-ink-secondary">{{ s.total_jp }} JP</p>
                            <p v-if="s.facilitator?.name" class="mt-1 text-ink-secondary">
                                Fasilitator: {{ s.facilitator.name }}
                            </p>
                        </div>
                        <a
                            v-if="s.meeting_url"
                            :href="s.meeting_url"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1.5 font-semibold text-primary hover:underline active:opacity-70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35"
                        >
                            <Video class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Tautan Daring
                        </a>
                    </div>
                </div>
            </div>
            <p v-else class="text-body text-ink-muted">Jadwal sesi belum tersedia.</p>
        </Modal>

        <Modal
            v-model:open="materialsOpen"
            title="Materi Pembelajaran"
            description="Materi sesi yang dapat diunduh selama Anda berstatus peserta aktif."
        >
            <div v-if="application.materials?.length" class="space-y-2">
                <div
                    v-for="m in application.materials"
                    :key="m.id"
                    class="item-surface flex flex-wrap items-start justify-between gap-2 p-3 text-small"
                >
                    <div class="min-w-0">
                        <p class="font-semibold text-ink">{{ m.title }}</p>
                        <p v-if="m.description" class="mt-1 whitespace-pre-wrap text-ink-secondary">{{ m.description }}</p>
                        <p class="mt-1 text-ink-muted">{{ materialTypeLabel(m.material_type) }}<span v-if="m.size">, ukuran {{ formatSize(m.size) }}</span></p>
                        <p v-if="m.created_at" class="text-ink-muted">Diunggah {{ formatDate(m.created_at) }}</p>
                    </div>
                    <a
                        :href="`/materi/${m.id}`"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-3 text-small font-semibold text-primary transition hover:bg-surface-soft active:bg-surface-soft/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35 md:min-h-9"
                    >
                        <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Unduh
                    </a>
                </div>
            </div>
            <p v-else class="text-body text-ink-muted">Belum ada materi untuk kelas Anda.</p>
        </Modal>

        <Modal
            v-model:open="tasksOpen"
            title="Tugas"
            :description="application.class_info ? `Tugas kelas ${application.class_info.name}` : 'Tugas kegiatan'"
            class="max-w-2xl"
        >
            <div v-if="taskRows.length" class="space-y-2">
                <div v-for="t in taskRows" :key="t.key" class="item-surface space-y-2 p-3 text-small">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-tag text-ink-muted">{{ t.label }}</p>
                            <p class="font-semibold text-ink">{{ t.title }}</p>
                            <p v-if="t.instructions" class="mt-1 whitespace-pre-wrap text-ink-secondary">{{ t.instructions }}</p>
                            <p v-if="t.due_at" class="mt-1 text-ink-secondary">Tenggat: {{ formatDateTime(t.due_at) }}</p>
                            <p v-if="t.score !== null && t.score !== undefined" class="mt-1 text-ink-secondary">
                                Nilai: <span class="font-semibold text-ink tabular-nums">{{ t.score }}</span>
                            </p>
                            <p v-if="t.feedback" class="mt-1 text-ink-secondary">Umpan balik: {{ t.feedback }}</p>
                        </div>
                        <StatusPill
                            :label="taskStatusLabel(t.status ?? undefined)"
                            :tone="taskStatusTones[t.status ?? ''] ?? 'slate'"
                        />
                    </div>
                    <p v-if="t.is_past_due" class="rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-tag-amber-text">
                        Tenggat tugas sudah lewat. Pengumpulan atau penggantian berkas ditutup.
                    </p>
                    <template v-else-if="t.post_url">
                        <div class="flex flex-wrap items-center gap-2">
                            <input
                                :key="`${t.key}-${taskInputVersions[t.key] ?? 0}`"
                                type="file"
                                :accept="t.accept"
                                :aria-label="`Berkas tugas ${t.title}`"
                                class="block h-11 min-w-0 flex-1 rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink file:mr-2 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1 file:text-small file:font-semibold file:text-primary disabled:opacity-60"
                                @change="pickTaskFile(t.key, $event)"
                            />
                            <Button
                                type="button"
                                size="sm"
                                :disabled="!taskFiles[t.key] || taskBusy === t.key"
                                @click="uploadTask(t)"
                            >
                                <Upload class="size-4" stroke-width="1.75" aria-hidden="true" />
                                {{ taskBusy === t.key ? 'Mengunggah...' : t.submitted_at ? 'Ganti Berkas' : 'Unggah Tugas' }}
                            </Button>
                        </div>
                        <p v-if="taskErrors[t.key]" class="text-small font-medium text-danger" role="alert">{{ taskErrors[t.key] }}</p>
                        <p class="text-tag text-ink-muted">Format: {{ t.acceptLabel }}, {{ t.maxLabel.toLowerCase() }}</p>
                    </template>
                    <p v-else class="text-small text-ink-muted">Tugas sesi ini belum dialokasikan untuk akun Anda.</p>
                    <a
                        v-if="t.download_url"
                        :href="t.download_url"
                        class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-3 text-small font-semibold text-primary transition hover:bg-surface-soft active:bg-surface-soft/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35 md:min-h-9"
                    >
                        <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Unduh Berkas
                    </a>
                </div>
            </div>
            <p v-else class="text-body text-ink-muted">Belum ada tugas.</p>
        </Modal>

        <Modal v-model:open="rtlOpen" title="Laporan RTL" :description="application.activity.title">
            <div v-if="application.rtl_report" class="space-y-3">
                <dl class="grid gap-3 sm:grid-cols-3">
                    <DetailItem label="Status" :icon="Target">
                        <StatusPill
                            :label="application.rtl_report.state_label"
                            :tone="rtlTone(application.rtl_report.state)"
                        />
                    </DetailItem>
                    <DetailItem label="Tenggat" :icon="CalendarDays" :value="rtlDueLabel(application.rtl_report)" />
                    <DetailItem label="Nilai" :icon="ChartColumn" :value="application.rtl_report.score_label ?? '-'" />
                </dl>
                <p
                    v-if="application.rtl_report.is_late"
                    class="flex items-start gap-1.5 rounded-input border border-danger/20 bg-tag-red-bg p-3 text-small font-semibold text-tag-red-text"
                >
                    Laporan ini dikirim setelah tenggat.
                </p>
                <p v-if="application.rtl_report.submitted_at" class="text-small text-ink-secondary">
                    Terakhir dikirim: {{ formatDateTime(application.rtl_report.submitted_at) }}
                </p>
                <div class="space-y-2 border-t border-border pt-3 text-small">
                    <div v-if="application.rtl_report.title">
                        <p class="text-ink-muted">Judul laporan</p>
                        <p class="font-semibold text-ink">{{ application.rtl_report.title }}</p>
                    </div>
                    <div>
                        <p class="text-ink-muted">Uraian rencana tindak lanjut</p>
                        <p class="whitespace-pre-wrap text-ink">{{ application.rtl_report.plan_text || 'Belum diisi' }}</p>
                    </div>
                    <div>
                        <p class="text-ink-muted">Uraian pelaksanaan</p>
                        <p class="whitespace-pre-wrap text-ink">{{ application.rtl_report.implementation_text || 'Belum diisi' }}</p>
                    </div>
                    <div>
                        <p class="text-ink-muted">Hasil yang dicapai</p>
                        <p class="whitespace-pre-wrap text-ink">{{ application.rtl_report.result_text || 'Belum diisi' }}</p>
                    </div>
                    <div v-if="application.rtl_report.feedback">
                        <p class="text-ink-muted">Umpan balik fasilitator</p>
                        <p class="whitespace-pre-wrap text-ink">{{ application.rtl_report.feedback }}</p>
                    </div>
                </div>
            </div>
            <template #footer>
                <Link
                    v-if="application.rtl_report"
                    :href="`/rtl/${application.rtl_report.id}`"
                    :class="buttonVariants({ size: 'sm' })"
                >
                    <Target class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Buka Laporan
                </Link>
            </template>
        </Modal>

        <Modal
            v-model:open="claimsOpen"
            title="Klaim Perjalanan"
            :description="application.activity.title"
            class="max-w-2xl"
        >
            <div class="space-y-3">
                <p v-if="!claimWindowOpen" class="rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-small text-tag-amber-text">
                    Jendela pengajuan klaim sedang ditutup.
                    <span v-if="application.claim_window?.opens_at" class="block">Dibuka: {{ formatDateTime(application.claim_window.opens_at) }}</span>
                    <span v-if="application.claim_window?.closes_at" class="block">Ditutup: {{ formatDateTime(application.claim_window.closes_at) }}</span>
                </p>

                <div v-if="claimFormOpen" class="soft-inner space-y-3 p-3">
                    <h3 class="text-body font-semibold text-ink">
                        {{ claimEditingId ? 'Revisi Klaim' : 'Ajukan Klaim Baru' }}
                    </h3>
                    <form class="grid gap-3" @submit.prevent="submitClaim">
                        <FormField label="Jumlah klaim (Rp)" for-id="detail-claim-amount" required>
                            <Input
                                id="detail-claim-amount"
                                v-model="claimAmount"
                                type="number"
                                min="1"
                                required
                                placeholder="Jumlah (Rp)"
                                :icon="Banknote"
                                class="disabled:opacity-60"
                            />
                        </FormField>
                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <p class="inline-flex items-center gap-1.5 text-small font-semibold text-ink">
                                    <MapPin class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                    Rute perjalanan
                                </p>
                                <Button type="button" variant="secondary" size="sm" @click="addClaimRoute">
                                    <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Tambah rute
                                </Button>
                            </div>
                            <div v-for="(route, index) in claimRoutes" :key="index" class="grid gap-2 sm:grid-cols-[1fr_1fr_140px_auto]">
                                <Input v-model="route.from" required :placeholder="`Asal rute ${index + 1}`" :icon="MapPin" />
                                <Input v-model="route.to" required :placeholder="`Tujuan rute ${index + 1}`" :icon="MapPin" />
                                <Input v-model="route.amount" type="number" min="0" placeholder="Nominal bukti" :icon="Banknote" />
                                <Button type="button" variant="secondary" size="sm" @click="removeClaimRoute(index)">
                                    <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Hapus
                                </Button>
                            </div>
                            <p class="text-small text-ink-secondary">
                                Bila nominal rute diisi, totalnya harus mencukupi jumlah klaim.
                            </p>
                        </div>
                        <FormField label="Catatan perjalanan" for-id="detail-claim-note">
                            <Textarea id="detail-claim-note" v-model="claimNote" placeholder="Catatan perjalanan" />
                        </FormField>
                        <FormField
                            label="Unggah multi-bukti (PDF/JPG/PNG, maks 5 berkas)"
                            for-id="detail-claim-files"
                            hint="Beberapa berkas dapat dipilih sekaligus."
                        >
                            <input
                                id="detail-claim-files"
                                type="file"
                                multiple
                                accept=".pdf,.jpg,.jpeg,.png"
                                class="block h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink file:mr-2 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1 file:text-small file:font-semibold file:text-primary disabled:opacity-60"
                                @change="onClaimFiles"
                            />
                        </FormField>
                        <div v-if="claimErrorList.length" class="space-y-1 text-small font-medium text-danger" role="alert">
                            <p v-for="(message, index) in claimErrorList" :key="index">{{ message }}</p>
                        </div>
                        <div class="flex flex-wrap justify-end gap-2">
                            <Button type="button" variant="secondary" size="sm" :disabled="claimBusy" @click="cancelClaimForm">
                                Batal
                            </Button>
                            <Button type="submit" size="sm" :disabled="claimBusy">
                                {{ claimBusy ? 'Menyimpan...' : claimEditingId ? 'Simpan Revisi' : 'Ajukan Klaim' }}
                            </Button>
                        </div>
                    </form>
                </div>
                <div v-else-if="claimWindowOpen" class="flex justify-end">
                    <Button type="button" size="sm" @click="openClaimCreate">
                        <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Ajukan Klaim
                    </Button>
                </div>

                <div v-if="application.claims?.length" class="space-y-2">
                    <div v-for="claim in application.claims" :key="claim.id" class="item-surface space-y-2 p-3 text-small">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <p class="inline-flex items-center gap-1.5 font-semibold text-ink">
                                    <Banknote class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Klaim #{{ claim.id }}
                                </p>
                                <p class="text-ink-secondary">Jumlah {{ formatRupiah(claim.amount) }}</p>
                                <p class="text-ink-secondary">
                                    Bruto {{ formatRupiah(claim.gross_amount) }}, Pajak {{ formatRupiah(claim.tax_amount) }}, Neto {{ formatRupiah(claim.net_amount) }}
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <StatusPill :status="claim.status" />
                                <Button
                                    v-if="['draft', 'returned'].includes(claim.status) && claimWindowOpen"
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    @click="editClaim(claim)"
                                >
                                    <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Revisi
                                </Button>
                            </div>
                        </div>
                        <p v-if="claim.revision_note" class="rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-tag-amber-text">
                            Catatan pengembalian: {{ claim.revision_note }}
                        </p>
                        <p v-if="claim.note" class="text-ink-secondary">Catatan: {{ claim.note }}</p>
                        <div v-if="claim.receipt_rows?.length" class="space-y-1.5">
                            <p class="inline-flex items-center gap-1.5 text-table-head text-ink-secondary">
                                <Paperclip class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                Bukti dan rute
                            </p>
                            <div
                                v-for="(row, index) in claim.receipt_rows"
                                :key="row.id"
                                class="soft-inner flex flex-wrap items-center justify-between gap-2 p-2.5"
                            >
                                <span class="text-ink">
                                    <span v-if="row.route_from || row.route_to">{{ row.route_from }} ke {{ row.route_to }}</span>
                                    <span v-if="row.route_from || row.route_to" class="block">Nominal {{ formatRupiah(row.amount) }}</span>
                                    <span v-else>Nominal {{ formatRupiah(row.amount) }}</span>
                                    <span v-if="row.verification_status && row.verification_status !== 'pending'" class="mt-1 inline-flex items-center gap-1">
                                        <StatusPill
                                            :status="row.verification_status"
                                            :label="row.verification_status === 'valid' ? 'Valid' : row.verification_status === 'kurang_bukti' ? 'Kurang Bukti' : 'Ditolak'"
                                        />
                                    </span>
                                    <span v-if="row.verification_note" class="block text-ink-muted">Catatan: {{ row.verification_note }}</span>
                                </span>
                                <a
                                    :href="`/kegiatan/${application.activity.id}/keuangan/klaim/${claim.id}/bukti/${index}`"
                                    class="inline-flex items-center gap-1.5 font-semibold text-primary hover:underline active:opacity-70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35"
                                >
                                    <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Unduh bukti
                                </a>
                            </div>
                        </div>
                        <ul v-if="claim.histories?.length" class="space-y-1 text-ink-secondary">
                            <li v-for="h in claim.histories" :key="h.id" class="flex items-start gap-1.5">
                                <History class="mt-0.5 size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                <span>
                                    {{ h.from_status }} ke <span class="font-semibold text-ink">{{ h.to_status }}</span>
                                    <span v-if="h.note" class="block">{{ h.note }}</span>
                                </span>
                            </li>
                        </ul>
                    </div>
                </div>
                <p v-else class="text-body text-ink-muted">Belum ada klaim yang diajukan untuk kegiatan ini.</p>
            </div>
        </Modal>

        <Modal
            v-model:open="historyOpen"
            title="Riwayat Presensi"
            description="Daftar kehadiran sesi yang telah Anda catat."
            class="max-w-2xl"
        >
            <div v-if="application.attendance_records?.length" class="space-y-2">
                <div
                    v-for="r in application.attendance_records"
                    :key="r.id"
                    class="item-surface flex flex-wrap items-start justify-between gap-2 p-3 text-small"
                >
                    <div class="min-w-0">
                        <p class="inline-flex items-center gap-1.5 font-semibold text-ink">
                            <CalendarDays class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            {{ r.session_title }}
                        </p>
                        <p class="mt-1 inline-flex items-center gap-1.5 text-ink-secondary tabular-nums">
                            <Clock class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            {{ formatDateTime(r.checked_in_at) }}
                        </p>
                    </div>
                    <StatusPill :status="r.validation_status" />
                </div>
            </div>
            <p v-else class="text-body text-ink-muted">Belum ada riwayat presensi.</p>
        </Modal>

        <Modal
            v-model:open="certificatesOpen"
            title="Sertifikat Saya"
            description="Sertifikat elektronik yang diterbitkan untuk kegiatan ini."
            class="max-w-2xl"
        >
            <div v-if="application.certificates?.length" class="space-y-2">
                <div v-for="cert in application.certificates" :key="cert.id" class="item-surface space-y-2 p-3 text-small">
                    <div class="min-w-0">
                        <p class="font-semibold text-ink">Nomor: {{ cert.document_number ?? '-' }}</p>
                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <StatusPill :status="cert.tte_status" />
                            <span class="text-ink-secondary">{{ tteStatusLabel(cert.tte_status) }}</span>
                        </div>
                    </div>
                    <p v-if="cert.tte_status === 'revoked'" class="text-danger">
                        Sertifikat telah dicabut dan tidak berlaku. Hubungi panitia untuk penerbitan ulang.
                    </p>
                    <p
                        v-if="cert.tte_status === 'signed' && !cert.can_download"
                        class="rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-tag-amber-text"
                    >
                        Lengkapi seluruh survei evaluasi akhir terlebih dahulu untuk mengunduh sertifikat.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <a
                            v-if="cert.can_download"
                            :href="cert.download_url"
                            :class="buttonVariants({ size: 'sm' })"
                        >
                            <Download class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Unduh
                        </a>
                        <Button
                            v-if="cert.tte_status === 'signed'"
                            type="button"
                            variant="secondary"
                            size="sm"
                            @click="openCertificatePreview(cert)"
                        >
                            <Eye class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Pratinjau
                        </Button>
                        <a
                            :href="cert.verification_url"
                            target="_blank"
                            rel="noopener"
                            :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                        >
                            <ShieldCheck class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Verifikasi Publik
                        </a>
                    </div>
                    <div v-if="cert.can_download" class="flex items-center gap-3 pt-1">
                        <CertificateQr :value="cert.verification_url" :size="96" />
                        <p class="text-tag text-ink-secondary">Pindai untuk verifikasi</p>
                    </div>
                </div>
            </div>
            <p v-else class="text-body text-ink-muted">Belum ada sertifikat.</p>
        </Modal>

        <Modal
            v-model:open="scanOpen"
            title="Scan Presensi"
            :description="application.activity.title"
            class="max-w-lg"
        >
            <div class="space-y-4">
                <p
                    v-if="!scanSessions.length"
                    class="rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-small text-tag-amber-text"
                >
                    Belum ada sesi yang dapat dipresensi. Sesi yang sudah berakhir tidak dapat digunakan untuk presensi.
                </p>
                <template v-else>
                    <div v-if="scanning" class="overflow-hidden rounded-inner border border-input-border bg-black">
                        <video
                            ref="scanVideo"
                            class="h-64 w-full object-cover"
                            playsinline
                            muted
                            poster="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1 1'/%3E"
                        />
                    </div>
                    <canvas ref="scanCanvas" class="hidden" aria-hidden="true" />
                    <div class="flex flex-wrap gap-2">
                        <Button v-if="!scanning" type="button" variant="secondary" size="sm" @click="startScanCamera">
                            <Camera class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Buka Kamera
                        </Button>
                        <Button v-else type="button" variant="secondary" size="sm" @click="stopScanCamera">
                            <CameraOff class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Tutup Kamera
                        </Button>
                    </div>
                    <p
                        v-if="scanError"
                        class="flex items-start gap-2 rounded-input border border-danger/30 bg-tag-red-bg px-3 py-2 text-small text-danger"
                        role="alert"
                    >
                        <TriangleAlert class="mt-0.5 size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
                        <span>{{ scanError }}</span>
                    </p>
                    <form class="grid gap-3" @submit.prevent="submitScan">
                        <FormField label="Sesi" for-id="detail-scan-session" required>
                            <select
                                id="detail-scan-session"
                                v-model="scanSessionId"
                                class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink disabled:opacity-60"
                            >
                                <option v-for="s in scanSessions" :key="s.id" :value="s.id">
                                    {{ s.title }} - {{ formatDateTime(s.starts_at) }}
                                </option>
                            </select>
                            <p v-if="selectedScanSession" class="mt-1 text-small text-ink-secondary">
                                {{ formatDateTime(selectedScanSession.starts_at) }} sampai {{ formatDateTime(selectedScanSession.ends_at) }}
                            </p>
                        </FormField>
                        <FormField label="Kode QR" for-id="detail-scan-token" required>
                            <Input
                                id="detail-scan-token"
                                v-model="scanToken"
                                :icon="QrCode"
                                required
                                autocomplete="off"
                                placeholder="Tempel atau pindai kode QR"
                                class="disabled:opacity-60"
                            />
                        </FormField>
                        <div class="flex justify-end">
                            <Button type="submit" :disabled="scanBusy">
                                <Send class="size-4" stroke-width="1.75" aria-hidden="true" />
                                {{ scanBusy ? 'Mengirim...' : 'Kirim presensi' }}
                            </Button>
                        </div>
                    </form>
                </template>
            </div>
        </Modal>

        <PdfPreviewModal
            v-model:open="certPreviewOpen"
            :src="certPreviewSrc"
            :title="certPreviewTitle"
        />
    </div>
</template>
