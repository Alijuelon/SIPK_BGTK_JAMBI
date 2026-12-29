<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    CircleCheck,
    Download,
    FileText,
    Hash,
    Mail,
    MessageSquareText,
    Package,
    PenLine,
    Plus,
    RotateCcw,
    Ruler,
    Trash2,
    Type,
    Upload,
    UserRound,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
    type DataTableRow,
} from '@/components/DataTable.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/date';
import { useActivityBack } from '@/lib/back';
import { confirmAction } from '@/lib/confirm';

const activityBack = useActivityBack();

export type DocumentRow = {
    id: number;
    category: string;
    title: string;
    notes: string | null;
    original_name: string;
    mime: string | null;
    size: number;
    sha256: string | null;
    review_status: string | null;
    reviewed_at: string | null;
    review_note: string | null;
    created_at: string;
    uploader_name: string | null;
    reviewer_name: string | null;
};

export type LogisticRow = {
    id: number;
    category: string;
    item_name: string;
    quantity: number;
    unit: string | null;
    notes: string | null;
    is_ready: boolean;
    created_at: string;
    creator_name: string | null;
};

export type RabItem = {
    id: number;
    description: string;
    volume: string | number;
    unit: string | null;
    unit_price: string | number;
    total: string | number;
    notes: string | null;
};

export type MinuteRow = {
    id: number;
    type: string;
    title: string;
    content: string | null;
    class_session_id: number | null;
    signed_at: string | null;
    created_at: string;
    signer_name: string | null;
    session_title: string | null;
};

export type SessionOption = {
    id: number;
    title: string;
    starts_at: string;
    ends_at: string;
};

export type AttendeeRow = {
    id: number;
    class_session_id: number;
    user_id: string;
    attendee_type: string;
    status: string;
    note: string | null;
    user_name: string;
};

export type OperationsPart =
    | 'dokumen'
    | 'logistik'
    | 'rab'
    | 'notula'
    | 'kehadiran';

const props = defineProps<{
    activity: { id: number; title: string; status: string };
    documents: DocumentRow[];
    logistics: LogisticRow[];
    rabItems: RabItem[];
    rabTotal: number;
    minutes: MinuteRow[];
    sessions: SessionOption[];
    attendees: AttendeeRow[];
    staffOptions: { id: string; name: string }[];
    canManage: boolean;
    canReview: boolean;
    canSignMinute: boolean;
    canManageSpj: boolean;
    canViewLetters: boolean;
    canManageRab: boolean;
    canViewRab: boolean;
    canManageRecords: boolean;
    manageableCategories: string[];
    reviewableCategories: string[];
    /** Panel yang ditampilkan; kosong berarti semua. */
    parts?: OperationsPart[];
    embedded?: boolean;
}>();

const showPart = (part: OperationsPart) =>
    (props.parts?.includes(part) ?? true) &&
    (part !== 'rab' || props.canViewRab);

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';
const fileClass =
    'block w-full rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink outline-none file:mr-3 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1.5 file:text-body file:font-semibold file:text-ink focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35';

const documentCategories: Record<string, string> = {
    kak: 'KAK (Kerangka Acuan Kerja)',
    tor: 'TOR (Term of Reference)',
    rab: 'Draf RAB',
    dokumentasi: 'Dokumentasi Kegiatan',
    spj: 'SPJ (Surat Pertanggungjawaban)',
};

const availableDocumentCategories = computed<Record<string, string>>(() =>
    Object.fromEntries(
        Object.entries(documentCategories).filter(([value]) =>
            props.manageableCategories.includes(value),
        ),
    ),
);

const logisticCategories: Record<string, string> = {
    ruangan: 'Ruangan',
    konsumsi: 'Konsumsi',
};

const documentColumns: DataTableColumn[] = [
    { key: 'title', label: 'Dokumen' },
    { key: 'category', label: 'Kategori' },
    { key: 'review_status', label: 'Tinjauan' },
    { key: 'original_name', label: 'Berkas' },
    { key: 'created_at', label: 'Diunggah' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const logisticColumns: DataTableColumn[] = [
    { key: 'item_name', label: 'Item' },
    { key: 'category', label: 'Kategori' },
    { key: 'is_ready', label: 'Kesiapan' },
    { key: 'quantity', label: 'Jumlah' },
    { key: 'created_at', label: 'Dicatat' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const rabColumns: DataTableColumn[] = [
    { key: 'description', label: 'Uraian' },
    { key: 'volume', label: 'Volume', align: 'right' },
    { key: 'unit_price', label: 'Harga Satuan', align: 'right' },
    { key: 'total', label: 'Total', align: 'right' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const minuteColumns: DataTableColumn[] = [
    { key: 'title', label: 'Judul' },
    { key: 'type', label: 'Jenis' },
    { key: 'signed_at', label: 'Status' },
    { key: 'session_title', label: 'Sesi' },
    { key: 'created_at', label: 'Dibuat' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const attendeeColumns: DataTableColumn[] = [
    { key: 'user_name', label: 'Nama' },
    { key: 'attendee_type', label: 'Peran' },
    { key: 'status', label: 'Status' },
    { key: 'session_title', label: 'Sesi' },
    { key: 'note', label: 'Catatan' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];
const attendeeRows = computed<DataTableRow[]>(() =>
    props.attendees.map((row) => ({
        ...row,
        session_title:
            props.sessions.find(
                (session) => session.id === row.class_session_id,
            )?.title ?? `#${row.class_session_id}`,
    })),
);

const docForm = reactive({
    category: 'kak',
    title: '',
    notes: '',
});
const docFile = ref<File | null>(null);
const docOpen = ref(false);
const docBusy = ref(false);
const docErrors = ref<Record<string, string>>({});

const resetDocForm = () => {
    docForm.category = props.manageableCategories[0] ?? 'kak';
    docForm.title = '';
    docForm.notes = '';
    docFile.value = null;
    docErrors.value = {};
};

const openDocForm = () => {
    resetDocForm();
    docOpen.value = true;
};

const setDocOpen = (open: boolean) => {
    docOpen.value = open;
    if (!open) resetDocForm();
};

const pickDocFile = (event: Event) => {
    docFile.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    docErrors.value = {};
};

const uploadDocument = () => {
    if (!docFile.value || docBusy.value) return;
    const form = new FormData();
    form.append('category', docForm.category);
    form.append('title', docForm.title);
    form.append('notes', docForm.notes);
    form.append('file', docFile.value);
    docBusy.value = true;
    router.post(`/kegiatan/${props.activity.id}/dokumen`, form, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            resetDocForm();
            docOpen.value = false;
        },
        onError: (err) => {
            docErrors.value = err as Record<string, string>;
        },
        onFinish: () => {
            docBusy.value = false;
        },
    });
};

const deleteDocument = async (row: DocumentRow) => {
    if (
        !(await confirmAction({
            title: 'Hapus dokumen?',
            description: `Dokumen "${row.title}" akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/kegiatan/${props.activity.id}/dokumen/${row.id}`, {
        preserveScroll: true,
    });
};

const logisticForm = reactive({
    category: 'ruangan',
    item_name: '',
    quantity: 1,
    unit: '',
    notes: '',
});
const logisticOpen = ref(false);
const logisticBusy = ref(false);
const logisticErrors = ref<Record<string, string>>({});

const resetLogisticForm = () => {
    logisticForm.category = 'ruangan';
    logisticForm.item_name = '';
    logisticForm.quantity = 1;
    logisticForm.unit = '';
    logisticForm.notes = '';
    logisticErrors.value = {};
};

const openLogisticForm = () => {
    resetLogisticForm();
    logisticOpen.value = true;
};

const setLogisticOpen = (open: boolean) => {
    logisticOpen.value = open;
    if (!open) resetLogisticForm();
};

const saveLogistic = () => {
    if (logisticBusy.value) return;
    logisticBusy.value = true;
    router.post(
        `/kegiatan/${props.activity.id}/logistik`,
        {
            category: logisticForm.category,
            item_name: logisticForm.item_name,
            quantity: Number(logisticForm.quantity) || 1,
            unit: logisticForm.unit || null,
            notes: logisticForm.notes || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                resetLogisticForm();
                logisticOpen.value = false;
            },
            onError: (err) => {
                logisticErrors.value = err as Record<string, string>;
            },
            onFinish: () => {
                logisticBusy.value = false;
            },
        },
    );
};

const deleteLogistic = async (row: LogisticRow) => {
    if (
        !(await confirmAction({
            title: 'Hapus logistik?',
            description: `"${row.item_name}" akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/kegiatan/${props.activity.id}/logistik/${row.id}`, {
        preserveScroll: true,
    });
};

const formatSize = (bytes: number): string => {
    if (!bytes) return '-';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

const reviewDocument = (
    row: DocumentRow,
    status: 'approved' | 'needs_revision',
) => {
    let note = '';
    if (status === 'needs_revision') {
        note = window.prompt('Catatan revisi dokumen:') ?? '';
        if (!note.trim()) return;
    }
    router.post(
        `/kegiatan/${props.activity.id}/dokumen/${row.id}/tinjauan`,
        { review_status: status, review_note: note || null },
        { preserveScroll: true },
    );
};

const toggleLogisticReady = (row: LogisticRow) => {
    router.patch(
        `/kegiatan/${props.activity.id}/logistik/${row.id}/siap`,
        {},
        { preserveScroll: true },
    );
};

const rabForm = reactive({
    description: '',
    volume: 1,
    unit: 'paket',
    unit_price: 0,
    notes: '',
});
const rabOpen = ref(false);
const rabBusy = ref(false);
const rabErrors = ref<Record<string, string>>({});

const resetRabForm = () => {
    rabForm.description = '';
    rabForm.volume = 1;
    rabForm.unit = 'paket';
    rabForm.unit_price = 0;
    rabForm.notes = '';
    rabErrors.value = {};
};

const openRabForm = () => {
    resetRabForm();
    rabOpen.value = true;
};

const setRabOpen = (open: boolean) => {
    rabOpen.value = open;
    if (!open) resetRabForm();
};

const saveRab = () => {
    if (rabBusy.value) return;
    rabBusy.value = true;
    router.post(
        `/kegiatan/${props.activity.id}/rab`,
        {
            description: rabForm.description,
            volume: Number(rabForm.volume) || 1,
            unit: rabForm.unit || null,
            unit_price: Number(rabForm.unit_price) || 0,
            notes: rabForm.notes || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                resetRabForm();
                rabOpen.value = false;
            },
            onError: (err) => {
                rabErrors.value = err as Record<string, string>;
            },
            onFinish: () => {
                rabBusy.value = false;
            },
        },
    );
};

const deleteRab = async (row: RabItem) => {
    if (
        !(await confirmAction({
            title: 'Hapus rincian RAB?',
            description: `Rincian "${row.description}" akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/kegiatan/${props.activity.id}/rab/${row.id}`, {
        preserveScroll: true,
    });
};

const minuteForm = reactive({
    type: 'notula',
    title: '',
    content: '',
    class_session_id: '',
});
const minuteOpen = ref(false);
const minuteBusy = ref(false);
const minuteErrors = ref<Record<string, string>>({});

const resetMinuteForm = () => {
    minuteForm.type = 'notula';
    minuteForm.title = '';
    minuteForm.content = '';
    minuteForm.class_session_id = '';
    minuteErrors.value = {};
};

const openMinuteForm = () => {
    resetMinuteForm();
    minuteOpen.value = true;
};

const setMinuteOpen = (open: boolean) => {
    minuteOpen.value = open;
    if (!open) resetMinuteForm();
};

const saveMinute = () => {
    if (minuteBusy.value) return;
    minuteBusy.value = true;
    router.post(
        `/kegiatan/${props.activity.id}/notula`,
        {
            type: minuteForm.type,
            title: minuteForm.title,
            content: minuteForm.content || null,
            class_session_id: minuteForm.class_session_id || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                resetMinuteForm();
                minuteOpen.value = false;
            },
            onError: (err) => {
                minuteErrors.value = err as Record<string, string>;
            },
            onFinish: () => {
                minuteBusy.value = false;
            },
        },
    );
};

const signMinute = (row: MinuteRow) => {
    router.post(
        `/kegiatan/${props.activity.id}/notula/${row.id}/sahkan`,
        {},
        { preserveScroll: true },
    );
};

const deleteMinute = async (row: MinuteRow) => {
    if (
        !(await confirmAction({
            title: 'Hapus notula?',
            description: `"${row.title}" akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/kegiatan/${props.activity.id}/notula/${row.id}`, {
        preserveScroll: true,
    });
};

const attendeeForm = reactive({
    class_session_id: '',
    user_id: '',
    attendee_type: 'panitia',
    status: 'present',
    note: '',
});
const attendeeOpen = ref(false);
const attendeeBusy = ref(false);
const attendeeErrors = ref<Record<string, string>>({});

const resetAttendeeForm = () => {
    attendeeForm.class_session_id = '';
    attendeeForm.user_id = '';
    attendeeForm.attendee_type = 'panitia';
    attendeeForm.status = 'present';
    attendeeForm.note = '';
    attendeeErrors.value = {};
};

const openAttendeeForm = () => {
    resetAttendeeForm();
    attendeeOpen.value = true;
};

const setAttendeeOpen = (open: boolean) => {
    attendeeOpen.value = open;
    if (!open) resetAttendeeForm();
};

const saveAttendee = () => {
    if (attendeeBusy.value) return;
    attendeeBusy.value = true;
    router.post(
        `/kegiatan/${props.activity.id}/sesi/${attendeeForm.class_session_id}/hadir`,
        {
            user_id: attendeeForm.user_id,
            attendee_type: attendeeForm.attendee_type,
            status: attendeeForm.status,
            note: attendeeForm.note || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                resetAttendeeForm();
                attendeeOpen.value = false;
            },
            onError: (err) => {
                attendeeErrors.value = err as Record<string, string>;
            },
            onFinish: () => {
                attendeeBusy.value = false;
            },
        },
    );
};

const deleteAttendee = async (row: AttendeeRow) => {
    if (
        !(await confirmAction({
            title: 'Hapus kehadiran?',
            description: `Kehadiran "${row.user_name}" akan dihapus.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/kegiatan/${props.activity.id}/hadir/${row.id}`, {
        preserveScroll: true,
    });
};

const formatRupiah = (value: string | number): string =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 2,
    }).format(Number(value) || 0);

const sessionTitleFor = (id: number): string =>
    props.sessions.find((s) => s.id === id)?.title ?? `#${id}`;
</script>

<template>
    <Head
        v-if="!embedded"
        :title="`Dokumen & Operasional — ${activity.title}`"
    />
    <div>
        <PageHeader
            :compact="embedded"
            :back-href="
                embedded ? undefined : activityBack(activity.id, 'operasional')
            "
            :title="
                embedded
                    ? 'Dokumen & Operasional'
                    : `Dokumen & Operasional — ${activity.title}`
            "
            :icon="FileText"
            description="Kelola KAK, TOR, draf RAB, dokumentasi kegiatan, serta kebutuhan ruangan dan konsumsi."
        >
            <Link
                v-if="canViewLetters && !embedded"
                :href="`/kegiatan/${activity.id}/surat`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <Mail class="size-4" stroke-width="1.75" aria-hidden="true" />
                Surat Resmi
            </Link>
            <Link
                v-if="!embedded"
                :href="`/kegiatan/${activity.id}/presensi/rekap`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <FileText
                    class="size-4"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Rekap Presensi Peserta
            </Link>
            <Button
                v-if="showPart('dokumen') && manageableCategories.length"
                type="button"
                size="sm"
                @click="openDocForm"
            >
                <Upload class="size-4" stroke-width="1.75" aria-hidden="true" />
                Unggah Dokumen
            </Button>
            <Button
                v-if="canManage && showPart('logistik')"
                type="button"
                size="sm"
                variant="secondary"
                @click="openLogisticForm"
            >
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Tambah Logistik
            </Button>
            <Button
                v-if="canManageRab && showPart('rab')"
                type="button"
                size="sm"
                variant="secondary"
                @click="openRabForm"
            >
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Rincian RAB
            </Button>
            <Button
                v-if="canManageRecords && showPart('notula')"
                type="button"
                size="sm"
                variant="secondary"
                @click="openMinuteForm"
            >
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Notula / Berita Acara
            </Button>
            <Button
                v-if="
                    canManageRecords &&
                    showPart('kehadiran') &&
                    sessions.length
                "
                type="button"
                size="sm"
                variant="secondary"
                @click="openAttendeeForm"
            >
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kehadiran
            </Button>
        </PageHeader>

        <FormModal
            :open="docOpen"
            title="Unggah Dokumen Kegiatan"
            description="KAK, TOR, draf RAB, atau dokumentasi kegiatan. Berkas disimpan privat dan hanya dapat diunduh pengguna berwenang."
            form-id="activity-document-form"
            size="lg"
            submit-label="Unggah"
            processing-label="Mengunggah..."
            :processing="docBusy"
            :submit-disabled="!docFile"
            @update:open="setDocOpen"
        >
            <form
                id="activity-document-form"
                class="grid gap-3"
                @submit.prevent="uploadDocument"
            >
                <FormField label="Kategori" for-id="doc-category">
                    <InputIcon :icon="FileText">
                        <select
                            id="doc-category"
                            v-model="docForm.category"
                            :class="selectClass"
                        >
                            <option
                                v-for="(
                                    label, value
                                ) in availableDocumentCategories"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </InputIcon>
                    <p
                        v-if="docErrors.category"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ docErrors.category }}
                    </p>
                </FormField>
                <FormField label="Judul" for-id="doc-title">
                    <Input
                        id="doc-title"
                        v-model="docForm.title"
                        :icon="Type"
                        required
                        maxlength="255"
                    />
                    <p
                        v-if="docErrors.title"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ docErrors.title }}
                    </p>
                </FormField>
                <FormField label="Catatan (opsional)" for-id="doc-notes">
                    <Textarea
                        id="doc-notes"
                        v-model="docForm.notes"
                        rows="2"
                        maxlength="500"
                    />
                    <p
                        v-if="docErrors.notes"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ docErrors.notes }}
                    </p>
                </FormField>
                <FormField
                    label="Berkas (PDF, JPG, PNG, DOCX, XLSX, maks 10 MB)"
                    for-id="doc-file"
                >
                    <input
                        id="doc-file"
                        required
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx"
                        :class="fileClass"
                        @change="pickDocFile"
                    />
                    <p
                        v-if="docErrors.file"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ docErrors.file }}
                    </p>
                </FormField>
            </form>
        </FormModal>

        <FormModal
            :open="logisticOpen"
            title="Tambah Kebutuhan Logistik"
            description="Catat kebutuhan ruangan atau konsumsi kegiatan."
            form-id="activity-logistic-form"
            size="lg"
            submit-label="Simpan"
            :processing="logisticBusy"
            @update:open="setLogisticOpen"
        >
            <form
                id="activity-logistic-form"
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="saveLogistic"
            >
                <FormField label="Kategori" for-id="logistic-category">
                    <InputIcon :icon="Package">
                        <select
                            id="logistic-category"
                            v-model="logisticForm.category"
                            :class="selectClass"
                        >
                            <option
                                v-for="(label, value) in logisticCategories"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </InputIcon>
                    <p
                        v-if="logisticErrors.category"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ logisticErrors.category }}
                    </p>
                </FormField>
                <FormField label="Nama Item" for-id="logistic-item">
                    <Input
                        id="logistic-item"
                        v-model="logisticForm.item_name"
                        :icon="Package"
                        required
                        maxlength="255"
                    />
                    <p
                        v-if="logisticErrors.item_name"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ logisticErrors.item_name }}
                    </p>
                </FormField>
                <FormField label="Jumlah" for-id="logistic-quantity">
                    <Input
                        id="logistic-quantity"
                        v-model.number="logisticForm.quantity"
                        :icon="Hash"
                        type="number"
                        min="1"
                        max="100000"
                        required
                    />
                    <p
                        v-if="logisticErrors.quantity"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ logisticErrors.quantity }}
                    </p>
                </FormField>
                <FormField label="Satuan (opsional)" for-id="logistic-unit">
                    <Input
                        id="logistic-unit"
                        v-model="logisticForm.unit"
                        :icon="Ruler"
                        maxlength="50"
                        placeholder="mis. unit, orang, paket"
                    />
                    <p
                        v-if="logisticErrors.unit"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ logisticErrors.unit }}
                    </p>
                </FormField>
                <FormField label="Catatan (opsional)" for-id="logistic-notes">
                    <Textarea
                        id="logistic-notes"
                        v-model="logisticForm.notes"
                        rows="2"
                        maxlength="500"
                    />
                    <p
                        v-if="logisticErrors.notes"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ logisticErrors.notes }}
                    </p>
                </FormField>
            </form>
        </FormModal>

        <FormModal
            :open="rabOpen"
            title="Tambah Rincian RAB"
            description="Rincian RAB dapat menggantikan dokumen RAB pada syarat pengajuan."
            form-id="activity-rab-form"
            size="lg"
            submit-label="Simpan"
            :processing="rabBusy"
            @update:open="setRabOpen"
        >
            <form
                id="activity-rab-form"
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="saveRab"
            >
                <FormField label="Uraian" for-id="rab-description">
                    <Input
                        id="rab-description"
                        v-model="rabForm.description"
                        :icon="FileText"
                        required
                        maxlength="255"
                    />
                    <p
                        v-if="rabErrors.description"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ rabErrors.description }}
                    </p>
                </FormField>
                <FormField label="Volume" for-id="rab-volume">
                    <Input
                        id="rab-volume"
                        v-model.number="rabForm.volume"
                        :icon="Hash"
                        type="number"
                        min="0.01"
                        step="0.01"
                        required
                    />
                    <p
                        v-if="rabErrors.volume"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ rabErrors.volume }}
                    </p>
                </FormField>
                <FormField label="Satuan" for-id="rab-unit">
                    <Input
                        id="rab-unit"
                        v-model="rabForm.unit"
                        :icon="Ruler"
                        maxlength="50"
                        placeholder="mis. orang, hari, paket"
                    />
                    <p
                        v-if="rabErrors.unit"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ rabErrors.unit }}
                    </p>
                </FormField>
                <FormField label="Harga Satuan (Rp)" for-id="rab-unit-price">
                    <Input
                        id="rab-unit-price"
                        v-model.number="rabForm.unit_price"
                        :icon="Hash"
                        type="number"
                        min="0"
                        step="0.01"
                        required
                    />
                    <p
                        v-if="rabErrors.unit_price"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ rabErrors.unit_price }}
                    </p>
                </FormField>
                <FormField label="Catatan (opsional)" for-id="rab-notes">
                    <Textarea
                        id="rab-notes"
                        v-model="rabForm.notes"
                        rows="2"
                        maxlength="500"
                    />
                    <p
                        v-if="rabErrors.notes"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ rabErrors.notes }}
                    </p>
                </FormField>
            </form>
        </FormModal>

        <FormModal
            :open="minuteOpen"
            title="Notula / Berita Acara"
            description="Catat notula rapat atau berita acara kegiatan."
            form-id="activity-minute-form"
            size="lg"
            submit-label="Simpan"
            :processing="minuteBusy"
            @update:open="setMinuteOpen"
        >
            <form
                id="activity-minute-form"
                class="grid gap-3"
                @submit.prevent="saveMinute"
            >
                <FormField label="Jenis" for-id="minute-type">
                    <InputIcon :icon="FileText">
                        <select
                            id="minute-type"
                            v-model="minuteForm.type"
                            :class="selectClass"
                        >
                            <option value="notula">Notula</option>
                            <option value="berita_acara">Berita Acara</option>
                        </select>
                    </InputIcon>
                    <p
                        v-if="minuteErrors.type"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ minuteErrors.type }}
                    </p>
                </FormField>
                <FormField label="Judul" for-id="minute-title">
                    <Input
                        id="minute-title"
                        v-model="minuteForm.title"
                        :icon="Type"
                        required
                        maxlength="255"
                    />
                    <p
                        v-if="minuteErrors.title"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ minuteErrors.title }}
                    </p>
                </FormField>
                <FormField label="Sesi (opsional)" for-id="minute-session">
                    <InputIcon :icon="CalendarDays">
                        <select
                            id="minute-session"
                            v-model="minuteForm.class_session_id"
                            :class="selectClass"
                        >
                            <option value="">Umum kegiatan</option>
                            <option
                                v-for="s in sessions"
                                :key="s.id"
                                :value="String(s.id)"
                            >
                                {{ s.title }}
                            </option>
                        </select>
                    </InputIcon>
                    <p
                        v-if="minuteErrors.class_session_id"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ minuteErrors.class_session_id }}
                    </p>
                </FormField>
                <FormField label="Isi" for-id="minute-content">
                    <Textarea
                        id="minute-content"
                        v-model="minuteForm.content"
                        rows="5"
                        maxlength="20000"
                    />
                    <p
                        v-if="minuteErrors.content"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ minuteErrors.content }}
                    </p>
                </FormField>
            </form>
        </FormModal>

        <FormModal
            :open="attendeeOpen"
            title="Catat Kehadiran Panitia / Narasumber"
            description="Catat kehadiran panitia atau narasumber pada sesi kegiatan."
            form-id="session-attendee-form"
            size="lg"
            submit-label="Simpan"
            :processing="attendeeBusy"
            @update:open="setAttendeeOpen"
        >
            <form
                id="session-attendee-form"
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="saveAttendee"
            >
                <FormField label="Sesi" for-id="attendee-session">
                    <InputIcon :icon="CalendarDays">
                        <select
                            id="attendee-session"
                            v-model="attendeeForm.class_session_id"
                            :class="selectClass"
                            required
                        >
                            <option value="" disabled>Pilih sesi</option>
                            <option
                                v-for="s in sessions"
                                :key="s.id"
                                :value="String(s.id)"
                            >
                                {{ s.title }}
                            </option>
                        </select>
                    </InputIcon>
                    <p
                        v-if="attendeeErrors.class_session_id"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ attendeeErrors.class_session_id }}
                    </p>
                </FormField>
                <FormField label="Nama" for-id="attendee-user">
                    <InputIcon :icon="UserRound">
                        <select
                            id="attendee-user"
                            v-model="attendeeForm.user_id"
                            :class="selectClass"
                            required
                        >
                            <option value="" disabled>Pilih pengguna</option>
                            <option
                                v-for="u in staffOptions"
                                :key="u.id"
                                :value="u.id"
                            >
                                {{ u.name }}
                            </option>
                        </select>
                    </InputIcon>
                    <p
                        v-if="attendeeErrors.user_id"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ attendeeErrors.user_id }}
                    </p>
                </FormField>
                <FormField label="Peran" for-id="attendee-type">
                    <InputIcon :icon="UserRound">
                        <select
                            id="attendee-type"
                            v-model="attendeeForm.attendee_type"
                            :class="selectClass"
                        >
                            <option value="panitia">Panitia</option>
                            <option value="narasumber">Narasumber</option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Status" for-id="attendee-status">
                    <InputIcon :icon="FileText">
                        <select
                            id="attendee-status"
                            v-model="attendeeForm.status"
                            :class="selectClass"
                        >
                            <option value="present">Hadir</option>
                            <option value="absent">Tidak Hadir</option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Catatan (opsional)" for-id="attendee-note">
                    <Input
                        id="attendee-note"
                        v-model="attendeeForm.note"
                        :icon="MessageSquareText"
                        maxlength="500"
                    />
                    <p
                        v-if="attendeeErrors.note"
                        class="text-small font-semibold text-danger"
                        role="alert"
                    >
                        {{ attendeeErrors.note }}
                    </p>
                </FormField>
            </form>
        </FormModal>

        <nav
            v-if="(parts?.length ?? 5) > 1"
            aria-label="Bagian Dokumen & Operasional"
            class="mb-3 flex flex-wrap gap-2"
        >
            <a
                v-if="showPart('dokumen')"
                href="#op-dokumen"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >Dokumen ({{ documents.length }})</a
            >
            <a
                v-if="showPart('logistik')"
                href="#op-logistik"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >Logistik ({{ logistics.length }})</a
            >
            <a
                v-if="showPart('rab')"
                href="#op-rab"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >Rincian RAB ({{ rabItems.length }})</a
            >
            <a
                v-if="showPart('notula')"
                href="#op-notula"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >Notula & Berita Acara ({{ minutes.length }})</a
            >
            <a
                v-if="showPart('kehadiran')"
                href="#op-kehadiran"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >Kehadiran Panitia/Narasumber ({{ attendees.length }})</a
            >
        </nav>

        <div class="space-y-3">
            <Panel v-if="showPart('dokumen')" id="op-dokumen">
                <div class="card-surface">
                    <CardHeader
                        title="Dokumen Perencanaan & Dokumentasi"
                        subtitle="KAK, TOR, draf RAB, dan dokumentasi kegiatan."
                        :icon="FileText"
                    />
                    <DataTable
                        :columns="documentColumns"
                        :rows="documents"
                        search-placeholder="Cari dokumen..."
                        empty-title="Belum ada dokumen"
                        empty-description="Unggah KAK, TOR, draf RAB, atau dokumentasi kegiatan."
                    >
                        <template #cell-title="{ row }">
                            <div class="min-w-0">
                                <p class="font-semibold text-ink">
                                    {{ row.title }}
                                </p>
                                <p
                                    v-if="row.notes"
                                    class="text-small mt-0.5 text-ink-muted"
                                >
                                    {{ row.notes }}
                                </p>
                            </div>
                        </template>
                        <template #cell-category="{ row }">
                            <StatusPill :status="String(row.category)" />
                        </template>
                        <template #cell-review_status="{ row }">
                            <div class="flex flex-col items-start gap-1">
                                <StatusPill
                                    :status="
                                        String(row.review_status ?? 'pending')
                                    "
                                />
                                <p
                                    v-if="row.review_note"
                                    class="text-small text-tag-amber-text"
                                >
                                    Catatan tinjauan: {{ row.review_note }}
                                </p>
                            </div>
                        </template>
                        <template #cell-original_name="{ row }">
                            <div class="flex flex-col">
                                <span>{{ row.original_name }}</span>
                                <span class="text-ink-muted">{{
                                    formatSize(Number(row.size))
                                }}</span>
                            </div>
                        </template>
                        <template #cell-created_at="{ row }">
                            <div class="flex flex-col">
                                <span v-if="row.uploader_name">{{
                                    row.uploader_name
                                }}</span>
                                <span class="text-ink-muted">{{
                                    formatDateTime(String(row.created_at))
                                }}</span>
                            </div>
                        </template>
                        <template #cell-aksi="{ row }">
                            <div class="flex flex-wrap justify-end gap-1.5">
                                <a
                                    :href="`/kegiatan/${activity.id}/dokumen/${row.id}/unduh`"
                                    :class="
                                        buttonVariants({
                                            variant: 'secondary',
                                            size: 'sm',
                                        })
                                    "
                                >
                                    <Download
                                        class="size-4"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    Unduh
                                </a>
                                <template
                                    v-if="
                                        reviewableCategories.includes(
                                            String(row.category),
                                        )
                                    "
                                >
                                    <Button
                                        v-if="row.review_status !== 'approved'"
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        @click="
                                            reviewDocument(
                                                row as DocumentRow,
                                                'approved',
                                            )
                                        "
                                    >
                                        <CircleCheck
                                            class="size-4"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        Setujui
                                    </Button>
                                    <Button
                                        v-if="
                                            row.review_status !==
                                            'needs_revision'
                                        "
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        @click="
                                            reviewDocument(
                                                row as DocumentRow,
                                                'needs_revision',
                                            )
                                        "
                                    >
                                        <RotateCcw
                                            class="size-4"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        Minta Revisi
                                    </Button>
                                </template>
                                <Button
                                    v-if="
                                        manageableCategories.includes(
                                            String(row.category),
                                        )
                                    "
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    @click="deleteDocument(row as DocumentRow)"
                                >
                                    <Trash2
                                        class="size-4"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    Hapus
                                </Button>
                            </div>
                        </template>
                    </DataTable>
                </div>
            </Panel>

            <Panel v-if="showPart('logistik')" id="op-logistik">
                <div class="card-surface">
                    <CardHeader
                        title="Logistik Kegiatan"
                        subtitle="Kebutuhan ruangan dan konsumsi selama kegiatan."
                        :icon="Package"
                    />
                    <DataTable
                        :columns="logisticColumns"
                        :rows="logistics"
                        search-placeholder="Cari logistik..."
                        empty-title="Belum ada kebutuhan logistik"
                        empty-description="Tambahkan kebutuhan ruangan atau konsumsi kegiatan."
                    >
                        <template #cell-item_name="{ row }">
                            <div class="min-w-0">
                                <p class="font-semibold text-ink">
                                    {{ row.item_name }}
                                </p>
                                <p
                                    v-if="row.notes"
                                    class="text-small mt-0.5 text-ink-muted"
                                >
                                    {{ row.notes }}
                                </p>
                            </div>
                        </template>
                        <template #cell-category="{ row }">
                            <StatusPill :status="String(row.category)" />
                        </template>
                        <template #cell-is_ready="{ row }">
                            <StatusPill
                                :status="row.is_ready ? 'ready' : 'pending'"
                            />
                        </template>
                        <template #cell-quantity="{ row }">
                            {{ row.quantity }} {{ row.unit ?? '' }}
                        </template>
                        <template #cell-created_at="{ row }">
                            <div class="flex flex-col">
                                <span v-if="row.creator_name">{{
                                    row.creator_name
                                }}</span>
                                <span class="text-ink-muted">{{
                                    formatDateTime(String(row.created_at))
                                }}</span>
                            </div>
                        </template>
                        <template #cell-aksi="{ row }">
                            <div class="flex flex-wrap justify-end gap-1.5">
                                <Button
                                    v-if="canManage"
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    @click="
                                        toggleLogisticReady(row as LogisticRow)
                                    "
                                >
                                    <CircleCheck
                                        class="size-4"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    {{
                                        row.is_ready
                                            ? 'Batal Siap'
                                            : 'Tandai Siap'
                                    }}
                                </Button>
                                <Button
                                    v-if="canManage"
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    @click="deleteLogistic(row as LogisticRow)"
                                >
                                    <Trash2
                                        class="size-4"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    Hapus
                                </Button>
                            </div>
                        </template>
                    </DataTable>
                </div>
            </Panel>

            <Panel v-if="showPart('rab')" id="op-rab">
                <div class="card-surface">
                    <CardHeader
                        title="Rincian RAB"
                        subtitle="Rincian rencana anggaran biaya kegiatan."
                        :icon="FileText"
                    />
                    <DataTable
                        :columns="rabColumns"
                        :rows="rabItems"
                        search-placeholder="Cari rincian RAB..."
                        empty-title="Belum ada rincian RAB"
                        empty-description="Tambahkan rincian RAB atau unggah dokumen RAB."
                    >
                        <template #cell-description="{ row }">
                            <div class="min-w-0">
                                <p class="font-semibold text-ink">
                                    {{ row.description }}
                                </p>
                                <p
                                    v-if="row.notes"
                                    class="text-small mt-0.5 text-ink-muted"
                                >
                                    {{ row.notes }}
                                </p>
                            </div>
                        </template>
                        <template #cell-volume="{ row }">
                            {{ row.volume }} {{ row.unit ?? '' }}
                        </template>
                        <template #cell-unit_price="{ row }">
                            {{ formatRupiah(String(row.unit_price)) }}
                        </template>
                        <template #cell-total="{ row }">
                            <strong class="text-ink">{{
                                formatRupiah(String(row.total))
                            }}</strong>
                        </template>
                        <template #cell-aksi="{ row }">
                            <div class="flex justify-end">
                                <Button
                                    v-if="canManageRab"
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    @click="deleteRab(row as RabItem)"
                                >
                                    <Trash2
                                        class="size-4"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    Hapus
                                </Button>
                            </div>
                        </template>
                    </DataTable>
                    <p
                        v-if="rabItems.length"
                        class="text-small mt-4 font-semibold text-ink"
                    >
                        Total RAB: {{ formatRupiah(rabTotal) }}
                    </p>
                </div>
            </Panel>

            <Panel v-if="showPart('notula')" id="op-notula">
                <div class="card-surface">
                    <CardHeader
                        title="Notula & Berita Acara"
                        subtitle="Catatan rapat dan berita acara kegiatan."
                        :icon="MessageSquareText"
                    />
                    <DataTable
                        :columns="minuteColumns"
                        :rows="minutes"
                        search-placeholder="Cari notula..."
                        empty-title="Belum ada notula atau berita acara"
                        empty-description="Tambahkan notula rapat atau berita acara kegiatan."
                    >
                        <template #cell-title="{ row }">
                            <div class="min-w-0">
                                <p class="font-semibold text-ink">
                                    {{ row.title }}
                                </p>
                                <p
                                    v-if="row.content"
                                    class="text-small mt-0.5 whitespace-pre-line text-ink-secondary"
                                >
                                    {{ row.content }}
                                </p>
                            </div>
                        </template>
                        <template #cell-type="{ row }">
                            <StatusPill :status="String(row.type)" />
                        </template>
                        <template #cell-signed_at="{ row }">
                            <div class="flex flex-col items-start gap-1">
                                <StatusPill
                                    :status="row.signed_at ? 'signed' : 'draft'"
                                />
                                <p
                                    v-if="row.signer_name"
                                    class="text-small text-ink-muted"
                                >
                                    Disahkan {{ row.signer_name }}
                                </p>
                            </div>
                        </template>
                        <template #cell-created_at="{ row }">
                            {{ formatDateTime(String(row.created_at)) }}
                        </template>
                        <template #cell-aksi="{ row }">
                            <div class="flex flex-wrap justify-end gap-1.5">
                                <Button
                                    v-if="canSignMinute && !row.signed_at"
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    @click="signMinute(row as MinuteRow)"
                                >
                                    <PenLine
                                        class="size-4"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    Sahkan
                                </Button>
                                <Button
                                    v-if="canManageRecords"
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    @click="deleteMinute(row as MinuteRow)"
                                >
                                    <Trash2
                                        class="size-4"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    Hapus
                                </Button>
                            </div>
                        </template>
                    </DataTable>
                </div>
            </Panel>

            <Panel v-if="showPart('kehadiran')" id="op-kehadiran">
                <div class="card-surface">
                    <CardHeader
                        title="Kehadiran Panitia & Narasumber"
                        subtitle="Daftar hadir panitia dan narasumber per sesi (terpisah dari rekap presensi peserta)."
                        :icon="UserRound"
                    />
                    <DataTable
                        :columns="attendeeColumns"
                        :rows="attendeeRows"
                        mobile-table
                        search-placeholder="Cari kehadiran..."
                        empty-title="Belum ada catatan kehadiran"
                        empty-description="Catat kehadiran panitia atau narasumber pada sesi kegiatan."
                    >
                        <template #cell-attendee_type="{ row }"
                            ><StatusPill :status="String(row.attendee_type)"
                        /></template>
                        <template #cell-status="{ row }"
                            ><StatusPill :status="String(row.status)"
                        /></template>
                        <template #cell-aksi="{ row }">
                            <div class="flex justify-end">
                                <Button
                                    v-if="canManageRecords"
                                    type="button"
                                    size="sm"
                                    variant="destructive"
                                    @click="deleteAttendee(row as AttendeeRow)"
                                >
                                    <Trash2
                                        class="size-4"
                                        stroke-width="1.75"
                                        aria-hidden="true"
                                    />
                                    Hapus
                                </Button>
                            </div>
                        </template>
                    </DataTable>
                </div>
            </Panel>
        </div>
    </div>
</template>
