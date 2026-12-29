<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    BadgeCheck,
    Banknote,
    Check,
    Clock,
    Download,
    FileSpreadsheet,
    FileText,
    Hash,
    History,
    IdCard,
    Landmark,
    Layers3,
    ListChecks,
    Lock,
    LockOpen,
    MessageSquareText,
    Paperclip,
    Pencil,
    Percent,
    PiggyBank,
    Plus,
    ReceiptText,
    Save,
    Type,
    Upload,
    UserRound,
    Users,
    UsersRound,
    WalletCards,
    X,
} from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, { type DataTableColumn } from '@/components/DataTable.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { alertAction, confirmAction } from '@/lib/confirm';
import { formatRupiah } from '@/lib/status';
import { useActivityBack } from '@/lib/back';
import { dateKey } from '@/lib/date';

const activityBack = useActivityBack();

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

type FinancePart =
    | 'ringkasan'
    | 'rab'
    | 'anggaran'
    | 'komitmen'
    | 'penerima'
    | 'dokumen'
    | 'klaim'
    | 'kehadiran';

const p = withDefaults(
    defineProps<{
        activity: any;
        budget: any[];
        claims?: any[];
        commitments?: any[];
        attendees?: any[];
        claimWindow?: { opens_at: string | null; closes_at: string | null };
        estimate: any;
        selectedCount: number;
        profiles: any[];
        participantDocuments?: any[];
        proposals: any[];
        budgetSummary: any;
        canManageFoundation: boolean;
        isReadOnly?: boolean;
        taxStatuses?: { value: string; label: string }[];
        rabItems?: any[];
        rabTotal?: number;
        /** Panel yang ditampilkan; kosong berarti semua. */
        parts?: FinancePart[];
        embedded?: boolean;
    }>(),
    {
        claims: () => [],
        commitments: () => [],
        attendees: () => [],
        participantDocuments: () => [],
        claimWindow: () => ({ opens_at: null, closes_at: null }),
        isReadOnly: false,
        taxStatuses: () => [],
        rabItems: () => [],
        rabTotal: 0,
    },
);
const showPart = (part: FinancePart) => p.parts?.includes(part) ?? true;
const embeddedTitle = computed(() => {
    if (!p.parts) return 'Keuangan';
    return showPart('rab') ? 'RAB & Pagu' : 'Penerima & Berkas';
});
const code = ref(''),
    desc = ref(''),
    ceiling = ref(0),
    component = ref('umum');
const componentLabels: Record<string, string> = {
    umum: 'Umum',
    uang_harian: 'Uang Harian',
    transport: 'Transport',
    honor_fasilitator: 'Honor Fasilitator',
    akomodasi: 'Akomodasi',
};
const showWarning = (title: string, errors: Record<string, string>) =>
    void alertAction(
        Object.values(errors)
            .join('\n')
            .replace(
                /\b(uang_harian|honor_fasilitator)\b/g,
                (m: string) => componentLabels[m] ?? m,
            ),
        title,
    );
const budgetOpen = ref(false);
const budgetBusy = ref(false);
const resetBudget = () => {
    code.value = '';
    desc.value = '';
    ceiling.value = 0;
    component.value = 'umum';
};
const openBudget = () => {
    resetBudget();
    budgetOpen.value = true;
};
const setBudgetOpen = (open: boolean) => {
    budgetOpen.value = open;
    if (!open) resetBudget();
};
const save = () => {
    budgetBusy.value = true;
    router.post(
        `/kegiatan/${p.activity.id}/keuangan/pagu`,
        {
            account_code: code.value,
            description: desc.value,
            ceiling: ceiling.value,
            component_type: component.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                resetBudget();
                budgetOpen.value = false;
            },
            onFinish: () => (budgetBusy.value = false),
        },
    );
};
const check = (id: number) =>
    router.post(
        `/kegiatan/${p.activity.id}/keuangan/usulan/${id}/cek-komitmen`,
        {},
        {
            preserveScroll: true,
            onError: (errors) => showWarning('Komitmen belum dapat dibuat', errors),
        },
    );
const verify = (id: number, status: string) =>
    router.patch(
        `/kegiatan/${p.activity.id}/keuangan/penerima/${id}/verifikasi`,
        { status },
    );
const participantDocumentNotes = ref<Record<number, string>>({});
const verifyParticipantDocument = (document: any, status: string) =>
    router.patch(
        `/kegiatan/${p.activity.id}/keuangan/dokumen/${document.id}/verifikasi`,
        {
            status,
            note:
                status === 'needs_revision'
                    ? participantDocumentNotes.value[document.id] ?? ''
                    : null,
        },
        { preserveScroll: true },
    );
const recipientForms = ref<
    Record<
        number,
        {
            recipient_type: string;
            recipient_tax_status: string;
            bank_name: string;
            account_number: string;
            account_holder: string;
            npwp: string;
        }
    >
>({});
const recipientForm = (id: number) =>
    (recipientForms.value[id] ??= {
        recipient_type: 'peserta',
        recipient_tax_status: '',
        bank_name: '',
        account_number: '',
        account_holder: '',
        npwp: '',
    });
const recipientOpen = ref(false);
const recipientBusy = ref(false);
const recipientTarget = ref<any>(null);
const openRecipient = (profile: any) => {
    recipientForm(profile.user_id);
    recipientTarget.value = profile;
    recipientOpen.value = true;
};
const setRecipientOpen = (open: boolean) => {
    recipientOpen.value = open;
    if (!open) recipientTarget.value = null;
};
const submitRecipient = () => {
    const target = recipientTarget.value;
    if (!target) return;
    recipientBusy.value = true;
    router.post(
        `/kegiatan/${p.activity.id}/keuangan/penerima/${target.user_id}`,
        recipientForm(target.user_id),
        {
            preserveScroll: true,
            onSuccess: () => {
                recipientOpen.value = false;
                recipientTarget.value = null;
            },
            onFinish: () => (recipientBusy.value = false),
        },
    );
};
const validating = ref(false);
const validateBudget = async () => {
    const ok = await confirmAction({
        title: 'Validasi pagu kegiatan ini?',
        description: `Total pagu ${formatRupiah(p.budgetSummary.ceiling)}, total RAB ${formatRupiah(p.rabTotal)}. Setelah tervalidasi, kegiatan draf yang datanya lengkap otomatis diajukan ke Pimpinan.`,
        confirmLabel: 'Validasi Pagu',
    });

    if (!ok) return;

    validating.value = true;
    router.post(
        `/kegiatan/${p.activity.id}/validasi-anggaran`,
        {},
        {
            preserveScroll: true,
            onError: (errors) => showWarning('Pagu belum dapat divalidasi', errors),
            onFinish: () => (validating.value = false),
        },
    );
};
const nominativeHref = computed(
    () => `/kegiatan/${p.activity.id}/keuangan/nominatif`,
);

const claimNotes = ref<Record<number, string>>({});
const claimBudgets = ref<Record<number, string>>({});
const revealReasons = ref<Record<number, string>>({});
const revealed = ref<
    Record<
        number,
        {
            account_number: string | null;
            npwp: string | null;
            account_holder: string;
        }
    >
>({});
const revealErrors = ref<Record<number, string>>({});

const transition = (claim: any, status: string) => {
    const note = claimNotes.value[claim.id]?.trim();
    if (status === 'returned' && !note) return;
    const payload: any = { status };
    if (note) payload.note = note;
    if (claimBudgets.value[claim.id])
        payload.budget_line_id = Number(claimBudgets.value[claim.id]);
    router.patch(
        `/kegiatan/${p.activity.id}/keuangan/klaim/${claim.id}`,
        payload,
        { preserveScroll: true },
    );
};

const claimPaymentRefs = ref<Record<number, string>>({});
const claimPaymentFiles = ref<Record<number, File | null>>({});
const claimProofBusy = ref<Record<number, boolean>>({});
const pickClaimPaymentFile = (claimId: number, event: Event) => {
    claimPaymentFiles.value[claimId] =
        (event.target as HTMLInputElement).files?.[0] ?? null;
};
const uploadClaimPaymentProof = (claim: any) => {
    if (claimProofBusy.value[claim.id]) return;
    const reference = claimPaymentRefs.value[claim.id]?.trim() ?? '';
    const file = claimPaymentFiles.value[claim.id] ?? null;
    if (!reference && !file) return;
    const form = new FormData();
    if (reference) form.append('payment_reference', reference);
    if (file) form.append('payment_proof', file);
    claimProofBusy.value[claim.id] = true;
    router.post(
        `/kegiatan/${p.activity.id}/keuangan/klaim/${claim.id}/bukti-bayar`,
        form,
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                claimPaymentRefs.value[claim.id] = '';
                claimPaymentFiles.value[claim.id] = null;
            },
            onFinish: () => (claimProofBusy.value[claim.id] = false),
        },
    );
};

const receiptVerifyOpen = ref(false);
const receiptVerifyBusy = ref(false);
const receiptVerifyTarget = ref<{ claimId: number; receiptId: number } | null>(
    null,
);
const receiptVerifyStatus = ref<'valid' | 'kurang_bukti' | 'ditolak'>('valid');
const receiptVerifyNote = ref('');
const receiptStatusLabel: Record<string, string> = {
    pending: 'Menunggu Verifikasi',
    valid: 'Valid',
    kurang_bukti: 'Kurang Bukti',
    ditolak: 'Ditolak',
};
const openReceiptVerify = (claim: any, receipt: any) => {
    receiptVerifyTarget.value = { claimId: claim.id, receiptId: receipt.id };
    receiptVerifyStatus.value =
        receipt.verification_status && receipt.verification_status !== 'pending'
            ? receipt.verification_status
            : 'valid';
    receiptVerifyNote.value = receipt.verification_note ?? '';
    receiptVerifyOpen.value = true;
};
const setReceiptVerifyOpen = (open: boolean) => {
    receiptVerifyOpen.value = open;
    if (!open) {
        receiptVerifyTarget.value = null;
        receiptVerifyNote.value = '';
    }
};
const submitReceiptVerify = () => {
    const target = receiptVerifyTarget.value;
    if (!target || receiptVerifyBusy.value) return;
    receiptVerifyBusy.value = true;
    router.patch(
        `/kegiatan/${p.activity.id}/keuangan/klaim/${target.claimId}/bukti/${target.receiptId}/verifikasi`,
        {
            status: receiptVerifyStatus.value,
            note: receiptVerifyNote.value.trim() || null,
        },
        {
            preserveScroll: true,
            onSuccess: () => setReceiptVerifyOpen(false),
            onFinish: () => (receiptVerifyBusy.value = false),
        },
    );
};

const reveal = async (profile: any) => {
    revealErrors.value[profile.id] = '';
    const reason = revealReasons.value[profile.id]?.trim() ?? '';
    const qs = reason ? `?reason=${encodeURIComponent(reason)}` : '';
    const res = await fetch(
        `/kegiatan/${p.activity.id}/keuangan/penerima/${profile.id}/buka${qs}`,
        {
            headers: { Accept: 'application/json' },
        },
    );
    if (!res.ok) {
        revealErrors.value[profile.id] = 'Gagal membuka data terdekripsi.';
        return;
    }
    revealed.value[profile.id] = await res.json();
};

const lockBudget = (budgetId: number) =>
    router.post(
        `/kegiatan/${p.activity.id}/keuangan/pagu/${budgetId}/kunci`,
        {},
        { preserveScroll: true },
    );

const claimStatusLabel: Record<string, string> = {
    draft: 'Draft',
    verified: 'Terverifikasi',
    paid: 'Dibayar',
    returned: 'Dikembalikan',
};
const nextStatus: Record<string, string> = {
    draft: 'verified',
    returned: 'verified',
    verified: 'paid',
};
const nextActionLabel: Record<string, string> = {
    verified: 'Verifikasi',
    paid: 'Tandai Dibayar',
};
const formatTime = (value: string | null) => {
    if (!value) return '-';
    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Asia/Jakarta',
    }).format(new Date(value));
};

const recipientTypeLabels: Record<string, string> = {
    peserta: 'Peserta',
    fasilitator: 'Fasilitator',
    panitia: 'Panitia',
};

const profileDoc = ref<any | null>(null);
const claimDoc = ref<any | null>(null);

const rabColumns: DataTableColumn[] = [
    { key: 'description', label: 'Uraian' },
    { key: 'volume', label: 'Volume', align: 'right' },
    { key: 'unit_price', label: 'Harga Satuan', align: 'right' },
    { key: 'total', label: 'Total', align: 'right' },
];
const budgetColumns: DataTableColumn[] = [
    { key: 'account_code', label: 'Akun' },
    { key: 'component_type', label: 'Komponen' },
    { key: 'ceiling', label: 'Pagu', align: 'right' },
    { key: 'committed', label: 'Komitmen', align: 'right' },
    { key: 'realized', label: 'Realisasi', align: 'right' },
    { key: 'remaining', label: 'Sisa', align: 'right' },
    { key: 'actions', label: 'Aksi', align: 'right', sortable: false },
];
const proposalColumns: DataTableColumn[] = [
    { key: 'id', label: 'Usulan' },
    { key: 'status', label: 'Status' },
    { key: 'commitment_status', label: 'Komitmen' },
    { key: 'actions', label: 'Aksi', align: 'right', sortable: false },
];
const profileColumns: DataTableColumn[] = [
    { key: 'name', label: 'Penerima' },
    { key: 'account_number_masked', label: 'Rekening' },
    { key: 'npwp_masked', label: 'NPWP' },
    { key: 'verification_status', label: 'Status' },
    { key: 'actions', label: 'Aksi', align: 'right', sortable: false },
];
const claimColumns: DataTableColumn[] = [
    { key: 'claimant_name', label: 'Pengaju' },
    { key: 'gross_amount', label: 'Bruto', align: 'right' },
    { key: 'tax_amount', label: 'Pajak', align: 'right' },
    { key: 'net_amount', label: 'Neto', align: 'right' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Aksi', align: 'right', sortable: false },
];
const commitmentColumns: DataTableColumn[] = [
    { key: 'account_code', label: 'Akun' },
    { key: 'note', label: 'Catatan' },
    { key: 'amount', label: 'Nilai', align: 'right' },
    { key: 'created_at', label: 'Tanggal' },
];
const attendeeColumns: DataTableColumn[] = [
    { key: 'session_title', label: 'Sesi' },
    { key: 'user_name', label: 'Nama' },
    { key: 'attendee_type', label: 'Tipe' },
    { key: 'status', label: 'Status' },
    { key: 'note', label: 'Catatan' },
];
</script>

<template>
    <Head v-if="!embedded" title="Keuangan Kegiatan" />
    <div>
        <PageHeader
            :compact="embedded"
            :back-href="
                embedded ? undefined : activityBack(activity.id, 'keuangan')
            "
            :title="embedded ? embeddedTitle : `Keuangan — ${activity.title}`"
            description="Fondasi pagu, cek komitmen, verifikasi data penerima, dan alur klaim."
            :icon="WalletCards"
        >
            <StatusPill
                :label="
                    activity.budget_validated_at
                        ? 'Pagu Tervalidasi'
                        : 'Pagu Belum Divalidasi'
                "
                :tone="activity.budget_validated_at ? 'green' : 'amber'"
            />
            <Button
                v-if="canManageFoundation && showPart('anggaran')"
                type="button"
                size="sm"
                @click="openBudget"
            >
                <Plus class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                Tambah Akun Anggaran
            </Button>
            <Button
                v-if="
                    canManageFoundation &&
                    showPart('anggaran') &&
                    !activity.budget_validated_at
                "
                type="button"
                size="sm"
                :disabled="validating"
                @click="validateBudget"
            >
                <BadgeCheck
                    class="size-3.5"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Validasi Pagu
            </Button>
            <Link
                v-if="!parts"
                :href="nominativeHref"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <FileSpreadsheet
                    class="size-3.5"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Daftar Nominatif
            </Link>
            <a
                v-if="!parts"
                :href="`/kegiatan/${activity.id}/keuangan/spj/bundel`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <FileText
                    class="size-3.5"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Bundel SPJ
            </a>
        </PageHeader>

        <Panel v-if="isReadOnly" class="mt-3">
            <div class="card-surface border border-warning/40 bg-tag-amber-bg">
                <p
                    class="text-body flex items-center gap-1.5 font-semibold text-ink"
                >
                    <Lock
                        class="size-4 text-ink-muted"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Mode baca saja
                </p>
                <p class="text-small mt-1 text-ink-secondary">
                    Posisi Admin BGTK, PJ, dan Ketua hanya dapat memantau data
                    keuangan tanpa mengubah pagu, klaim, atau transisi tahap.
                    Pengelolaan keuangan dilakukan oleh Panitia Keuangan.
                </p>
            </div>
        </Panel>

        <section
            v-if="showPart('ringkasan')"
            class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"
        >
            <StatCard
                label="Pagu"
                :value="formatRupiah(budgetSummary.ceiling)"
                :icon="WalletCards"
                compact
            />
            <StatCard
                label="Komitmen"
                :value="formatRupiah(budgetSummary.committed)"
                :icon="Landmark"
                compact
            />
            <StatCard
                label="Realisasi"
                :value="formatRupiah(budgetSummary.realized)"
                :icon="Banknote"
                compact
            />
            <StatCard
                label="Sisa"
                :value="formatRupiah(budgetSummary.remaining)"
                :icon="PiggyBank"
                compact
            />
        </section>

        <Panel v-if="showPart('klaim')" class="mt-4">
            <div
                class="card-surface flex flex-wrap items-center justify-between gap-2"
            >
                <div>
                    <p
                        class="text-small flex items-center gap-1.5 font-semibold text-ink-secondary"
                    >
                        <Clock
                            class="size-3.5 text-ink-muted"
                            stroke-width="1.75"
                            aria-hidden="true"
                        />
                        Jendela pengajuan klaim
                    </p>
                    <p class="text-body text-ink">
                        {{
                            claimWindow.opens_at
                                ? formatTime(claimWindow.opens_at)
                                : 'Dibuka'
                        }}
                        s.d.
                        {{
                            claimWindow.closes_at
                                ? formatTime(claimWindow.closes_at)
                                : 'tanpa batas'
                        }}
                    </p>
                </div>
                <p class="text-small text-ink-muted">
                    Atur jendela klaim dari form kegiatan (Admin BGTK).
                </p>
            </div>
        </Panel>

        <FormModal
            :open="budgetOpen"
            title="Tambah Akun Anggaran"
            description="Tentukan kode, nama, komponen, dan pagu akun anggaran."
            form-id="budget-form"
            size="lg"
            :processing="budgetBusy"
            submit-label="Simpan akun"
            @update:open="setBudgetOpen"
        >
            <form
                id="budget-form"
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="save"
            >
                <FormField label="Kode akun" for-id="budget-code">
                    <Input
                        id="budget-code"
                        v-model="code"
                        required
                        placeholder="Kode akun"
                        :icon="Hash"
                    />
                </FormField>
                <FormField label="Nama akun" for-id="budget-desc">
                    <Input
                        id="budget-desc"
                        v-model="desc"
                        required
                        placeholder="Nama akun"
                        :icon="Type"
                    />
                </FormField>
                <FormField label="Komponen" for-id="budget-component">
                    <InputIcon :icon="Layers3">
                        <select
                            id="budget-component"
                            v-model="component"
                            :class="selectClass"
                        >
                            <option value="umum">Umum</option>
                            <option value="uang_harian">Uang Harian</option>
                            <option value="transport">Transport</option>
                            <option value="honor_fasilitator">
                                Honor Fasilitator
                            </option>
                            <option value="akomodasi">Akomodasi</option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField label="Pagu" for-id="budget-ceiling">
                    <Input
                        id="budget-ceiling"
                        v-model="ceiling"
                        required
                        type="number"
                        min="0"
                        placeholder="Pagu"
                        :icon="Banknote"
                    />
                </FormField>
            </form>
        </FormModal>

        <Panel v-if="showPart('rab')" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="RAB dari Ketua panitia"
                    subtitle="Cocokkan rincian ini dengan pagu dan akun sebelum menekan Validasi Pagu."
                    :icon="ReceiptText"
                />
                <DataTable
                    :columns="rabColumns"
                    :rows="rabItems"
                    search-placeholder="Cari rincian RAB..."
                    empty-title="Belum ada rincian RAB"
                    empty-description="Rincian RAB yang disusun Ketua panitia akan tampil di sini."
                >
                    <template #cell-description="{ row }">
                        <p class="font-semibold text-ink">
                            {{ row.description }}
                        </p>
                        <p v-if="row.notes" class="text-small text-ink-muted">
                            {{ row.notes }}
                        </p>
                    </template>
                    <template #cell-volume="{ row }">
                        {{ Number(row.volume) }} {{ row.unit ?? '' }}
                    </template>
                    <template #cell-unit_price="{ row }">
                        {{ formatRupiah(Number(row.unit_price)) }}
                    </template>
                    <template #cell-total="{ row }">
                        <strong class="text-ink">{{
                            formatRupiah(Number(row.total))
                        }}</strong>
                    </template>
                </DataTable>
                <p
                    v-if="rabItems.length"
                    class="text-body mt-3 font-semibold text-ink"
                >
                    Total RAB {{ formatRupiah(rabTotal) }}
                    <span
                        :class="
                            rabTotal > Number(budgetSummary.ceiling)
                                ? 'text-danger'
                                : 'text-ink-secondary'
                        "
                    >
                        dari pagu {{ formatRupiah(budgetSummary.ceiling) }}
                    </span>
                </p>
            </div>
        </Panel>

        <Panel v-if="showPart('anggaran')" class="mt-4">
            <div class="card-surface">
                <CardHeader title="Ringkasan akun" :icon="Landmark" />
                <DataTable
                    :columns="budgetColumns"
                    :rows="budget"
                    search-placeholder="Cari kode akun..."
                    empty-title="Belum ada akun"
                    empty-description="Akun anggaran yang ditambahkan akan tampil di sini."
                >
                    <template #cell-account_code="{ row }">
                        <p class="font-semibold text-ink">
                            {{ row.account_code }} — {{ row.description }}
                        </p>
                    </template>
                    <template #cell-component_type="{ row }">
                        <StatusPill
                            :status="String(row.component_type ?? 'umum')"
                        />
                    </template>
                    <template #cell-ceiling="{ row }">
                        {{ formatRupiah(Number(row.ceiling ?? 0)) }}
                    </template>
                    <template #cell-committed="{ row }">
                        {{ formatRupiah(Number(row.committed ?? 0)) }}
                    </template>
                    <template #cell-realized="{ row }">
                        {{ formatRupiah(Number(row.realized ?? 0)) }}
                    </template>
                    <template #cell-remaining="{ row }">
                        {{ formatRupiah(Number(row.remaining ?? 0)) }}
                    </template>
                    <template #cell-actions="{ row }">
                        <div
                            class="flex flex-wrap items-center justify-end gap-2"
                        >
                            <StatusPill
                                v-if="row.locked"
                                label="Terkunci"
                                tone="slate"
                            />
                            <Button
                                v-if="canManageFoundation && !row.locked"
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="lockBudget(Number(row.id))"
                            >
                                <Lock
                                    class="size-3.5"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Kunci pagu
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>

        <Panel v-if="showPart('komitmen')" class="mt-4">
            <div class="card-surface">
                <CardHeader title="Cek Komitmen Penetapan" :icon="ListChecks" />
                <p class="text-body text-ink-secondary">
                    Estimasi {{ formatRupiah(estimate.total) }} untuk
                    {{ selectedCount }} peserta.
                </p>
                <DataTable
                    :columns="proposalColumns"
                    :rows="proposals"
                    search-placeholder="Cari usulan..."
                    empty-title="Belum ada usulan"
                    empty-description="Usulan penetapan peserta akan tampil di sini."
                >
                    <template #cell-id="{ row }">
                        <span class="font-semibold text-ink"
                            >#{{ row.id }}</span
                        >
                    </template>
                    <template #cell-status="{ row }">
                        <StatusPill :status="String(row.status ?? '')" />
                    </template>
                    <template #cell-commitment_status="{ row }">
                        <StatusPill
                            :status="String(row.commitment_status ?? '')"
                        />
                    </template>
                    <template #cell-actions="{ row }">
                        <div
                            class="flex flex-wrap items-center justify-end gap-2"
                        >
                            <Button
                                v-if="
                                    canManageFoundation &&
                                    row.commitment_status === 'pending'
                                "
                                type="button"
                                size="sm"
                                @click="check(Number(row.id))"
                            >
                                <Save
                                    class="size-3.5"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Catat Komitmen
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>

        <Panel v-if="showPart('penerima')" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="Data Penerima"
                    subtitle="Lengkapi data rekening dan NPWP penerima. Nomor rekening disimpan terenkripsi dan hanya ditampilkan tersamar."
                    :icon="Users"
                />
                <DataTable
                    :columns="profileColumns"
                    :rows="profiles"
                    search-placeholder="Cari nama penerima..."
                    empty-title="Belum ada data penerima"
                    empty-description="Data penerima kegiatan akan tampil di sini."
                >
                    <template #cell-name="{ row }">
                        <p class="font-semibold text-ink">{{ row.name }}</p>
                        <p class="text-small text-ink-muted">
                            {{
                                recipientTypeLabels[
                                    String(row.recipient_type ?? '')
                                ] ?? '—'
                            }}
                        </p>
                    </template>
                    <template #cell-account_number_masked="{ row }">
                        <span class="tabular-nums">{{
                            row.account_number_masked || 'Belum lengkap'
                        }}</span>
                    </template>
                    <template #cell-verification_status="{ row }">
                        <StatusPill
                            :status="String(row.verification_status ?? '')"
                        />
                    </template>
                    <template #cell-actions="{ row }">
                        <div
                            class="flex flex-wrap items-center justify-end gap-2"
                        >
                            <Button
                                v-if="canManageFoundation"
                                type="button"
                                variant="secondary"
                                size="sm"
                                class="text-primary"
                                @click="openRecipient(row)"
                            >
                                <Pencil
                                    class="size-3.5"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Ubah data
                            </Button>
                            <Button
                                v-if="canManageFoundation"
                                type="button"
                                variant="secondary"
                                size="sm"
                                class="text-primary"
                                @click="verify(Number(row.id), 'valid')"
                            >
                                <Check
                                    class="size-3.5"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Validkan
                            </Button>
                            <Button
                                v-if="canManageFoundation"
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="profileDoc = row"
                            >
                                <LockOpen
                                    class="size-3.5"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Buka data
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>

        <Panel v-if="showPart('dokumen')" id="verifikasi-spj" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="Verifikasi dokumen peserta"
                    subtitle="Periksa berkas yang tersimpan pada pendaftaran kegiatan ini."
                    :icon="FileText"
                />
                <ul v-if="participantDocuments.length" class="divide-y divide-border">
                    <li
                        v-for="document in participantDocuments"
                        :key="document.id"
                        class="grid gap-3 py-3 md:grid-cols-[minmax(0,1fr)_auto] md:items-center"
                    >
                        <div class="min-w-0">
                            <p class="break-words font-semibold text-ink">
                                {{ document.participant_name }} · {{ document.type }}
                            </p>
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <StatusPill :status="String(document.verification_status ?? document.status ?? 'pending')" />
                                <a
                                    :href="`/pendaftaran/${document.application_id}/dokumen/${document.id}`"
                                    class="text-small font-medium text-primary underline underline-offset-2 focus-visible:outline-2 focus-visible:outline-offset-2"
                                >
                                    Buka dokumen
                                </a>
                            </div>
                            <p v-if="document.review_note" class="text-small mt-1 text-ink-secondary">
                                Catatan: {{ document.review_note }}
                            </p>
                            <label v-if="canManageFoundation" :for="`finance-doc-note-${document.id}`" class="mt-2 block text-small text-ink-secondary">
                                Catatan revisi
                            </label>
                            <textarea
                                v-if="canManageFoundation"
                                :id="`finance-doc-note-${document.id}`"
                                v-model="participantDocumentNotes[document.id]"
                                rows="2"
                                maxlength="1000"
                                class="mt-1 min-h-20 w-full rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink outline-none focus-visible:border-primary md:max-w-xl"
                                placeholder="Jelaskan berkas yang perlu diperbaiki"
                            />
                        </div>
                        <div v-if="canManageFoundation" class="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="verifyParticipantDocument(document, 'valid')"
                            >
                                <Check class="size-3.5" aria-hidden="true" />
                                Valid
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                :disabled="!(participantDocumentNotes[document.id]?.trim())"
                                @click="verifyParticipantDocument(document, 'needs_revision')"
                            >
                                <Pencil class="size-3.5" aria-hidden="true" />
                                Minta revisi
                            </Button>
                        </div>
                    </li>
                </ul>
                <p v-else class="py-3 text-body text-ink-secondary">
                    Belum ada dokumen peserta pada pendaftaran kegiatan ini.
                </p>
            </div>
        </Panel>

        <Panel v-if="showPart('klaim')" id="klaim" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="Klaim Transport"
                    :subtitle="`${p.claims.length} klaim`"
                    :icon="Banknote"
                >
                    <template #actions>
                        <a
                            :href="`/kegiatan/${activity.id}/keuangan/export`"
                            :class="
                                buttonVariants({
                                    variant: 'secondary',
                                    size: 'sm',
                                })
                            "
                        >
                            <Download
                                class="size-3.5"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Export CSV
                        </a>
                    </template>
                </CardHeader>
                <DataTable
                    :columns="claimColumns"
                    :rows="p.claims"
                    search-placeholder="Cari pengaju..."
                    empty-title="Belum ada klaim"
                    empty-description="Klaim yang diajukan peserta akan tampil di sini."
                >
                    <template #cell-claimant_name="{ row }">
                        <span class="font-semibold text-ink">{{
                            row.claimant_name ?? row.user_id
                        }}</span>
                    </template>
                    <template #cell-gross_amount="{ row }">
                        {{
                            formatRupiah(Number(row.gross_amount ?? row.amount))
                        }}
                    </template>
                    <template #cell-tax_amount="{ row }">
                        {{ formatRupiah(Number(row.tax_amount ?? 0)) }}
                    </template>
                    <template #cell-net_amount="{ row }">
                        {{ formatRupiah(Number(row.net_amount ?? row.amount)) }}
                    </template>
                    <template #cell-status="{ row }">
                        <StatusPill
                            :status="String(row.status ?? '')"
                            :label="
                                claimStatusLabel[String(row.status ?? '')] ??
                                String(row.status ?? '')
                            "
                        />
                    </template>
                    <template #cell-actions="{ row }">
                        <div
                            class="flex flex-wrap items-center justify-end gap-2"
                        >
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="claimDoc = row"
                            >
                                <ReceiptText
                                    class="size-3.5"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Kelola klaim
                            </Button>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>

        <Panel v-if="showPart('komitmen')" id="spj" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="Riwayat Komitmen"
                    :subtitle="`${p.commitments.length} catatan terakhir`"
                    :icon="History"
                />
                <DataTable
                    :columns="commitmentColumns"
                    :rows="p.commitments"
                    search-placeholder="Cari akun..."
                    empty-title="Belum ada komitmen"
                    empty-description="Komitmen anggaran yang tercatat akan tampil di sini."
                >
                    <template #cell-account_code="{ row }">
                        <span class="font-semibold text-ink">{{
                            row.account_code ?? 'Akun'
                        }}</span>
                    </template>
                    <template #cell-note="{ row }">
                        {{ row.note ?? 'Komitmen' }}
                    </template>
                    <template #cell-amount="{ row }">
                        {{ formatRupiah(Number(row.amount ?? 0)) }}
                    </template>
                    <template #cell-created_at="{ row }">
                        <span class="tabular-nums">{{
                            dateKey(String(row.created_at ?? ''))
                        }}</span>
                    </template>
                </DataTable>
            </div>
        </Panel>

        <Panel v-if="showPart('kehadiran')" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="Kehadiran Panitia & Narasumber"
                    subtitle="Daftar hadir per sesi kegiatan, dicatat dari menu Operasional."
                    :icon="UserRound"
                />
                <DataTable
                    :columns="attendeeColumns"
                    :rows="p.attendees"
                    search-placeholder="Cari nama atau sesi..."
                    empty-title="Belum ada catatan kehadiran"
                    empty-description="Catatan kehadiran panitia atau narasumber akan tampil di sini."
                >
                    <template #cell-user_name="{ row }">
                        <span class="font-semibold text-ink">{{
                            row.user_name
                        }}</span>
                    </template>
                    <template #cell-attendee_type="{ row }">
                        <StatusPill :status="String(row.attendee_type ?? '')" />
                    </template>
                    <template #cell-status="{ row }">
                        <StatusPill :status="String(row.status ?? '')" />
                    </template>
                </DataTable>
            </div>
        </Panel>
        <FormModal
            :open="recipientOpen"
            :title="`Ubah Data Penerima — ${recipientTarget?.name ?? ''}`"
            description="Lengkapi data rekening dan NPWP penerima. Nomor rekening disimpan terenkripsi."
            form-id="recipient-form"
            size="lg"
            :processing="recipientBusy"
            submit-label="Simpan data penerima"
            @update:open="setRecipientOpen"
        >
            <form
                v-if="recipientTarget"
                id="recipient-form"
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="submitRecipient"
            >
                <FormField
                    label="Tipe penerima"
                    :for-id="`recipient-type-${recipientTarget?.user_id}`"
                >
                    <InputIcon :icon="UsersRound">
                        <select
                            :id="`recipient-type-${recipientTarget?.user_id}`"
                            v-model="
                                recipientForm(recipientTarget?.user_id ?? '')
                                    .recipient_type
                            "
                            :class="selectClass"
                        >
                            <option value="peserta">Peserta</option>
                            <option value="fasilitator">Fasilitator</option>
                            <option value="panitia">Panitia</option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField
                    label="Nama bank"
                    :for-id="`recipient-bank-${recipientTarget?.user_id}`"
                >
                    <Input
                        :id="`recipient-bank-${recipientTarget?.user_id}`"
                        v-model="
                            recipientForm(recipientTarget?.user_id ?? '')
                                .bank_name
                        "
                        required
                        placeholder="Nama bank"
                        :icon="Landmark"
                    />
                </FormField>
                <FormField
                    label="Nomor rekening"
                    :for-id="`recipient-account-${recipientTarget?.user_id}`"
                >
                    <Input
                        :id="`recipient-account-${recipientTarget?.user_id}`"
                        v-model="
                            recipientForm(recipientTarget?.user_id ?? '')
                                .account_number
                        "
                        required
                        placeholder="Nomor rekening"
                        :icon="Hash"
                    />
                </FormField>
                <FormField
                    label="Nama pemilik rekening"
                    :for-id="`recipient-holder-${recipientTarget?.user_id}`"
                >
                    <Input
                        :id="`recipient-holder-${recipientTarget?.user_id}`"
                        v-model="
                            recipientForm(recipientTarget?.user_id ?? '')
                                .account_holder
                        "
                        required
                        placeholder="Nama pemilik rekening"
                        :icon="UserRound"
                    />
                </FormField>
                <FormField
                    label="NPWP (opsional)"
                    :for-id="`recipient-npwp-${recipientTarget?.user_id}`"
                >
                    <Input
                        :id="`recipient-npwp-${recipientTarget?.user_id}`"
                        v-model="
                            recipientForm(recipientTarget?.user_id ?? '').npwp
                        "
                        placeholder="NPWP (opsional)"
                        :icon="IdCard"
                    />
                </FormField>
                <FormField
                    label="Status pajak (opsional)"
                    :for-id="`recipient-tax-${recipientTarget?.user_id}`"
                >
                    <InputIcon :icon="Percent">
                        <select
                            :id="`recipient-tax-${recipientTarget?.user_id}`"
                            v-model="
                                recipientForm(recipientTarget?.user_id ?? '')
                                    .recipient_tax_status
                            "
                            :class="selectClass"
                        >
                            <option value="">— Tidak ada —</option>
                            <option
                                v-for="item in p.taxStatuses ?? []"
                                :key="item.value"
                                :value="item.value"
                            >
                                {{ item.label }}
                            </option>
                            <option
                                v-if="
                                    recipientForm(
                                        recipientTarget?.user_id ?? '',
                                    ).recipient_tax_status &&
                                    !(p.taxStatuses ?? []).some(
                                        (item) =>
                                            item.value ===
                                            recipientForm(
                                                recipientTarget?.user_id ?? '',
                                            ).recipient_tax_status,
                                    )
                                "
                                :value="
                                    recipientForm(
                                        recipientTarget?.user_id ?? '',
                                    ).recipient_tax_status
                                "
                            >
                                {{
                                    recipientForm(
                                        recipientTarget?.user_id ?? '',
                                    ).recipient_tax_status
                                }}
                            </option>
                        </select>
                    </InputIcon>
                </FormField>
            </form>
        </FormModal>

        <FormModal
            :open="receiptVerifyOpen"
            title="Verifikasi Bukti Klaim"
            description="Tandai bukti klaim sebagai Valid, Kurang Bukti, atau Ditolak beserta catatannya."
            form-id="receipt-verify-form"
            :processing="receiptVerifyBusy"
            submit-label="Simpan verifikasi"
            @update:open="setReceiptVerifyOpen"
        >
            <form
                id="receipt-verify-form"
                class="grid gap-3"
                @submit.prevent="submitReceiptVerify"
            >
                <FormField
                    label="Status bukti"
                    for-id="receipt-verify-status"
                    required
                >
                    <InputIcon :icon="BadgeCheck">
                        <select
                            id="receipt-verify-status"
                            v-model="receiptVerifyStatus"
                            :class="selectClass"
                        >
                            <option value="valid">Valid</option>
                            <option value="kurang_bukti">Kurang Bukti</option>
                            <option value="ditolak">Ditolak</option>
                        </select>
                    </InputIcon>
                </FormField>
                <FormField
                    label="Catatan (opsional)"
                    for-id="receipt-verify-note"
                >
                    <Input
                        id="receipt-verify-note"
                        v-model="receiptVerifyNote"
                        :icon="MessageSquareText"
                        placeholder="Catatan verifikasi bukti"
                    />
                </FormField>
            </form>
        </FormModal>

        <Modal
            :open="profileDoc !== null"
            :title="`Buka Data Penerima — ${profileDoc?.name ?? ''}`"
            @update:open="
                (open) => {
                    if (!open) profileDoc = null;
                }
            "
        >
            <template v-if="profileDoc">
                <div
                    v-if="revealed[profileDoc.id]"
                    class="text-small rounded-inner border border-border bg-surface-soft p-3"
                >
                    <p class="flex items-center gap-1.5 font-semibold text-ink">
                        <LockOpen
                            class="size-3.5 text-ink-muted"
                            stroke-width="1.75"
                            aria-hidden="true"
                        />
                        Data terdekripsi (tercatat di audit log)
                    </p>
                    <p class="mt-1">
                        <span class="inline-flex items-center gap-1.5">
                            <Landmark
                                class="size-3.5 text-ink-muted"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Rekening:
                        </span>
                        <span class="font-mono">{{
                            revealed[profileDoc.id].account_number ?? '-'
                        }}</span>
                    </p>
                    <p>
                        <span class="inline-flex items-center gap-1.5">
                            <Percent
                                class="size-3.5 text-ink-muted"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            NPWP:
                        </span>
                        <span class="font-mono">{{
                            revealed[profileDoc.id].npwp ?? '-'
                        }}</span>
                    </p>
                    <p>
                        <span class="inline-flex items-center gap-1.5">
                            <UserRound
                                class="size-3.5 text-ink-muted"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Pemilik:
                        </span>
                        {{ revealed[profileDoc.id].account_holder }}
                    </p>
                </div>
                <div
                    class="mt-3 grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end"
                >
                    <FormField
                        :label="`Alasan buka data (${profileDoc.name})`"
                        :for-id="`reveal-reason-${profileDoc.id}`"
                    >
                        <Input
                            :id="`reveal-reason-${profileDoc.id}`"
                            v-model="revealReasons[profileDoc.id]"
                            placeholder="Alasan akses data terdekripsi"
                            :icon="MessageSquareText"
                        />
                    </FormField>
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        class="text-primary"
                        @click="reveal(profileDoc)"
                    >
                        <LockOpen
                            class="size-3.5"
                            stroke-width="1.75"
                            aria-hidden="true"
                        />
                        Buka data terdekripsi
                    </Button>
                    <p
                        v-if="revealErrors[profileDoc.id]"
                        class="text-small text-tag-red-text sm:col-span-2"
                    >
                        {{ revealErrors[profileDoc.id] }}
                    </p>
                </div>
            </template>
        </Modal>

        <Modal
            :open="claimDoc !== null"
            :title="`Kelola Klaim — ${claimDoc?.claimant_name ?? claimDoc?.user_id ?? ''}`"
            @update:open="
                (open) => {
                    if (!open) claimDoc = null;
                }
            "
        >
            <template v-if="claimDoc">
                <p
                    v-if="claimDoc.revision_note"
                    class="text-small text-tag-amber-text"
                >
                    Catatan revisi: {{ claimDoc.revision_note }}
                </p>
                <div class="rounded-input border border-border p-3">
                    <p class="text-small font-semibold text-ink">
                        Bukti Pembayaran (Transfer / SP2D)
                    </p>
                    <p class="text-small mt-1 text-ink-muted">
                        <span v-if="claimDoc.payment_reference"
                            >Referensi: {{ claimDoc.payment_reference }} ·
                        </span>
                        <span v-if="claimDoc.payment_proof_name"
                            >Berkas: {{ claimDoc.payment_proof_name }}</span
                        >
                        <span
                            v-if="
                                !claimDoc.payment_reference &&
                                !claimDoc.payment_proof_name
                            "
                            >Belum ada bukti pembayaran.</span
                        >
                    </p>
                    <div
                        v-if="!isReadOnly && claimDoc.status !== 'paid'"
                        class="mt-3 flex flex-wrap items-end gap-2"
                    >
                        <input
                            v-model="claimPaymentRefs[claimDoc.id]"
                            type="text"
                            placeholder="Referensi transfer / SP2D"
                            class="text-body h-10 w-60 rounded-input border border-input-border bg-surface px-3 text-ink outline-none focus-visible:border-primary"
                        />
                        <input
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            class="text-small h-10 rounded-input border border-input-border bg-surface px-3 py-1.5 text-ink"
                            @change="pickClaimPaymentFile(claimDoc.id, $event)"
                        />
                        <Button
                            type="button"
                            size="sm"
                            :disabled="
                                claimProofBusy[claimDoc.id] ||
                                (!claimPaymentRefs[claimDoc.id]?.trim() &&
                                    !claimPaymentFiles[claimDoc.id])
                            "
                            @click="uploadClaimPaymentProof(claimDoc)"
                        >
                            <Upload
                                class="size-3.5"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Simpan Bukti
                        </Button>
                    </div>
                </div>
                <div
                    v-if="claimDoc.receipt_rows?.length"
                    class="mt-3 space-y-2"
                >
                    <div
                        v-for="(r, idx) in claimDoc.receipt_rows"
                        :key="r.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-input border border-border p-2.5"
                    >
                        <div
                            class="text-small flex flex-wrap items-center gap-2"
                        >
                            <a
                                :href="`/kegiatan/${activity.id}/keuangan/klaim/${claimDoc.id}/bukti/${idx}`"
                                :class="
                                    buttonVariants({
                                        variant: 'secondary',
                                        size: 'sm',
                                    })
                                "
                            >
                                <Paperclip
                                    class="size-3.5"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Bukti:
                                {{ r.original_name ?? `#${Number(idx) + 1}` }}
                            </a>
                            <StatusPill
                                :status="r.verification_status ?? 'pending'"
                                :label="
                                    receiptStatusLabel[
                                        r.verification_status ?? 'pending'
                                    ] ?? r.verification_status
                                "
                            />
                            <span
                                v-if="r.verification_note"
                                class="text-ink-muted"
                                >Catatan: {{ r.verification_note }}</span
                            >
                        </div>
                        <Button
                            v-if="!isReadOnly"
                            type="button"
                            size="sm"
                            variant="secondary"
                            @click="openReceiptVerify(claimDoc, r)"
                        >
                            <BadgeCheck
                                class="size-3.5"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Verifikasi Bukti
                        </Button>
                    </div>
                </div>
                <details
                    v-if="claimDoc.histories?.length"
                    class="mt-3 rounded-inner border border-border bg-surface-soft p-3"
                >
                    <summary
                        class="text-small cursor-pointer font-semibold text-primary"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            <History
                                class="size-3.5"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Riwayat transisi ({{ claimDoc.histories.length }})
                        </span>
                    </summary>
                    <ul class="text-small mt-2 space-y-1 text-ink-secondary">
                        <li v-for="h in claimDoc.histories" :key="h.id">
                            {{ h.from_status ?? '-' }} → {{ h.to_status }} oleh
                            {{ h.actor_name ?? 'Sistem' }}
                            <span v-if="h.note">· {{ h.note }}</span>
                        </li>
                    </ul>
                </details>
                <div
                    v-if="
                        !isReadOnly &&
                        nextStatus[claimDoc.status] &&
                        claimDoc.status !== 'paid'
                    "
                    class="mt-3 grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end"
                >
                    <FormField
                        :label="`Catatan transisi (${claimStatusLabel[claimDoc.status] ?? claimDoc.status})`"
                        :for-id="`claim-note-${claimDoc.id}`"
                    >
                        <Input
                            :id="`claim-note-${claimDoc.id}`"
                            v-model="claimNotes[claimDoc.id]"
                            placeholder="Catatan verifikasi/pengembalian"
                            :icon="MessageSquareText"
                        />
                    </FormField>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            size="sm"
                            @click="
                                transition(
                                    claimDoc,
                                    nextStatus[claimDoc.status],
                                )
                            "
                        >
                            <Check
                                class="size-3.5"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            {{
                                nextActionLabel[nextStatus[claimDoc.status]] ??
                                'Lanjutkan'
                            }}
                        </Button>
                        <Button
                            v-if="
                                claimDoc.status !== 'draft' &&
                                claimDoc.status !== 'returned'
                            "
                            type="button"
                            variant="destructive"
                            size="sm"
                            :disabled="!claimNotes[claimDoc.id]?.trim()"
                            @click="transition(claimDoc, 'returned')"
                        >
                            <X
                                class="size-3.5"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Kembalikan
                        </Button>
                    </div>
                </div>
            </template>
        </Modal>
    </div>
</template>
