<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarDays,
    Check,
    CircleCheck,
    Download,
    Eye,
    FileText,
    History,
    Layers3,
    Lock,
    LockOpen,
    MailPlus,
    MessageSquareText,
    Paperclip,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    Send,
    Timer,
    TriangleAlert,
    Type,
    UserCheck,
    UserMinus,
    UserPlus,
    UserRound,
    Users,
    X,
} from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, { type DataTableColumn } from '@/components/DataTable.vue';
import EmptyState from '@/components/EmptyState.vue';
import FilterPanel from '@/components/FilterPanel.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import type { TagTone } from '@/components/TagChip.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { formatDateTime } from '@/lib/date';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useActivityBack } from '@/lib/back';
import { alertAction } from '@/lib/confirm';

const activityBack = useActivityBack();

type StatusOption = { value: string; label: string };
type DocumentRow = {
    id: number;
    type: string;
    status: string;
    review_note: string | null;
    verified_at?: string | null;
    download_url: string;
};
type ApplicationRow = {
    id: number;
    status: string;
    display_status: string;
    status_label: string;
    registration_code: string | null;
    name: string;
    school: string | null;
    level: string | null;
    region: string | null;
    user: { id?: string; name?: string; email?: string };
    submitted_at: string | null;
    revision_note: string | null;
    status_notes: string | null;
    documents: DocumentRow[];
    can: { review: boolean; select: boolean; manage: boolean };
};
type PaginationLink = { url: string | null; label: string; active: boolean };
type Paginator = {
    data: ApplicationRow[];
    total: number;
    from: number | null;
    to: number | null;
    current_page: number;
    last_page: number;
    links: PaginationLink[];
};
type Candidate = { id: number; name: string; status: string; status_label: string; registration_code: string | null };
type SessionRow = {
    id: number;
    title: string;
    starts_at: string;
    ends_at: string;
    total_jp: number;
    facilitators?: string[];
    participants_count?: number;
};
type HistoryRow = {
    id: number;
    application_id: number;
    from_label: string;
    to_label: string;
    replacement_application_id: number | null;
    note: string | null;
    actor_name: string | null;
    created_at: string;
};

const props = defineProps<{
    activity: { id: number; title: string; quota: number };
    applications: Paginator;
    filters: { q: string; status: string };
    statuses: StatusOption[];
    counts: Record<string, number>;
    candidates: Candidate[];
    sessions: SessionRow[];
    facilitators: { id: string; name: string }[];
    proposals: { id: number; status: string; note: string | null; created_at: string }[];
    histories: HistoryRow[];
    canLock?: boolean;
    canInvite?: boolean;
    canManageParticipants?: boolean;
    canManageSessions?: boolean;
    isReadOnly?: boolean;
    lockedAt?: string | null;
    embedded?: boolean;
}>();

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const page = usePage();
const search = ref(props.filters.q);
const statusFilter = ref(props.filters.status);
const seatCount = computed(
    () =>
        (props.counts.selected ?? 0) +
        (props.counts.confirmed ?? 0) +
        (props.counts.active_participant ?? 0),
);

const rowState = reactive<
    Record<number, { note: string; docNote: Record<number, string>; reason: string; busy: boolean }>
>({});
const stateFor = (id: number) => {
    if (!rowState[id]) {
        rowState[id] = { note: '', docNote: {}, reason: '', busy: false };
    }

    return rowState[id];
};

const detailApp = ref<ApplicationRow | null>(null);

const unlockParticipants = () => {
    const reason = window.prompt('Alasan membuka kunci daftar peserta (minimal 3 karakter):');
    if (!reason || reason.trim().length < 3) return;
    router.post(`/kegiatan/${props.activity.id}/buka-kunci-peserta`, { reason: reason.trim() }, { preserveScroll: true });
};

const applyFilters = () => {
    const current = new URL(page.url, window.location.origin);
    const params: Record<string, string | undefined> = {
        q: search.value || undefined,
        status: statusFilter.value || undefined,
    };
    const kegiatan = current.searchParams.get('kegiatan');
    if (kegiatan) params.kegiatan = kegiatan;

    router.get(current.pathname, params, { preserveState: true, replace: true });
};

const resetFilters = () => {
    search.value = '';
    statusFilter.value = '';
    applyFilters();
};

const review = async (app: ApplicationRow, status: 'valid' | 'needs_revision' | 'rejected', documentId?: number) => {
    const state = stateFor(app.id);
    const note = documentId ? (state.docNote[documentId] ?? '') : state.note;

    if (status !== 'valid' && !note.trim()) {
        await alertAction('Catatan wajib diisi untuk revisi atau penolakan.');
        return;
    }

    state.busy = true;
    router.post(
        `/panitia/pendaftaran/${app.id}/review`,
        { status, note: note || null, document_id: documentId ?? null },
        {
            preserveScroll: true,
            onSuccess: () => {
                if (documentId) state.docNote[documentId] = '';
                else state.note = '';
            },
            onFinish: () => {
                state.busy = false;
            },
        },
    );
};

const setSelection = (app: ApplicationRow, status: 'selected' | 'waitlisted' | 'confirmed') => {
    const state = stateFor(app.id);
    state.busy = true;
    router.post(
        `/panitia/pendaftaran/${app.id}/seleksi`,
        { status, note: state.note || null },
        {
            preserveScroll: true,
            onFinish: () => {
                state.busy = false;
            },
        },
    );
};

const managerWithdraw = async (app: ApplicationRow) => {
    const state = stateFor(app.id);
    if (!state.reason.trim()) {
        await alertAction('Alasan pengunduran diri wajib diisi.');
        return;
    }
    state.busy = true;
    router.post(
        `/panitia/pendaftaran/${app.id}/mundur`,
        { reason: state.reason },
        {
            preserveScroll: true,
            onSuccess: () => {
                state.reason = '';
            },
            onFinish: () => {
                state.busy = false;
            },
        },
    );
};

const selectedIds = ref<number[]>([]);
const waitlistedIds = ref<number[]>([]);
const proposalNote = ref('');

const proposalOpen = ref(false);
const proposalBusy = ref(false);
const openProposal = () => {
    proposalNote.value = '';
    proposalOpen.value = true;
};
const submitProposal = () => {
    proposalBusy.value = true;
    router.post(`/panitia/kegiatan/${props.activity.id}/usulan-seleksi`, {
        selected_ids: selectedIds.value,
        waitlisted_ids: waitlistedIds.value,
        note: proposalNote.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            proposalNote.value = '';
            proposalOpen.value = false;
        },
        onFinish: () => (proposalBusy.value = false),
    });
};

const toggleId = (arr: number[], id: number) => {
    const idx = arr.indexOf(id);
    if (idx === -1) arr.push(id);
    else arr.splice(idx, 1);
};

const sessionTitle = ref('');
const sessionStarts = ref('');
const sessionEnds = ref('');
const sessionJp = ref(4);
const sessionOpen = ref(false);
const sessionBusy = ref(false);
const resetSession = () => {
    sessionTitle.value = '';
    sessionStarts.value = '';
    sessionEnds.value = '';
    sessionJp.value = 4;
};
const openSession = () => {
    resetSession();
    sessionOpen.value = true;
};
const setSessionOpen = (open: boolean) => {
    sessionOpen.value = open;
    if (!open) resetSession();
};
const createSession = () => {
    sessionBusy.value = true;
    router.post(`/panitia/kegiatan/${props.activity.id}/sesi`, {
        title: sessionTitle.value,
        starts_at: sessionStarts.value,
        ends_at: sessionEnds.value,
        total_jp: sessionJp.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            resetSession();
            sessionOpen.value = false;
        },
        onFinish: () => (sessionBusy.value = false),
    });
};

const assignSessionId = ref<number | string>(props.sessions?.[0]?.id ?? '');
const assignFacilitatorId = ref<string>(props.facilitators?.[0]?.id ?? '');
const assignOpen = ref(false);
const assignBusy = ref(false);
const openAssignFacilitator = () => {
    assignSessionId.value = props.sessions?.[0]?.id ?? '';
    assignFacilitatorId.value = props.facilitators?.[0]?.id ?? '';
    assignOpen.value = true;
};
const assignFacilitator = () => {
    if (!assignSessionId.value || !assignFacilitatorId.value) return;
    assignBusy.value = true;
    router.post(`/panitia/kegiatan/${props.activity.id}/fasilitator`, {
        class_session_id: assignSessionId.value,
        user_id: assignFacilitatorId.value,
    }, {
        preserveScroll: true,
        onSuccess: () => (assignOpen.value = false),
        onFinish: () => (assignBusy.value = false),
    });
};

const enrollSessionByApp = ref<Record<number, number | string>>({});
const enroll = (applicationId: number) => {
    const sessionId = enrollSessionByApp.value[applicationId] ?? props.sessions?.[0]?.id;
    if (!sessionId) return;
    router.post(`/panitia/sesi/${sessionId}/peserta`, { application_id: applicationId });
};

const withdrawnAppId = ref<number | string>('');
const replacementAppId = ref<number | string>('');
const replaceNote = ref('');
const waitlistedCandidates = computed(() => props.candidates.filter((item) => item.status === 'waitlisted'));
const withdrawableCandidates = computed(() =>
    props.candidates.filter((item) => ['selected', 'confirmed', 'waitlisted', 'withdrawn'].includes(item.status)),
);
const replaceOpen = ref(false);
const replaceBusy = ref(false);
const openReplace = () => {
    withdrawnAppId.value = '';
    replacementAppId.value = '';
    replaceNote.value = '';
    replaceOpen.value = true;
};
const replaceParticipant = () => {
    replaceBusy.value = true;
    router.post(`/panitia/kegiatan/${props.activity.id}/ganti-peserta`, {
        withdrawn_application_id: withdrawnAppId.value,
        replacement_application_id: replacementAppId.value,
        note: replaceNote.value || null,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            withdrawnAppId.value = '';
            replacementAppId.value = '';
            replaceNote.value = '';
            replaceOpen.value = false;
        },
        onFinish: () => (replaceBusy.value = false),
    });
};

const statusTone = (status: string): TagTone => {
    if (['valid', 'confirmed', 'active_participant', 'passed'].includes(status)) return 'green';
    if (['needs_revision', 'waitlisted', 'under_review', 'submitted'].includes(status)) return 'amber';
    if (['rejected', 'withdrawn', 'replaced', 'failed'].includes(status)) return 'red';
    return 'blue';
};

const sessionRows = computed(() =>
    props.sessions.map((s) => ({
        id: s.id,
        title: `${s.title} (${s.total_jp} JP)`,
        facilitators: s.facilitators?.length ? s.facilitators.join(', ') : '-',
        participants_count: s.participants_count ?? 0,
    })),
);
const sessionColumns: DataTableColumn[] = [
    { key: 'title', label: 'Sesi', sortable: false },
    { key: 'facilitators', label: 'Fasilitator', sortable: false },
    { key: 'participants_count', label: 'Peserta', sortable: false, align: 'right' },
];

const historyRows = computed(() =>
    props.histories.map((h) => ({
        id: h.id,
        application_id: `Pendaftaran #${h.application_id}`,
        change: `${h.from_label} → ${h.to_label}`,
        replacement: h.replacement_application_id ? `#${h.replacement_application_id}` : '-',
        actor_name: h.actor_name ?? 'Sistem',
        note: h.note ?? '-',
        created_at: formatDateTime(h.created_at),
    })),
);
const historyColumns: DataTableColumn[] = [
    { key: 'application_id', label: 'Pendaftaran', sortable: false },
    { key: 'change', label: 'Perubahan', sortable: false },
    { key: 'replacement', label: 'Pengganti', sortable: false },
    { key: 'actor_name', label: 'Oleh', sortable: false },
    { key: 'note', label: 'Catatan', sortable: false },
    { key: 'created_at', label: 'Waktu', sortable: false },
];
</script>

<template>
    <Head v-if="!embedded" title="Peserta & Seleksi" />
    <div>
        <PageHeader
            :compact="embedded"
            :back-href="embedded ? undefined : activityBack(activity.id, 'pendaftar')"
            title="Peserta & Seleksi"
            :icon="Users"
            :description="`${embedded ? '' : `${activity.title} · `}Kuota ${activity.quota} · Total pendaftar ${applications.total} · Kursi terisi ${seatCount}`"
        >
            <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto sm:flex-wrap sm:justify-end">
                <Link
                    v-if="canInvite"
                    :href="`/kegiatan/${activity.id}/undangan`"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <MailPlus class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Undangan
                </Link>
                <Button
                    v-if="canLock && !lockedAt"
                    type="button"
                    size="sm"
                    @click="router.post(`/kegiatan/${activity.id}/kunci-peserta`)"
                >
                    <Lock class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Kunci Peserta
                </Button>
                <Button
                    v-if="canLock && lockedAt"
                    type="button"
                    size="sm"
                    variant="destructive"
                    @click="unlockParticipants"
                >
                    <LockOpen class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Buka Kunci
                </Button>
                <Button v-if="canManageParticipants" type="button" size="sm" @click="openProposal">
                    <Send class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Ajukan Usulan
                </Button>
                <Button
                    v-if="canManageParticipants"
                    type="button"
                    size="sm"
                    variant="secondary"
                    @click="openReplace"
                >
                    <RefreshCw class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Ganti Peserta
                </Button>
                <Button
                    v-if="canManageSessions"
                    type="button"
                    size="sm"
                    variant="secondary"
                    @click="openSession"
                >
                    <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Buat Sesi
                </Button>
                <Button
                    v-if="canManageSessions"
                    type="button"
                    size="sm"
                    variant="secondary"
                    @click="openAssignFacilitator"
                >
                    <UserRound class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Atur Fasilitator
                </Button>
            </div>
        </PageHeader>

        <div
            v-if="isReadOnly"
            class="mb-4 flex items-start gap-2 rounded-inner border border-border bg-surface-soft p-3 text-small text-ink-secondary"
        >
            <Lock class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
            <span class="min-w-0 break-words">
                Mode baca saja: posisi Anda dapat melihat data pendaftar, tetapi verifikasi berkas dan penetapan peserta hanya dilakukan oleh Ketua/Anggota sesuai kewenangan.
            </span>
        </div>

        <div
            v-if="lockedAt"
            class="mb-4 flex items-start gap-2 rounded-inner border border-primary/30 bg-surface-soft p-3 text-small text-ink-secondary"
        >
            <Lock class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
            <span class="min-w-0 break-words">
                Daftar peserta final telah dikunci pada {{ formatDateTime(lockedAt) }}. Perubahan status peserta dan penetapan dinonaktifkan sampai kunci dibuka oleh Ketua.
            </span>
        </div>

        <FilterPanel
            title="Filter pendaftar"
            class="mb-4"
            @apply="applyFilters"
            @reset="resetFilters"
        >
            <FormField
                label="Cari nama, sekolah, kode registrasi"
                for-id="participant-q"
                class="min-w-0"
            >
                <Input
                    id="participant-q"
                    v-model="search"
                    type="search"
                    :icon="Search"
                    placeholder="Cari peserta..."
                />
            </FormField>
            <FormField label="Status" for-id="participant-status">
                <InputIcon :icon="CircleCheck">
                    <select
                        id="participant-status"
                        v-model="statusFilter"
                        :class="selectClass"
                    >
                        <option value="">Semua status</option>
                        <option
                            v-for="item in statuses"
                            :key="item.value"
                            :value="item.value"
                        >
                            {{ item.label }}
                        </option>
                    </select>
                </InputIcon>
            </FormField>
        </FilterPanel>

        <Panel class="mb-4">
            <div class="card-surface">
                <CardHeader title="Daftar Pendaftar" :icon="Users" />

                <div v-if="applications.data.length" class="space-y-3">
                    <div class="hidden overflow-x-auto rounded-inner border border-border md:block">
                        <table class="w-full border-collapse text-left">
                            <thead>
                                <tr class="border-b border-border text-table-head text-ink-secondary">
                                    <th class="px-3 py-3" scope="col">Peserta</th>
                                    <th class="px-3 py-3" scope="col">Kode Registrasi</th>
                                    <th class="px-3 py-3" scope="col">Asal Sekolah</th>
                                    <th class="px-3 py-3" scope="col">Status</th>
                                    <th class="px-3 py-3 text-right" scope="col">Berkas</th>
                                    <th class="px-3 py-3 text-right" scope="col">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="app in applications.data"
                                    :key="app.id"
                                    class="border-b border-border transition-colors last:border-b-0 hover:bg-surface-soft"
                                >
                                    <td class="px-3 py-3">
                                        <p class="text-table-cell font-semibold text-ink">{{ app.name }}</p>
                                        <p v-if="app.user?.email" class="text-small text-ink-muted">{{ app.user.email }}</p>
                                    </td>
                                    <td class="px-3 py-3 text-table-cell text-ink-secondary">
                                        {{ app.registration_code ?? `Pendaftaran #${app.id}` }}
                                    </td>
                                    <td class="px-3 py-3 text-table-cell text-ink-secondary">
                                        {{ app.school ?? '-' }}
                                    </td>
                                    <td class="px-3 py-3">
                                        <StatusPill :label="app.status_label" :tone="statusTone(app.display_status)" />
                                    </td>
                                    <td class="px-3 py-3 text-right text-table-cell tabular-nums text-ink-secondary">
                                        <Paperclip class="mr-1 inline size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />{{ app.documents.length }}
                                    </td>
                                    <td class="px-3 py-3 text-right">
                                        <Button type="button" variant="secondary" size="sm" @click="detailApp = app">
                                            <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Kelola
                                        </Button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="space-y-2 md:hidden">
                        <div
                            v-for="app in applications.data"
                            :key="`card-${app.id}`"
                            class="item-surface p-4"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="font-semibold text-ink">{{ app.name }}</p>
                                    <p v-if="app.user?.email" class="text-small text-ink-muted">{{ app.user.email }}</p>
                                </div>
                                <StatusPill :label="app.status_label" :tone="statusTone(app.display_status)" />
                            </div>
                            <dl class="mt-3 space-y-1.5 text-body">
                                <div class="flex items-start justify-between gap-3">
                                    <dt class="text-table-head text-ink-muted">Kode registrasi</dt>
                                    <dd class="text-right text-table-cell text-ink">{{ app.registration_code ?? `Pendaftaran #${app.id}` }}</dd>
                                </div>
                                <div class="flex items-start justify-between gap-3">
                                    <dt class="text-table-head text-ink-muted">Asal sekolah</dt>
                                    <dd class="text-right text-table-cell text-ink">{{ app.school ?? '-' }}</dd>
                                </div>
                                <div class="flex items-start justify-between gap-3">
                                    <dt class="text-table-head text-ink-muted">Berkas</dt>
                                    <dd class="text-right text-table-cell tabular-nums text-ink">{{ app.documents.length }}</dd>
                                </div>
                            </dl>
                            <div class="mt-3">
                                <Button type="button" variant="secondary" size="sm" @click="detailApp = app">
                                    <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Kelola Pendaftar
                                </Button>
                            </div>
                        </div>
                    </div>

                    <nav
                        v-if="applications.last_page > 1"
                        class="flex flex-col gap-2 border-t border-border pt-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <span class="text-center text-small text-ink-muted sm:text-left">
                            Menampilkan {{ applications.from }}–{{ applications.to }} dari
                            {{ applications.total }}
                        </span>
                        <div class="flex flex-wrap justify-center gap-1">
                            <template
                                v-for="(link, index) in applications.links"
                                :key="`link-${index}`"
                            >
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    preserve-scroll
                                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-pill border px-3 text-small font-semibold md:min-h-9"
                                    :class="
                                        link.active
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-surface text-ink'
                                    "
                                    v-html="link.label"
                                />
                                <span
                                    v-else
                                    class="inline-flex min-h-11 min-w-11 items-center justify-center px-3 text-small text-ink-muted md:min-h-9"
                                    v-html="link.label"
                                />
                            </template>
                        </div>
                    </nav>
                </div>
                <EmptyState
                    v-else
                    bare
                    :icon="Users"
                    :title="
                        filters.q || filters.status
                            ? 'Tidak ada pendaftar yang cocok dengan filter.'
                            : 'Belum ada pendaftar untuk kegiatan ini.'
                    "
                    :description="
                        filters.q || filters.status
                            ? 'Ubah atau reset filter untuk melihat pendaftar lain.'
                            : 'Pendaftar akan tampil di sini setelah mereka mengirimkan pendaftaran.'
                    "
                />
            </div>
        </Panel>

        <FormModal
            :open="proposalOpen"
            title="Usulan Penetapan ke Pimpinan"
            description="Ajukan peserta terpilih dan cadangan dari halaman ini."
            form-id="proposal-form"
            :processing="proposalBusy"
            submit-label="Ajukan Usulan"
            @update:open="proposalOpen = $event"
        >
            <form id="proposal-form" class="grid gap-3" @submit.prevent="submitProposal">
                <p class="text-small text-ink-muted">
                    {{ selectedIds.length }} terpilih · {{ waitlistedIds.length }}
                    cadangan dipilih dari halaman ini.
                </p>
                <Input v-model="proposalNote" :icon="MessageSquareText" aria-label="Catatan usulan" placeholder="Catatan usulan" />
            </form>
        </FormModal>

        <FormModal
            :open="replaceOpen"
            title="Ganti Peserta dengan Cadangan"
            description="Pilih peserta yang diganti dan cadangan pengganti."
            form-id="replace-form"
            :processing="replaceBusy"
            submit-label="Tetapkan Pengganti"
            :submit-disabled="!withdrawnAppId || !replacementAppId"
            @update:open="replaceOpen = $event"
        >
            <form id="replace-form" class="grid gap-3" @submit.prevent="replaceParticipant">
                <InputIcon :icon="UserMinus">
                    <select
                        v-model="withdrawnAppId"
                        aria-label="Peserta yang diganti"
                        :class="selectClass"
                        required
                    >
                        <option value="">- Pilih peserta yang diganti -</option>
                        <option
                            v-for="item in withdrawableCandidates"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }} ({{ item.status_label }})
                        </option>
                    </select>
                </InputIcon>
                <InputIcon :icon="UserRound">
                    <select
                        v-model="replacementAppId"
                        aria-label="Cadangan pengganti"
                        :class="selectClass"
                        required
                    >
                        <option value="">- Pilih cadangan -</option>
                        <option
                            v-for="item in waitlistedCandidates"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }} ({{ item.status_label }})
                        </option>
                    </select>
                </InputIcon>
                <Input
                    v-model="replaceNote"
                    :icon="MessageSquareText"
                    aria-label="Catatan penggantian (opsional)"
                    placeholder="Catatan penggantian (opsional)"
                />
            </form>
        </FormModal>

        <FormModal
            :open="sessionOpen"
            title="Buat Sesi Kelas"
            description="Tambahkan jadwal sesi baru untuk kegiatan ini."
            form-id="participant-session-form"
            :processing="sessionBusy"
            submit-label="Simpan Sesi"
            @update:open="setSessionOpen"
        >
            <form id="participant-session-form" class="grid gap-3" @submit.prevent="createSession">
                <Input
                    v-model="sessionTitle"
                    :icon="Type"
                    aria-label="Judul sesi"
                    required
                    placeholder="Judul sesi"
                />
                <div class="grid gap-3 sm:grid-cols-2">
                    <Input
                        v-model="sessionStarts"
                        :icon="CalendarDays"
                        aria-label="Waktu mulai sesi"
                        required
                        type="datetime-local"
                    />
                    <Input
                        v-model="sessionEnds"
                        :icon="CalendarDays"
                        aria-label="Waktu selesai sesi"
                        required
                        type="datetime-local"
                    />
                </div>
                <Input
                    v-model="sessionJp"
                    :icon="Timer"
                    aria-label="Total JP"
                    required
                    type="number"
                    min="1"
                    placeholder="Total JP"
                />
            </form>
        </FormModal>

        <FormModal
            :open="assignOpen"
            title="Tugaskan Fasilitator"
            description="Pilih sesi dan fasilitator yang ditugaskan."
            form-id="assign-facilitator-form"
            :processing="assignBusy"
            submit-label="Tugaskan Fasilitator"
            :submit-disabled="!sessions.length || !assignSessionId || !assignFacilitatorId"
            @update:open="assignOpen = $event"
        >
            <form id="assign-facilitator-form" class="grid gap-3" @submit.prevent="assignFacilitator">
                <InputIcon :icon="Layers3">
                    <select v-model="assignSessionId" aria-label="Sesi" :class="selectClass">
                        <option v-for="s in sessions" :key="s.id" :value="s.id">
                            {{ s.title }}
                        </option>
                    </select>
                </InputIcon>
                <InputIcon :icon="UserRound">
                    <select v-model="assignFacilitatorId" aria-label="Fasilitator" :class="selectClass">
                        <option v-for="f in facilitators" :key="f.id" :value="f.id">
                            {{ f.name }}
                        </option>
                    </select>
                </InputIcon>
            </form>
        </FormModal>

        <Modal
            :open="detailApp !== null"
            class="max-w-2xl"
            :title="detailApp ? `Kelola Pendaftar: ${detailApp.name}` : 'Kelola Pendaftar'"
            @update:open="(open) => { if (!open) detailApp = null; }"
        >
            <template v-if="detailApp">
                <div class="flex flex-wrap items-center gap-2">
                    <StatusPill :label="detailApp.status_label" :tone="statusTone(detailApp.display_status)" />
                </div>
                <dl class="mt-3 grid gap-x-4 gap-y-1 text-small sm:grid-cols-2">
                    <div class="flex items-baseline justify-between gap-2">
                        <dt class="text-ink-muted">Kode registrasi</dt>
                        <dd class="text-right text-ink">{{ detailApp.registration_code ?? `Pendaftaran #${detailApp.id}` }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-2">
                        <dt class="text-ink-muted">Asal sekolah</dt>
                        <dd class="text-right text-ink">{{ detailApp.school ?? '-' }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-2">
                        <dt class="text-ink-muted">Jenjang</dt>
                        <dd class="text-right text-ink">{{ detailApp.level ?? '-' }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-2">
                        <dt class="text-ink-muted">Daerah</dt>
                        <dd class="text-right text-ink">{{ detailApp.region ?? '-' }}</dd>
                    </div>
                </dl>

                <p
                    v-if="detailApp.revision_note"
                    class="mt-3 flex items-start gap-1.5 rounded-input bg-tag-amber-bg px-2.5 py-1.5 text-small text-tag-amber-text"
                >
                    <TriangleAlert class="mt-0.5 size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                    <span class="min-w-0 break-words">Catatan revisi: {{ detailApp.revision_note }}</span>
                </p>

                <div v-if="detailApp.can.select" class="mt-3 flex flex-wrap gap-1.5">
                    <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-pill border border-border bg-surface px-3 text-small font-medium text-ink-secondary">
                        <Checkbox
                            :model-value="selectedIds.includes(detailApp.id)"
                            aria-label="Usul Terpilih"
                            @update:model-value="toggleId(selectedIds, detailApp.id)"
                        />
                        Usul Terpilih
                    </label>
                    <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-pill border border-border bg-surface px-3 text-small font-medium text-ink-secondary">
                        <Checkbox
                            :model-value="waitlistedIds.includes(detailApp.id)"
                            aria-label="Usul Cadangan"
                            @update:model-value="toggleId(waitlistedIds, detailApp.id)"
                        />
                        Usul Cadangan
                    </label>
                </div>

                <div class="mt-4 grid gap-3 border-t border-border pt-4">
                    <div>
                        <p class="flex items-center gap-1.5 text-table-head text-ink-secondary">
                            <Paperclip class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                            Berkas Persyaratan
                        </p>
                        <div v-if="detailApp.documents.length" class="mt-2 space-y-2">
                            <div
                                v-for="doc in detailApp.documents"
                                :key="doc.id"
                                class="rounded-input border border-border bg-surface-soft p-3"
                            >
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                    <div class="min-w-0 text-body">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="flex min-w-0 items-start gap-1.5 font-semibold text-ink">
                                                <FileText class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                                <span class="break-words">{{ doc.type }}</span>
                                            </span>
                                            <StatusPill :label="doc.status" :tone="statusTone(doc.status)" />
                                        </div>
                                        <p v-if="doc.review_note" class="mt-1 flex items-start gap-1.5 text-small text-ink-muted">
                                            <MessageSquareText class="mt-0.5 size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                            <span class="min-w-0 break-words">Catatan: {{ doc.review_note }}</span>
                                        </p>
                                    </div>
                                    <div class="flex flex-wrap gap-1.5">
                                        <a :href="doc.download_url" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">
                                            <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Unduh
                                        </a>
                                        <template v-if="detailApp.can.review">
                                            <Button type="button" size="sm" :disabled="stateFor(detailApp.id).busy" @click="review(detailApp, 'valid', doc.id)">
                                                <Check class="size-4" stroke-width="1.75" aria-hidden="true" />
                                                Valid
                                            </Button>
                                            <Button type="button" variant="secondary" size="sm" class="border-warning/40 text-warning" :disabled="stateFor(detailApp.id).busy" @click="review(detailApp, 'needs_revision', doc.id)">
                                                <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                                Revisi
                                            </Button>
                                            <Button type="button" variant="destructive" size="sm" :disabled="stateFor(detailApp.id).busy" @click="review(detailApp, 'rejected', doc.id)">
                                                <X class="size-4" stroke-width="1.75" aria-hidden="true" />
                                                Tolak
                                            </Button>
                                        </template>
                                    </div>
                                </div>
                                <Input
                                    v-if="detailApp.can.review"
                                    v-model="stateFor(detailApp.id).docNote[doc.id]"
                                    type="text"
                                    :icon="MessageSquareText"
                                    placeholder="Catatan verifikasi berkas (wajib untuk revisi/tolak)"
                                    class="mt-2"
                                />
                            </div>
                        </div>
                        <p v-else class="mt-1 text-small text-ink-muted">
                            Belum ada berkas persyaratan yang diunggah.
                        </p>
                    </div>

                    <div v-if="detailApp.can.review || detailApp.can.select || detailApp.can.manage" class="grid gap-2">
                        <Input
                            v-model="stateFor(detailApp.id).note"
                            type="text"
                            :icon="MessageSquareText"
                            placeholder="Catatan untuk aksi (wajib untuk revisi/tolak usulan)"
                        />
                        <div v-if="detailApp.can.review" class="grid gap-2 sm:flex sm:flex-wrap">
                            <Button type="button" size="sm" :disabled="stateFor(detailApp.id).busy" @click="review(detailApp, 'valid')">
                                <Check class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Verifikasi Semua Valid
                            </Button>
                            <Button type="button" variant="secondary" size="sm" class="border-warning/40 text-warning" :disabled="stateFor(detailApp.id).busy" @click="review(detailApp, 'needs_revision')">
                                <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Minta Revisi
                            </Button>
                            <Button type="button" variant="destructive" size="sm" :disabled="stateFor(detailApp.id).busy" @click="review(detailApp, 'rejected')">
                                <X class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Tolak Pendaftaran
                            </Button>
                        </div>
                        <div v-if="detailApp.can.select" class="grid gap-2 sm:flex sm:flex-wrap">
                            <Button type="button" variant="secondary" size="sm" :disabled="stateFor(detailApp.id).busy" @click="setSelection(detailApp, 'selected')">
                                <UserCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Tetapkan Terpilih
                            </Button>
                            <Button type="button" variant="secondary" size="sm" :disabled="stateFor(detailApp.id).busy" @click="setSelection(detailApp, 'waitlisted')">
                                <Users class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Jadikan Cadangan
                            </Button>
                            <Button type="button" variant="secondary" size="sm" :disabled="stateFor(detailApp.id).busy" @click="setSelection(detailApp, 'confirmed')">
                                <BadgeCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Konfirmasi Hadir
                            </Button>
                        </div>
                        <div v-if="detailApp.can.manage" class="grid gap-2 sm:flex sm:items-center">
                            <div class="min-w-0 sm:flex-1">
                                <Input
                                    v-model="stateFor(detailApp.id).reason"
                                    type="text"
                                    :icon="MessageSquareText"
                                    placeholder="Alasan peserta mundur"
                                />
                            </div>
                            <Button type="button" variant="destructive" size="sm" :disabled="stateFor(detailApp.id).busy" @click="managerWithdraw(detailApp)">
                                <UserMinus class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Tandai Mundur
                            </Button>
                        </div>
                    </div>

                    <div v-if="sessions.length && detailApp.status === 'confirmed'" class="grid gap-2 sm:flex sm:items-center">
                        <InputIcon :icon="Layers3" class="min-w-0 sm:max-w-xs sm:flex-1">
                            <select
                                v-model="enrollSessionByApp[detailApp.id]"
                                :class="[selectClass, 'min-w-0']"
                            >
                                <option v-for="s in sessions" :key="s.id" :value="s.id">
                                    {{ s.title }}
                                </option>
                            </select>
                        </InputIcon>
                        <Button type="button" variant="secondary" size="sm" class="text-primary" @click="enroll(detailApp.id)">
                            <UserPlus class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Masukkan ke Sesi
                        </Button>
                    </div>
                </div>
            </template>
        </Modal>

        <Panel v-if="sessions.length" class="mt-4">
            <div class="card-surface">
                <CardHeader title="Daftar Sesi Kelas" :icon="CalendarDays" />
                <DataTable
                    :columns="sessionColumns"
                    :rows="sessionRows"
                    :searchable="false"
                    empty-title="Belum ada sesi kelas"
                    empty-description="Jadwal sesi akan tampil di sini setelah sesi dibuat."
                />
            </div>
        </Panel>


        <Panel v-if="histories.length" class="mt-4">
            <div class="card-surface">
                <CardHeader title="Riwayat Status Peserta" :icon="History" />
                <DataTable
                    :columns="historyColumns"
                    :rows="historyRows"
                    :searchable="false"
                    empty-title="Belum ada riwayat status"
                    empty-description="Perubahan status peserta akan tercatat di sini."
                />
            </div>
        </Panel>

    </div>
</template>
