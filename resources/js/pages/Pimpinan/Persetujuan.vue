<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BadgeCheck,
    CalendarDays,
    Check,
    ClipboardCheck,
    Download,
    Eye,
    FileCheck2,
    FileText,
    KeyRound,
    Lock,
    PenLine,
    Search,
    Settings2,
    ShieldCheck,
    Undo2,
    Users,
} from '@lucide/vue';
import DummyFillButton from '@/components/DummyFillButton.vue';
import AlertError from '@/components/AlertError.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import InputIcon from '@/components/InputIcon.vue';
import MessageCard from '@/components/MessageCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';

type TteDocument = {
    id: number;
    activity_id: number;
    activity_title: string;
    doc_type: string;
    doc_type_label: string;
    is_certificate: boolean;
    document_number: string;
    recipient_name: string | null;
    render_status: string | null;
};

type PendingDocumentReview = {
    activity_id: number;
    activity_title: string;
    total: number;
};

type SectionKey = 'activities' | 'selections' | 'documents' | 'endorsements' | 'tte';

const props = withDefaults(
    defineProps<{
        stats: Record<string, number | null>;
        pendingActivities: any[];
        pendingSelections?: any[];
        pendingEndorsements?: any[];
        pendingTte?: any[];
        tteDocuments?: TteDocument[];
        tteModes?: string[];
        pendingDocumentReviews?: PendingDocumentReview[];
    }>(),
    {
        pendingSelections: () => [],
        pendingEndorsements: () => [],
        pendingTte: () => [],
        tteDocuments: () => [],
        tteModes: () => ['bsre'],
        pendingDocumentReviews: () => [],
    },
);

const passphrase = ref('');
const returnNotes = ref<Record<number, string>>({});
const selectionNotes = ref<Record<number, string>>({});
const search = ref('');
const subFilter = ref('all');

const tteSelected = ref<number[]>([]);
const ttePassphrase = ref('');
const tteMode = ref(props.tteModes[0] ?? 'bsre');
const tteProcessing = ref(false);
const tteError = ref('');
const tteNotice = ref('');

const sections = computed(() => [
    { key: 'activities' as const, label: 'Usulan Kegiatan Menunggu Persetujuan', icon: ClipboardCheck, count: props.pendingActivities.length },
    { key: 'selections' as const, label: 'Usulan Penetapan Peserta', icon: Users, count: props.pendingSelections.length },
    { key: 'documents' as const, label: 'Verifikasi Berkas Administrasi', icon: FileText, count: props.pendingDocumentReviews.length },
    { key: 'endorsements' as const, label: 'Pengesahan Laporan Akhir & SPJ', icon: FileCheck2, count: props.pendingEndorsements.length },
    { key: 'tte' as const, label: 'Antrean TTE Surat, SK & Sertifikat', icon: BadgeCheck, count: props.tteDocuments.length },
]);

const hashToSection: Record<string, SectionKey> = {
    '#penetapan': 'selections',
    '#pengesahan': 'endorsements',
    '#tte': 'tte',
};
const sectionToHash: Record<SectionKey, string> = {
    activities: 'kegiatan',
    selections: 'penetapan',
    documents: 'berkas',
    endorsements: 'pengesahan',
    tte: 'tte',
};

const initialHash = typeof window !== 'undefined' ? window.location.hash : '';
const active = ref<SectionKey>(
    hashToSection[initialHash] ?? sections.value.find((s) => s.count > 0)?.key ?? 'activities',
);

watch(active, () => {
    search.value = '';
    subFilter.value = 'all';
});

const activeMeta = computed(() => sections.value.find((s) => s.key === active.value) ?? sections.value[0]);

const keyword = computed(() => search.value.trim().toLowerCase());
const matches = (...values: Array<string | null | undefined>) =>
    keyword.value === '' || values.some((v) => (v ?? '').toLowerCase().includes(keyword.value));

const subFilterLabel = computed(() => {
    switch (active.value) {
        case 'activities':
            return 'Jenis Kegiatan';
        case 'selections':
            return 'Status Usulan';
        case 'endorsements':
            return 'Tahap Pengesahan';
        case 'tte':
            return 'Jenis Dokumen';
        default:
            return '';
    }
});

const selectionStatusLabels: Record<string, string> = {
    pending_approval: 'Menunggu Persetujuan',
    pending_finance_check: 'Menunggu Pemeriksaan Keuangan',
    returned: 'Dikembalikan',
};

const subFilterOptions = computed<{ value: string; label: string }[]>(() => {
    switch (active.value) {
        case 'activities':
            return [...new Set(props.pendingActivities.map((a) => String(a.type ?? '')).filter(Boolean))]
                .map((value) => ({ value, label: value }));
        case 'selections':
            return [...new Set(props.pendingSelections.map((p) => String(p.status ?? '')).filter(Boolean))]
                .map((value) => ({ value, label: selectionStatusLabels[value] ?? value }));
        case 'endorsements':
            return [
                { value: 'laporan', label: 'Laporan Akhir' },
                { value: 'spj', label: 'SPJ' },
            ];
        case 'tte': {
            const labels = new Map<string, string>();
            props.tteDocuments.forEach((t) => labels.set(t.doc_type, t.doc_type_label));
            return [...labels.entries()].map(([value, label]) => ({ value, label }));
        }
        default:
            return [];
    }
});

const filteredActivities = computed(() =>
    props.pendingActivities.filter(
        (a) =>
            matches(a.title, a.type, a.mode) &&
            (subFilter.value === 'all' || subFilter.value === '' || a.type === subFilter.value),
    ),
);
const filteredSelections = computed(() =>
    props.pendingSelections.filter(
        (p) =>
            matches(p.activity_title, p.status, p.note) &&
            (subFilter.value === 'all' || subFilter.value === '' || p.status === subFilter.value),
    ),
);
const filteredDocumentReviews = computed(() =>
    props.pendingDocumentReviews.filter((d) => matches(d.activity_title)),
);
const filteredEndorsements = computed(() =>
    props.pendingEndorsements.filter((e) => {
        const stageOk =
            subFilter.value === 'all' ||
            subFilter.value === '' ||
            (subFilter.value === 'laporan' ? !e.final_report_approved_at : Boolean(e.final_report_approved_at));
        return stageOk && matches(e.title);
    }),
);
const filteredTte = computed(() =>
    props.tteDocuments.filter(
        (t) =>
            matches(t.activity_title, t.doc_type_label, t.document_number, t.recipient_name) &&
            (subFilter.value === 'all' || subFilter.value === '' || t.doc_type === subFilter.value),
    ),
);

const activeRequiresPassphrase = computed(
    () =>
        (active.value === 'activities' && filteredActivities.value.length > 0) ||
        (active.value === 'selections' && filteredSelections.value.length > 0),
);

const shownCount = computed(() => {
    switch (active.value) {
        case 'activities':
            return filteredActivities.value.length;
        case 'selections':
            return filteredSelections.value.length;
        case 'documents':
            return filteredDocumentReviews.value.length;
        case 'endorsements':
            return filteredEndorsements.value.length;
        case 'tte':
            return filteredTte.value.length;
    }
    return 0;
});

const hasActiveFilter = computed(() => keyword.value !== '' || (subFilter.value !== 'all' && subFilter.value !== ''));

const activeSubtitle = computed(() =>
    hasActiveFilter.value ? `${shownCount.value} dari ${activeMeta.value.count} item cocok dengan filter` : undefined,
);

const resetFilters = () => {
    search.value = '';
    subFilter.value = 'all';
};

const csrfToken = () => {
    const match = document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='));
    return match ? decodeURIComponent(match.split('=')[1]) : '';
};

const previewUrl = (doc: TteDocument) =>
    doc.is_certificate ? `/sertifikat/${doc.id}/pratinjau` : `/surat/${doc.id}/preview`;
const downloadUrl = (doc: TteDocument) =>
    doc.is_certificate ? `/sertifikat/${doc.id}/unduh` : `/surat/${doc.id}/unduh`;

const toggleTte = (id: number) => {
    if (tteSelected.value.includes(id)) {
        tteSelected.value = tteSelected.value.filter((x) => x !== id);
    } else if (tteSelected.value.length < 10) {
        tteSelected.value = [...tteSelected.value, id];
    }
};

const signSelectedTte = async () => {
    if (!tteSelected.value.length || !ttePassphrase.value) return;
    tteProcessing.value = true;
    tteError.value = '';
    tteNotice.value = '';
    try {
        const response = await fetch('/tte/batch', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({
                documents: tteSelected.value,
                passphrase: ttePassphrase.value,
                mode: tteMode.value,
            }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            tteError.value = data.message ?? data.error ?? 'Penandatanganan gagal.';
            return;
        }
        ttePassphrase.value = '';
        tteSelected.value = [];
        tteNotice.value =
            data.failure_count > 0
                ? `${data.success_count} dokumen ditandatangani, ${data.failure_count} gagal.`
                : `${data.success_count} dokumen berhasil ditandatangani.`;
        router.reload({ only: ['tteDocuments'] });
    } catch {
        tteError.value = 'Terjadi kesalahan jaringan saat menandatangani.';
    } finally {
        tteProcessing.value = false;
    }
};

const approve = (id: number) =>
    router.post(`/approval/activities/${id}/approve`, { passphrase: passphrase.value }, { preserveScroll: true });
const returnActivity = (id: number) => {
    const note = returnNotes.value[id]?.trim();
    if (!note) return;
    router.post(`/approval/activities/${id}/return`, { note }, { preserveScroll: true });
};
const approveSelection = (id: number) =>
    router.post(`/approval/seleksi/${id}/approve`, { passphrase: passphrase.value }, { preserveScroll: true });
const returnSelection = (id: number) => {
    const note = selectionNotes.value[id]?.trim();
    if (!note) return;
    router.post(`/approval/seleksi/${id}/return`, { note }, { preserveScroll: true });
};
const endorseFinalReport = (id: number) =>
    router.post(`/kegiatan/${id}/laporan-akhir/sahkan`, {}, { preserveScroll: true });
const endorseSpj = (id: number) =>
    router.post(`/kegiatan/${id}/spj/sahkan`, {}, { preserveScroll: true });
</script>

<template>
    <Head title="Persetujuan Pimpinan" />
    <div class="dashboard-compact space-y-3">
        <PageHeader
            title="Persetujuan"
            :icon="ClipboardCheck"
            description="Antrean usulan kegiatan, penetapan peserta, verifikasi berkas, pengesahan laporan akhir/SPJ, dan TTE."
        >
            <DummyFillButton scope="pimpinan" menu="persetujuan" label="Persetujuan" />
        </PageHeader>

        <Panel :id="sectionToHash[active]">
            <div class="card-surface space-y-4">
                <div
                    class="grid gap-3 sm:items-end"
                    :class="subFilterOptions.length ? 'sm:grid-cols-3' : 'sm:grid-cols-2'"
                >
                    <FormField label="Jenis Antrean" for-id="queue-section">
                        <Select v-model="active">
                            <SelectTrigger id="queue-section" class="w-full">
                                <SelectValue placeholder="Pilih antrean" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="s in sections" :key="s.key" :value="s.key">
                                    {{ s.label }} ({{ s.count }})
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </FormField>
                    <FormField v-if="subFilterOptions.length" :label="subFilterLabel" for-id="queue-subfilter">
                        <InputIcon :icon="FileText">
                            <select
                                id="queue-subfilter"
                                v-model="subFilter"
                                class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink md:h-10"
                            >
                                <option value="all">Semua</option>
                                <option v-for="option in subFilterOptions" :key="option.value" :value="option.value">
                                    {{ option.label }}
                                </option>
                            </select>
                        </InputIcon>
                    </FormField>
                    <FormField label="Pencarian" for-id="queue-search">
                        <Input
                            id="queue-search"
                            v-model="search"
                            type="search"
                            :icon="Search"
                            placeholder="Cari nama kegiatan atau dokumen"
                        />
                    </FormField>
                </div>

                <div
                    v-if="activeRequiresPassphrase"
                    class="flex flex-col gap-2 border-t border-border pt-4 sm:max-w-xl"
                >
                    <label for="tte-passphrase" class="flex flex-wrap items-center gap-2 text-small font-bold text-ink">
                        <KeyRound class="size-4 text-primary" stroke-width="1.75" aria-hidden="true" />
                        Passphrase TTE (hanya untuk otorisasi sesi ini, tidak disimpan di server)
                    </label>
                    <Input
                        id="tte-passphrase"
                        v-model="passphrase"
                        type="password"
                        :icon="Lock"
                        placeholder="Masukkan passphrase minimal 6 karakter"
                        class="h-11 md:h-11"
                    />
                </div>

                <div class="border-t border-border pt-4">
                    <CardHeader
                        :title="activeMeta.label"
                        :icon="activeMeta.icon"
                        :subtitle="activeSubtitle"
                    />

                    <template v-if="active === 'activities'">
                        <EmptyState
                            v-if="!pendingActivities.length"
                            bare
                            :icon="ClipboardCheck"
                            title="Tidak ada kegiatan menunggu"
                            description="Semua usulan kegiatan telah diproses."
                        />
                        <EmptyState
                            v-else-if="!filteredActivities.length"
                            bare
                            :icon="Search"
                            title="Tidak ada hasil"
                            description="Ubah atau hapus filter."
                        >
                            <Button type="button" variant="secondary" size="sm" @click="resetFilters">Hapus Filter</Button>
                        </EmptyState>
                        <div v-else class="space-y-3">
                            <MessageCard v-for="a in filteredActivities" :key="a.id">
                                <div class="space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <Link :href="`/approval/activities/${a.id}`" class="inline-flex min-h-11 items-center gap-1.5 font-bold text-primary hover:underline">
                                                <CalendarDays class="size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                                {{ a.title }}
                                            </Link>
                                            <p class="mt-1 text-small text-ink-secondary">
                                                {{ a.type }} · {{ a.mode }} · Kuota
                                                <span class="tabular-nums">{{ a.quota }}</span>
                                            </p>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <Button type="button" size="sm" @click="approve(a.id)">
                                                <Check class="size-4" stroke-width="1.75" aria-hidden="true" />
                                                Setujui (TTE)
                                            </Button>
                                        </div>
                                    </div>
                                    <div class="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
                                        <FormField :label="`Catatan pengembalian ${a.title}`" :for-id="`return-activity-${a.id}`">
                                            <Textarea :id="`return-activity-${a.id}`" v-model="returnNotes[a.id]" placeholder="Alasan pengembalian wajib diisi" />
                                        </FormField>
                                        <Button type="button" variant="destructive" size="sm" :disabled="!returnNotes[a.id]?.trim()" @click="returnActivity(a.id)">
                                            <Undo2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Kembalikan
                                        </Button>
                                    </div>
                                </div>
                            </MessageCard>
                        </div>
                    </template>

                    <template v-else-if="active === 'selections'">
                        <EmptyState
                            v-if="!pendingSelections.length"
                            bare
                            :icon="Users"
                            title="Tidak ada usulan penetapan"
                            description="Daftar penetapan peserta dari panitia akan tampil di sini."
                        />
                        <EmptyState
                            v-else-if="!filteredSelections.length"
                            bare
                            :icon="Search"
                            title="Tidak ada hasil"
                            description="Ubah atau hapus filter."
                        >
                            <Button type="button" variant="secondary" size="sm" @click="resetFilters">Hapus Filter</Button>
                        </EmptyState>
                        <div v-else class="space-y-3">
                            <MessageCard v-for="p in filteredSelections" :key="p.id">
                                <div class="space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="flex items-center gap-1.5 font-bold text-ink">
                                                <Users class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                                {{ p.activity_title }}
                                            </p>
                                            <p class="mt-1 text-small text-ink-secondary">
                                                Terpilih: <span class="tabular-nums">{{ p.selected_count }}</span>
                                                · Cadangan: <span class="tabular-nums">{{ p.waitlisted_count }}</span>
                                                <StatusPill :status="p.status" />
                                                {{ p.note ? `· ${p.note}` : '' }}
                                            </p>
                                        </div>
                                        <Button v-if="p.status === 'pending_approval'" type="button" size="sm" @click="approveSelection(p.id)">
                                            <Check class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Setujui Penetapan
                                        </Button>
                                    </div>
                                    <div v-if="p.status === 'pending_approval'" class="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
                                        <FormField :label="`Catatan pengembalian ${p.activity_title}`" :for-id="`return-selection-${p.id}`">
                                            <Textarea :id="`return-selection-${p.id}`" v-model="selectionNotes[p.id]" placeholder="Alasan pengembalian wajib diisi" />
                                        </FormField>
                                        <Button type="button" variant="destructive" size="sm" :disabled="!selectionNotes[p.id]?.trim()" @click="returnSelection(p.id)">
                                            <Undo2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Kembalikan
                                        </Button>
                                    </div>
                                </div>
                            </MessageCard>
                        </div>
                    </template>

                    <template v-else-if="active === 'documents'">
                        <EmptyState
                            v-if="!pendingDocumentReviews.length"
                            bare
                            :icon="FileText"
                            title="Tidak ada berkas menunggu"
                            description="Semua berkas administrasi kegiatan sudah disetujui."
                        />
                        <EmptyState
                            v-else-if="!filteredDocumentReviews.length"
                            bare
                            :icon="Search"
                            title="Tidak ada hasil"
                            description="Ubah atau hapus filter."
                        >
                            <Button type="button" variant="secondary" size="sm" @click="resetFilters">Hapus Filter</Button>
                        </EmptyState>
                        <div v-else class="space-y-2">
                            <div
                                v-for="d in filteredDocumentReviews"
                                :key="d.activity_id"
                                class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                            >
                                <div class="min-w-0">
                                    <p class="font-semibold text-ink">{{ d.activity_title }}</p>
                                    <p class="text-small text-ink-secondary">
                                        <span class="tabular-nums">{{ d.total }}</span> berkas menunggu pemeriksaan
                                    </p>
                                </div>
                                <Link :href="`/kegiatan/${d.activity_id}/operasional`" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">
                                    <FileText class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Cek Dokumen
                                </Link>
                            </div>
                        </div>
                    </template>

                    <template v-else-if="active === 'endorsements'">
                        <EmptyState
                            v-if="!pendingEndorsements.length"
                            bare
                            :icon="FileCheck2"
                            title="Tidak ada laporan menunggu pengesahan"
                            description="Laporan akhir dan SPJ yang disetujui internal PJ akan tampil di sini."
                        />
                        <EmptyState
                            v-else-if="!filteredEndorsements.length"
                            bare
                            :icon="Search"
                            title="Tidak ada hasil"
                            description="Ubah atau hapus filter."
                        >
                            <Button type="button" variant="secondary" size="sm" @click="resetFilters">Hapus Filter</Button>
                        </EmptyState>
                        <div v-else class="space-y-3">
                            <MessageCard v-for="e in filteredEndorsements" :key="e.id">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="font-bold text-ink">{{ e.title }}</p>
                                        <p class="mt-0.5 text-small text-ink-secondary">
                                            {{ e.final_report_approved_at ? 'SPJ menunggu pengesahan' : 'Laporan akhir menunggu pengesahan' }}
                                        </p>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <Button
                                            v-if="!e.final_report_approved_at"
                                            type="button"
                                            size="sm"
                                            @click="endorseFinalReport(e.id)"
                                        >
                                            <BadgeCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Sahkan Laporan Akhir
                                        </Button>
                                        <Button
                                            v-else
                                            type="button"
                                            size="sm"
                                            @click="endorseSpj(e.id)"
                                        >
                                            <BadgeCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Sahkan SPJ
                                        </Button>
                                        <a
                                            v-if="e.final_report_path"
                                            :href="`/kegiatan/${e.id}/laporan-akhir`"
                                            :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                        >
                                            <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Unduh Laporan
                                        </a>
                                    </div>
                                </div>
                            </MessageCard>
                        </div>
                    </template>

                    <template v-else>
                        <EmptyState
                            v-if="!tteDocuments.length"
                            bare
                            :icon="PenLine"
                            title="Tidak ada dokumen menunggu TTE"
                            description="Surat, SK, dan sertifikat yang diajukan untuk ditandatangani akan tampil di sini."
                        />
                        <EmptyState
                            v-else-if="!filteredTte.length"
                            bare
                            :icon="Search"
                            title="Tidak ada hasil"
                            description="Ubah atau hapus filter."
                        >
                            <Button type="button" variant="secondary" size="sm" @click="resetFilters">Hapus Filter</Button>
                        </EmptyState>
                        <template v-else>
                            <p class="mb-2 text-small text-ink-secondary">
                                {{ filteredTte.length }} dokumen menunggu tanda tangan · Dipilih
                                <span class="tabular-nums">{{ tteSelected.length }}</span> / 10
                            </p>
                            <div class="overflow-x-auto rounded-inner border border-border">
                                <table class="w-full min-w-[720px] border-collapse text-left">
                                    <thead>
                                        <tr class="border-b border-border text-table-head text-ink-secondary">
                                            <th class="px-3 py-2" scope="col">Pilih</th>
                                            <th class="px-3 py-2" scope="col">Nomor</th>
                                            <th class="px-3 py-2" scope="col">Jenis</th>
                                            <th class="px-3 py-2" scope="col">Kegiatan</th>
                                            <th class="px-3 py-2" scope="col">Penerima</th>
                                            <th class="px-3 py-2 text-right" scope="col">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="t in filteredTte" :key="t.id" class="border-b border-border last:border-b-0">
                                            <td class="px-3 py-2">
                                                <Checkbox
                                                    :model-value="tteSelected.includes(t.id)"
                                                    :disabled="!tteSelected.includes(t.id) && tteSelected.length >= 10"
                                                    :aria-label="`Pilih dokumen ${t.document_number}`"
                                                    @update:model-value="toggleTte(t.id)"
                                                />
                                            </td>
                                            <td class="px-3 py-2 text-table-cell font-semibold text-ink">{{ t.document_number }}</td>
                                            <td class="px-3 py-2 text-table-cell text-ink">{{ t.doc_type_label }}</td>
                                            <td class="px-3 py-2 text-table-cell text-ink-secondary">{{ t.activity_title }}</td>
                                            <td class="px-3 py-2 text-table-cell text-ink">{{ t.recipient_name ?? '-' }}</td>
                                            <td class="px-3 py-2">
                                                <div class="flex flex-wrap items-center justify-end gap-2">
                                                    <a
                                                        :href="previewUrl(t)"
                                                        target="_blank"
                                                        rel="noopener"
                                                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                                    >
                                                        <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                                        Pratinjau
                                                    </a>
                                                    <a
                                                        :href="downloadUrl(t)"
                                                        target="_blank"
                                                        rel="noopener"
                                                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                                    >
                                                        <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                                                        Unduh
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="mt-3 grid gap-3 soft-inner p-4 sm:grid-cols-2 sm:items-end">
                                <FormField label="Passphrase TTE (tidak disimpan)" for-id="tte-sign-passphrase">
                                    <Input
                                        id="tte-sign-passphrase"
                                        v-model="ttePassphrase"
                                        type="password"
                                        :icon="Lock"
                                        autocomplete="off"
                                        placeholder="Masukkan passphrase minimal 6 karakter"
                                    />
                                </FormField>
                                <div class="flex flex-wrap items-end gap-2">
                                    <FormField v-if="tteModes.length > 1" label="Mode" for-id="tte-sign-mode" class="min-w-[9rem] flex-1">
                                        <InputIcon :icon="Settings2">
                                            <select id="tte-sign-mode" v-model="tteMode" class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink md:h-10">
                                                <option v-for="m in tteModes" :key="m" :value="m">
                                                    {{ m === 'fake' ? 'Contoh (local/testing)' : 'BSrE' }}
                                                </option>
                                            </select>
                                        </InputIcon>
                                    </FormField>
                                    <Button type="button" :disabled="tteProcessing || !tteSelected.length || !ttePassphrase" @click="signSelectedTte">
                                        <ShieldCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        {{ tteProcessing ? 'Memproses...' : `Tandatangani (${tteSelected.length})` }}
                                    </Button>
                                </div>
                            </div>
                            <div v-if="tteError" class="mt-3">
                                <AlertError :errors="[tteError]" />
                            </div>
                            <p v-if="tteNotice" class="mt-3 text-body font-semibold text-success" role="status">{{ tteNotice }}</p>
                        </template>
                    </template>
                </div>
            </div>
        </Panel>
    </div>
</template>
