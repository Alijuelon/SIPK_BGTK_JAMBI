<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BookOpen,
    CalendarDays,
    ChartColumn,
    ClipboardCheck,
    Clock,
    FileSpreadsheet,
    Layers3,
    ListChecks,
    NotebookPen,
    Pencil,
    Plus,
    QrCode,
    Timer,
    Trash2,
    Type,
    UserMinus,
    UserPlus,
    UserRound,
    Users,
    Video,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
    type DataTableRow,
} from '@/components/DataTable.vue';
import FormModal from '@/components/FormModal.vue';
import InputError from '@/components/InputError.vue';
import InputIcon from '@/components/InputIcon.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useActivityBack } from '@/lib/back';
import { confirmAction } from '@/lib/confirm';
import { formatStatusLabel } from '@/lib/status';

const activityBack = useActivityBack();

type ClassMember = {
    id: number;
    application_id: number;
    user_id: string;
    user?: { id: string; name: string; email?: string } | null;
    application?: { id: number; status: string } | null;
};

type ClassRow = {
    id: number;
    name: string;
    members_count?: number;
    sessions_count?: number;
    task_definitions_count?: number;
    members?: ClassMember[];
};

type SessionRow = {
    id: number;
    title: string;
    activity_class_id: number | null;
    facilitator_id?: string | null;
    activity_class?: { id: number; name: string } | null;
    facilitator?: { id: string; name: string } | null;
    starts_at: string;
    ends_at: string;
    total_jp: number;
    meeting_url?: string | null;
    has_attendance?: boolean;
};

type EligibleParticipant = {
    application_id: number;
    user_id: string;
    name: string | null;
    email: string | null;
    status: string;
    activity_class_id: number | null;
};

const props = defineProps<{
    activity: { id: number; title: string; starts_at?: string; ends_at?: string };
    canManage: boolean;
    canManageMaterials?: boolean;
    canDisplayQr?: boolean;
    classes: ClassRow[];
    sessions: SessionRow[];
    eligibleParticipants: EligibleParticipant[];
    facilitators: { id: string; name: string }[];
    embedded?: boolean;
}>();

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const className = ref('');
const editingClassId = ref<number | null>(null);
const classOpen = ref(false);
const classBusy = ref(false);
const errors = ref<Record<string, string>>({});
const openClass = () => {
    editingClassId.value = null;
    className.value = '';
    errors.value = {};
    classOpen.value = true;
};
const openEditClass = (item: ClassRow) => {
    editingClassId.value = item.id;
    className.value = item.name;
    errors.value = {};
    classOpen.value = true;
};
const saveClass = () => {
    if (!className.value.trim()) return;
    classBusy.value = true;
    errors.value = {};
    const url = editingClassId.value
        ? `/panitia/kelas/${editingClassId.value}`
        : `/panitia/kegiatan/${props.activity.id}/kelas`;
    const method = editingClassId.value ? 'patch' : 'post';
    router[method](
        url,
        { name: className.value },
        {
            preserveScroll: true,
            onError: (e) => {
                errors.value = e;
            },
            onSuccess: () => {
                className.value = '';
                editingClassId.value = null;
                classOpen.value = false;
            },
            onFinish: () => (classBusy.value = false),
        },
    );
};

const canDeleteClass = (item: ClassRow): boolean =>
    (item.members_count ?? 0) === 0
    && (item.sessions_count ?? 0) === 0
    && (item.task_definitions_count ?? 0) === 0;

const deleteClass = async (item: ClassRow) => {
    if (
        !(await confirmAction({
            title: 'Hapus kelas?',
            description: `Kelas ${item.name} akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/panitia/kelas/${item.id}`, { preserveScroll: true });
};

const classColumns: DataTableColumn[] = [
    { key: 'name', label: 'Kelas' },
    { key: 'members_count', label: 'Peserta' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const membersClassId = ref<number | null>(null);
const membersClass = computed<ClassRow | null>(() =>
    membersClassId.value === null
        ? null
        : (props.classes.find((item) => item.id === membersClassId.value) ?? null),
);
const openMembers = (row: DataTableRow) => {
    membersClassId.value = Number(row.id);
};
const closeMembers = () => {
    membersClassId.value = null;
};

const assignChoice = reactive<Record<number, string | number>>({});
const assignOpen = ref(false);
const assignClass = ref<ClassRow | null>(null);
const assignBusy = ref(false);
const openAssign = (item: ClassRow) => {
    assignClass.value = item;
    assignChoice[item.id] = '';
    assignOpen.value = true;
};
const setAssignOpen = (open: boolean) => {
    assignOpen.value = open;
    if (!open) assignClass.value = null;
};
const participantClassName = (classId: number | null): string | null => {
    if (!classId) return null;
    return props.classes.find((c) => c.id === classId)?.name ?? 'Kelas lain';
};
const assignMember = async (item: ClassRow | null) => {
    if (!item) return;
    const applicationId = assignChoice[item.id];
    if (!applicationId) return;
    const picked = props.eligibleParticipants.find((p) => Number(p.application_id) === Number(applicationId));
    if (picked?.activity_class_id) {
        const fromName = participantClassName(picked.activity_class_id);
        const ok = await confirmAction({
            title: 'Pindahkan peserta antar kelas?',
            description: `${picked.name ?? picked.email ?? 'Peserta'} saat ini berada di ${fromName} dan akan dipindahkan ke ${item.name}.`,
            confirmLabel: 'Pindahkan',
        });
        if (!ok) return;
    }
    assignBusy.value = true;
    router.post(`/panitia/kelas/${item.id}/peserta`, { application_id: applicationId }, {
        preserveScroll: true,
        onSuccess: () => {
            assignOpen.value = false;
            assignClass.value = null;
        },
        onFinish: () => (assignBusy.value = false),
    });
};

const removeMember = async (item: ClassRow, member: ClassMember) => {
    if (
        !(await confirmAction({
            title: 'Keluarkan peserta?',
            description: `${member.user?.name ?? 'Peserta'} akan dikeluarkan dari ${item.name}.`,
            confirmLabel: 'Keluarkan',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/panitia/kelas/${item.id}/peserta/${member.id}`, { preserveScroll: true });
};

const availableParticipants = (item: ClassRow): EligibleParticipant[] =>
    props.eligibleParticipants.filter((p) => p.activity_class_id !== item.id);

const newSession = () => ({
    id: null as number | null,
    title: '',
    activity_class_id: '' as string | number,
    facilitator_id: '' as string,
    date: '',
    starts_at: '',
    ends_at: '',
    total_jp: 1,
    meeting_url: '',
});
const sessionForm = reactive(newSession());
const sessionOpen = ref(false);
const sessionBusy = ref(false);
const pad = (n: number) => String(n).padStart(2, '0');
const toDateParts = (value?: string | null): { date: string; time: string } => {
    if (!value) return { date: '', time: '' };
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return { date: '', time: '' };
    return {
        date: `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`,
        time: `${pad(d.getHours())}:${pad(d.getMinutes())}`,
    };
};
const openSession = () => {
    Object.assign(sessionForm, newSession());
    errors.value = {};
    sessionOpen.value = true;
};
const openEditSession = (item: SessionRow) => {
    const start = toDateParts(item.starts_at);
    const end = toDateParts(item.ends_at);
    Object.assign(sessionForm, {
        id: item.id,
        title: item.title,
        activity_class_id: item.activity_class_id ?? '',
        facilitator_id: item.facilitator_id ?? item.facilitator?.id ?? '',
        date: start.date,
        starts_at: start.time,
        ends_at: end.time,
        total_jp: Number(item.total_jp ?? 1),
        meeting_url: item.meeting_url ?? '',
    });
    errors.value = {};
    sessionOpen.value = true;
};
const setSessionOpen = (open: boolean) => {
    sessionOpen.value = open;
    if (!open) Object.assign(sessionForm, newSession());
    errors.value = {};
};
const saveSession = () => {
    sessionBusy.value = true;
    errors.value = {};
    const url = sessionForm.id
        ? `/panitia/jadwal-sesi/${sessionForm.id}`
        : `/panitia/kegiatan/${props.activity.id}/jadwal-sesi`;
    const method = sessionForm.id ? 'patch' : 'post';
    router[method](
        url,
        {
            title: sessionForm.title,
            activity_class_id: sessionForm.activity_class_id,
            facilitator_id: sessionForm.facilitator_id || null,
            date: sessionForm.date,
            starts_at: sessionForm.starts_at,
            ends_at: sessionForm.ends_at,
            total_jp: sessionForm.total_jp,
            meeting_url: sessionForm.meeting_url || null,
        },
        {
            preserveScroll: true,
            onError: (e) => {
                errors.value = e;
            },
            onSuccess: () => {
                Object.assign(sessionForm, newSession());
                sessionOpen.value = false;
            },
            onFinish: () => (sessionBusy.value = false),
        },
    );
};

const deleteSession = async (item: SessionRow) => {
    if (
        !(await confirmAction({
            title: 'Hapus sesi?',
            description: `Sesi ${item.title} akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/panitia/jadwal-sesi/${item.id}`, { preserveScroll: true });
};

const formatDateTime = (value?: string | null): string => {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value).slice(0, 16);
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const sessionColumns: DataTableColumn[] = [
    { key: 'title', label: 'Sesi' },
    { key: 'class_name', label: 'Kelas' },
    { key: 'starts_at', label: 'Jadwal' },
    { key: 'total_jp', label: 'JP' },
    { key: 'facilitator_name', label: 'Fasilitator' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const sessionRows = computed<DataTableRow[]>(() =>
    props.sessions.map((item): DataTableRow => ({
        ...item,
        class_name: item.activity_class?.name ?? 'Tanpa kelas',
        facilitator_name: item.facilitator?.name ?? 'Belum ada fasilitator',
        starts_label: formatDateTime(item.starts_at),
        ends_label: formatDateTime(item.ends_at),
    })),
);
</script>

<template>
    <Head v-if="!embedded" title="Kelas & Sesi Pembelajaran" />
    <div>
        <PageHeader
            :compact="embedded" :back-href="embedded ? undefined : activityBack(activity.id, 'pembelajaran')" back-label="Kembali ke daftar kegiatan" title="Kelas & Sesi Pembelajaran" :icon="Layers3" :description="embedded ? undefined : activity.title">
            <Link
                :href="`/panitia/kegiatan/${activity.id}/bank-soal`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <ListChecks class="size-4" stroke-width="1.75" aria-hidden="true" />
                Bank Soal
            </Link>
            <Link
                :href="`/panitia/kegiatan/${activity.id}/tugas`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <NotebookPen class="size-4" stroke-width="1.75" aria-hidden="true" />
                Tugas
            </Link>
            <Link
                :href="`/panitia/kegiatan/${activity.id}/penilaian`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <ClipboardCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                Penilaian
            </Link>
            <Link
                :href="`/panitia/kegiatan/${activity.id}/rekap-nilai`"
                :class="buttonVariants({ size: 'sm' })"
            >
                <ChartColumn class="size-4" stroke-width="1.75" aria-hidden="true" />
                Rekap Nilai
            </Link>
            <Button v-if="canManage" type="button" size="sm" @click="openClass">
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Tambah Kelas
            </Button>
            <Button
                v-if="canManage"
                type="button"
                size="sm"
                :disabled="!classes.length"
                :title="!classes.length ? 'Buat kelas terlebih dahulu sebelum menambah sesi.' : undefined"
                @click="openSession"
            >
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Tambah Sesi
            </Button>
        </PageHeader>

        <p v-if="canManage && !classes.length" class="mb-3 text-small text-ink-muted">
            Buat minimal satu kelas terlebih dahulu untuk dapat menambahkan jadwal sesi.
        </p>

        <div>
            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="Kelas"
                        subtitle="Kelompokkan peserta untuk jadwal sesi, materi, dan tugas kelas."
                        :icon="Layers3"
                    />

                    <DataTable
                        :columns="classColumns"
                        :rows="classes"
                        search-placeholder="Cari kelas..."
                        empty-title="Belum ada kelas"
                        empty-description="Buat kelas pertama untuk menempatkan peserta."
                    >
                        <template #cell-members_count="{ row }">
                            <button
                                type="button"
                                class="rounded-input text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35"
                                    @click="openMembers(row as ClassRow)"
                            >
                                {{ row.members_count ?? 0 }} peserta
                            </button>
                        </template>
                        <template #cell-aksi="{ row }">
                            <div class="flex flex-wrap justify-end gap-1.5">
                                <Button
                                    v-if="canManage && availableParticipants(row as ClassRow).length"
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    @click="openAssign(row as ClassRow)"
                                >
                                    <UserPlus class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Tempatkan Peserta
                                </Button>
                                <Button
                                    v-if="canManage"
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    @click="openEditClass(row as ClassRow)"
                                >
                                    <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Ubah
                                </Button>
                                <Button
                                    v-if="canManage && canDeleteClass(row as ClassRow)"
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    @click="deleteClass(row as ClassRow)"
                                >
                                    <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Hapus
                                </Button>
                            </div>
                        </template>
                    </DataTable>
                </div>
            </Panel>

        </div>

        <Panel class="mt-4">
            <div class="card-surface">
                <CardHeader title="Daftar sesi" :icon="CalendarDays" />
                <DataTable
                    :columns="sessionColumns"
                    :rows="sessionRows"
                    search-placeholder="Cari sesi..."
                    empty-title="Belum ada jadwal sesi"
                    empty-description="Tambahkan sesi untuk membuka presensi QR dan penilaian."
                >
                    <template #cell-title="{ row }">
                        <div class="min-w-0">
                            <p class="font-semibold text-ink">{{ row.title }}</p>
                            <div
                                v-if="row.meeting_url || row.has_attendance"
                                class="mt-1 flex flex-wrap items-center gap-1.5"
                            >
                                <a
                                    v-if="row.meeting_url"
                                    :href="String(row.meeting_url)"
                                    target="_blank"
                                    rel="noopener"
                                    class="inline-flex items-center gap-1.5 text-small font-semibold text-primary hover:underline"
                                >
                                    <Video class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                    Tautan daring
                                </a>
                                <span
                                    v-if="row.has_attendance"
                                    class="inline-flex items-center gap-1 rounded-pill bg-tag-amber-bg px-2 py-0.5 text-tag text-tag-amber-text"
                                >
                                    <QrCode class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                    Ada presensi
                                </span>
                            </div>
                        </div>
                    </template>
                    <template #cell-starts_at="{ row }">
                        <div class="flex flex-col">
                            <span>{{ row.starts_label }}</span>
                            <span class="text-ink-muted">s.d. {{ row.ends_label }}</span>
                        </div>
                    </template>
                    <template #cell-aksi="{ row }">
                        <div class="flex flex-wrap justify-end gap-1.5">
                            <Link
                                v-if="canManageMaterials"
                                :href="`/panitia/sesi/${row.id}/materi`"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                            >
                                <BookOpen class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Materi
                            </Link>
                            <Link
                                v-if="canDisplayQr"
                                :href="`/sesi/${row.id}/qr`"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                            >
                                <QrCode class="size-4" stroke-width="1.75" aria-hidden="true" />
                                QR
                            </Link>
                            <Link
                                :href="`/sesi/${row.id}/presensi/review`"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                            >
                                <ClipboardCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Review Presensi
                            </Link>
                            <Link
                                :href="`/sesi/${row.id}/presensi/rekap`"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                            >
                                <FileSpreadsheet class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Rekap
                            </Link>
                            <Button
                                v-if="canManage && !row.has_attendance"
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="openEditSession(row as SessionRow)"
                            >
                                <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Ubah
                            </Button>
                            <Button
                                v-if="canManage && !row.has_attendance"
                                type="button"
                                variant="destructive"
                                size="sm"
                                @click="deleteSession(row as SessionRow)"
                            >
                                <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Hapus
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>

        <FormModal
            :open="classOpen"
            :title="editingClassId ? 'Ubah Nama Kelas' : 'Tambah Kelas'"
            description="Kelompokkan peserta untuk jadwal sesi, materi, dan tugas kelas."
            form-id="class-form"
            :submit-label="editingClassId ? 'Simpan' : 'Tambah'"
            :processing="classBusy"
            @update:open="classOpen = $event"
        >
            <form id="class-form" class="grid gap-3" @submit.prevent="saveClass">
                <Input
                    v-model="className"
                    :icon="Layers3"
                    aria-label="Nama kelas"
                    required
                    maxlength="120"
                    placeholder="Nama kelas"
                />
                <InputError :message="errors.name" />
            </form>
        </FormModal>

        <Modal
            :open="membersClass !== null"
            :title="`Peserta - ${membersClass?.name ?? ''}`"
            @update:open="closeMembers"
        >
            <div v-if="membersClass" class="space-y-1.5">
                <div
                    v-for="member in membersClass.members ?? []"
                    :key="member.id"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-input bg-surface-soft px-3 py-2 text-small"
                >
                    <span class="flex min-w-0 items-center gap-1.5 text-ink">
                        <UserRound class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        {{ member.user?.name ?? member.user_id }}
                        <span class="text-ink-muted">
                            · {{ formatStatusLabel(member.application?.status) }}
                        </span>
                    </span>
                    <Button
                        v-if="canManage"
                        type="button"
                        variant="secondary"
                        size="sm"
                        @click="membersClass && removeMember(membersClass, member)"
                    >
                        <UserMinus class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Keluarkan
                    </Button>
                </div>
                <p
                    v-if="!(membersClass.members ?? []).length"
                    class="text-small text-ink-muted"
                >
                    Belum ada peserta di kelas ini.
                </p>
            </div>
            <template #footer>
                <Button type="button" variant="secondary" @click="closeMembers">Tutup</Button>
            </template>
        </Modal>

        <FormModal
            :open="assignOpen"
            :title="`Tempatkan Peserta - ${assignClass?.name ?? ''}`"
            description="Peserta yang sudah berada di kelas lain akan dikonfirmasi sebelum dipindahkan."
            form-id="assign-member-form"
            submit-label="Tempatkan"
            :processing="assignBusy"
            :submit-disabled="!assignClass || !assignChoice[assignClass.id]"
            @update:open="setAssignOpen"
        >
            <form v-if="assignClass" id="assign-member-form" class="grid gap-3" @submit.prevent="assignMember(assignClass)">
                <InputIcon :icon="Users">
                    <select
                        v-model="assignChoice[assignClass.id]"
                        aria-label="Peserta"
                        :class="selectClass"
                    >
                        <option value="">Pilih peserta...</option>
                        <option
                            v-for="p in availableParticipants(assignClass)"
                            :key="p.application_id"
                            :value="p.application_id"
                        >
                            {{ p.name ?? p.email }} ({{ formatStatusLabel(p.status) }}{{ p.activity_class_id ? ` · saat ini di ${participantClassName(p.activity_class_id)}` : '' }})
                        </option>
                    </select>
                </InputIcon>
            </form>
        </FormModal>

        <FormModal
            :open="sessionOpen"
            :title="sessionForm.id ? 'Ubah jadwal sesi' : 'Tambah jadwal sesi'"
            description="Peserta kelas otomatis terdaftar di sesi. Fasilitator tidak boleh bentrok jadwal."
            form-id="session-form"
            size="lg"
            :submit-label="sessionForm.id ? 'Simpan perubahan' : 'Simpan sesi'"
            :processing="sessionBusy"
            @update:open="setSessionOpen"
        >
            <form id="session-form" class="grid gap-3" @submit.prevent="saveSession">
                <Input
                    v-model="sessionForm.title"
                    :icon="Type"
                    aria-label="Judul sesi"
                    required
                    maxlength="160"
                    placeholder="Judul sesi"
                />
                <InputError :message="errors.title" />
                <InputIcon :icon="Layers3">
                    <select v-model="sessionForm.activity_class_id" aria-label="Kelas" required :class="selectClass">
                        <option value="">Pilih kelas</option>
                        <option v-for="item in classes" :key="item.id" :value="item.id">
                            {{ item.name }}
                        </option>
                    </select>
                </InputIcon>
                <InputError :message="errors.activity_class_id" />
                <InputIcon :icon="UserRound">
                    <select v-model="sessionForm.facilitator_id" aria-label="Fasilitator" :class="selectClass">
                        <option value="">Tanpa fasilitator</option>
                        <option v-for="item in facilitators" :key="item.id" :value="item.id">
                            {{ item.name }}
                        </option>
                    </select>
                </InputIcon>
                <InputError :message="errors.facilitator_id" />
                <Input v-model="sessionForm.date" :icon="CalendarDays" aria-label="Tanggal sesi" required type="date" />
                <InputError :message="errors.date" />
                <div class="grid grid-cols-2 gap-2">
                    <Input v-model="sessionForm.starts_at" :icon="Clock" aria-label="Waktu mulai" required type="time" />
                    <Input v-model="sessionForm.ends_at" :icon="Clock" aria-label="Waktu selesai" required type="time" />
                </div>
                <InputError :message="errors.starts_at || errors.ends_at" />
                <Input
                    v-model.number="sessionForm.total_jp"
                    :icon="Timer"
                    aria-label="Total JP"
                    required
                    min="1"
                    type="number"
                    placeholder="JP"
                />
                <InputError :message="errors.total_jp" />
                <Input
                    v-model="sessionForm.meeting_url"
                    :icon="Video"
                    aria-label="Tautan daring"
                    type="url"
                    placeholder="Tautan daring (opsional)"
                />
                <InputError :message="errors.meeting_url" />
            </form>
        </FormModal>
    </div>
</template>
