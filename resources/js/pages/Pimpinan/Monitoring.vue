<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    Award,
    BadgeCheck,
    ChartColumn,
    ClipboardCheck,
    Download,
    Eye,
    FileCheck2,
    FileText,
    Filter,
    Layers3,
    Lock,
    PenLine,
    RotateCcw,
    Settings2,
    ShieldCheck,
    Users,
    UsersRound,
} from '@lucide/vue';
import type { TagTone } from '@/components/TagChip.vue';
import AlertError from '@/components/AlertError.vue';
import CardHeader from '@/components/CardHeader.vue';
import DetailItem from '@/components/DetailItem.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import InputIcon from '@/components/InputIcon.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import TaskCard from '@/components/TaskCard.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { formatDateTime } from '@/lib/date';
import { formatRupiah } from '@/lib/status';

type ActivityRow = {
    id: number;
    code: string | null;
    title: string;
    status: string;
    status_label: string;
    work_team: string;
    ketua: string;
    starts_at: string | null;
    ends_at: string | null;
    quota: number;
    applicants: number;
    selected: number;
    attendance_pct: number | null;
    progress_label: string;
};

type SectionKey = 'progres' | 'sertifikat' | 'laporan-akhir' | 'tata-naskah' | 'spj' | 'beban-staf';

const props = defineProps<{
    filters: { work_team: string; status: string };
    filterOptions: { work_teams: string[]; statuses: Record<string, string> };
    activities: ActivityRow[];
}>();

const sectionTitles: Record<SectionKey, string> = {
    progres: 'Progres Kegiatan',
    sertifikat: 'Sahkan e-Sertifikat',
    'laporan-akhir': 'Validasi Laporan Akhir',
    'tata-naskah': 'Cek Tata Naskah & ST',
    spj: 'Verifikasi Kelengkapan SPJ/SPD',
    'beban-staf': 'Cek Beban Tugas Staf',
};

const workTeam = ref(props.filters.work_team ?? '');
const status = ref(props.filters.status ?? '');

watch(
    () => props.filters,
    () => {
        workTeam.value = props.filters.work_team ?? '';
        status.value = props.filters.status ?? '';
    },
    { deep: true },
);

const hasFilter = computed(() => Boolean(workTeam.value || status.value));

const statusOptions = computed(() => Object.entries(props.filterOptions.statuses ?? {}));

const applyFilter = () => {
    const query: Record<string, string> = {};
    if (workTeam.value) query.work_team = workTeam.value;
    if (status.value) query.status = status.value;
    router.get('/pimpinan/monitoring', query, { preserveState: true, replace: true });
};

const resetFilter = () => {
    workTeam.value = '';
    status.value = '';
    router.get('/pimpinan/monitoring', {}, { preserveState: true, replace: true });
};

const statusTone = (value: string): TagTone =>
    value === 'open' || value === 'ongoing' ? 'blue' : 'green';

const progressTone = (label: string): TagTone =>
    label.includes('Menunggu') ? 'amber' : label.includes('Berjalan') ? 'blue' : 'green';

const cardTags = (a: ActivityRow) => {
    const tags: { label: string; tone: TagTone }[] = [
        { label: a.status_label, tone: statusTone(a.status) },
    ];
    if (a.progress_label !== a.status_label) {
        tags.push({ label: a.progress_label, tone: progressTone(a.progress_label) });
    }
    return tags;
};

const formatDate = (value: string | null): string => (value ? value.slice(0, 10) : '-');

const panel = ref<{ key: SectionKey; activity: ActivityRow } | null>(null);
const panelData = ref<Record<string, any> | null>(null);
const panelLoading = ref(false);
const panelError = ref('');
const panelNotice = ref('');
const passphrase = ref('');
const mode = ref('bsre');
const selectedDocs = ref<number[]>([]);
const processing = ref(false);

const panelTitle = computed(() => (panel.value ? sectionTitles[panel.value.key] : ''));

const csrfToken = () => {
    const match = document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='));
    return match ? decodeURIComponent(match.split('=')[1]) : '';
};

const loadPanel = async () => {
    const current = panel.value;
    if (!current) return;
    panelLoading.value = true;
    panelError.value = '';
    try {
        const response = await fetch(
            `/pimpinan/monitoring/${current.activity.id}/detail/${current.key}`,
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
        if (!response.ok) throw new Error();
        const data = await response.json();
        panelData.value = data;
        if (current.key === 'sertifikat' || current.key === 'tata-naskah') {
            mode.value = data.modes?.[0] ?? 'bsre';
        }
    } catch {
        panelData.value = null;
        panelError.value = 'Gagal memuat data. Coba lagi nanti.';
    } finally {
        panelLoading.value = false;
    }
};

const openPanel = (activity: ActivityRow, key: SectionKey) => {
    panel.value = { key, activity };
    panelData.value = null;
    panelError.value = '';
    panelNotice.value = '';
    passphrase.value = '';
    selectedDocs.value = [];
    void loadPanel();
};

const closePanel = () => {
    panel.value = null;
    panelData.value = null;
    panelError.value = '';
    panelNotice.value = '';
    passphrase.value = '';
    selectedDocs.value = [];
};

const onOpenChange = (value: boolean) => {
    if (!value) closePanel();
};

const toggleDoc = (id: number) => {
    if (selectedDocs.value.includes(id)) {
        selectedDocs.value = selectedDocs.value.filter((x) => x !== id);
    } else if (selectedDocs.value.length < 10) {
        selectedDocs.value = [...selectedDocs.value, id];
    }
};

const signSelected = async () => {
    if (!panel.value || !selectedDocs.value.length || !passphrase.value) return;
    processing.value = true;
    panelError.value = '';
    panelNotice.value = '';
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
                documents: selectedDocs.value,
                passphrase: passphrase.value,
                mode: mode.value,
            }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            panelError.value = data.message ?? data.error ?? 'Penandatanganan gagal.';
            return;
        }
        passphrase.value = '';
        selectedDocs.value = [];
        panelNotice.value =
            data.failure_count > 0
                ? `${data.success_count} dokumen ditandatangani, ${data.failure_count} gagal.`
                : `${data.success_count} dokumen berhasil ditandatangani.`;
        await loadPanel();
        router.reload({ only: ['activities'] });
    } catch {
        panelError.value = 'Terjadi kesalahan jaringan saat menandatangani.';
    } finally {
        processing.value = false;
    }
};

const postAction = async (url: string, successMessage: string) => {
    if (!panel.value) return;
    processing.value = true;
    panelError.value = '';
    panelNotice.value = '';
    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify({}),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            panelError.value = data.message ?? 'Aksi gagal diproses.';
            return;
        }
        panelNotice.value = successMessage;
        await loadPanel();
        router.reload({ only: ['activities'] });
    } catch {
        panelError.value = 'Terjadi kesalahan jaringan.';
    } finally {
        processing.value = false;
    }
};

const approveFinalReport = () => {
    if (!panel.value) return;
    void postAction(
        `/kegiatan/${panel.value.activity.id}/laporan-akhir/sahkan`,
        'Laporan akhir berhasil disahkan.',
    );
};

const approveSpj = () => {
    if (!panel.value) return;
    void postAction(`/kegiatan/${panel.value.activity.id}/spj/sahkan`, 'SPJ berhasil disahkan.');
};
</script>

<template>
    <Head title="Monitoring Kegiatan Pimpinan" />
    <div class="space-y-3">
        <PageHeader
            title="Monitoring Kegiatan"
            :icon="ChartColumn"
            description="Pantau seluruh kegiatan aktif balai: tim kerja pengampu, ketua panitia, dan status progres."
        />

        <Panel>
            <form class="card-surface flex flex-wrap items-end gap-2" @submit.prevent="applyFilter">
                <InputIcon :icon="UsersRound" class="w-auto">
                    <select
                        v-model="workTeam"
                        aria-label="Filter tim kerja"
                        class="h-11 rounded-input border border-input-border bg-surface px-3 text-body text-ink"
                    >
                        <option value="">Semua tim kerja</option>
                        <option v-for="team in filterOptions.work_teams" :key="team" :value="team">
                            {{ team }}
                        </option>
                    </select>
                </InputIcon>
                <InputIcon :icon="Layers3" class="w-auto">
                    <select
                        v-model="status"
                        aria-label="Filter status kegiatan"
                        class="h-11 rounded-input border border-input-border bg-surface px-3 text-body text-ink"
                    >
                        <option value="">Semua status</option>
                        <option v-for="[value, label] in statusOptions" :key="value" :value="value">
                            {{ label }}
                        </option>
                    </select>
                </InputIcon>
                <Button type="submit" variant="secondary">
                    <Filter class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Filter
                </Button>
                <Button v-if="hasFilter" type="button" variant="ghost" @click="resetFilter">
                    <RotateCcw class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Reset
                </Button>
            </form>
        </Panel>

        <Panel v-if="!props.activities.length">
            <div class="card-surface">
                <EmptyState
                    bare
                    :icon="ClipboardCheck"
                    :title="hasFilter ? 'Tidak ada kegiatan sesuai filter' : 'Belum ada kegiatan aktif'"
                    :description="
                        hasFilter
                            ? 'Ubah atau reset filter untuk melihat kegiatan lain.'
                            : 'Kegiatan yang sudah disahkan akan tampil di sini.'
                    "
                />
            </div>
        </Panel>

        <Panel v-else>
            <div class="card-surface">
                <CardHeader
                    title="Kegiatan Aktif"
                    :icon="ClipboardCheck"
                    :subtitle="`${props.activities.length} kegiatan`"
                />
                <div class="grid gap-3 lg:grid-cols-2">
                    <TaskCard
                        v-for="a in props.activities"
                        :key="a.id"
                        :title="a.title"
                        :description="`${a.code ?? '-'} · ${a.work_team}`"
                        :tags="cardTags(a)"
                    >
                        <div class="space-y-2">
                            <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-small text-ink-secondary">
                                <span class="inline-flex items-center gap-1.5">
                                    <UsersRound class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Tim Kerja: <span class="font-semibold text-ink">{{ a.work_team }}</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <Users class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Ketua Panitia: <span class="font-semibold text-ink">{{ a.ketua }}</span>
                                </span>
                            </p>
                            <p class="flex items-center gap-1.5 text-body font-semibold text-ink">
                                <ChartColumn class="size-4 text-primary" stroke-width="1.75" aria-hidden="true" />
                                {{ a.progress_label }}
                            </p>
                            <p class="text-small text-ink-secondary">
                                Pelaksanaan
                                <span class="tabular-nums">{{ formatDate(a.starts_at) }} s.d. {{ formatDate(a.ends_at) }}</span>
                                · Pendaftar <span class="tabular-nums">{{ a.applicants }}</span>
                                · Terpilih <span class="tabular-nums">{{ a.selected }}</span> / kuota
                                <span class="tabular-nums">{{ a.quota }}</span>
                            </p>
                        </div>

                        <div class="mt-auto flex flex-wrap gap-2 pt-1">
                            <button type="button" :class="buttonVariants({ variant: 'secondary', size: 'sm' })" @click="openPanel(a, 'progres')">
                                <ChartColumn class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Lihat Progres
                            </button>
                            <button type="button" :class="buttonVariants({ variant: 'secondary', size: 'sm' })" @click="openPanel(a, 'sertifikat')">
                                <Award class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Sahkan e-Sertifikat
                            </button>
                            <button type="button" :class="buttonVariants({ variant: 'secondary', size: 'sm' })" @click="openPanel(a, 'laporan-akhir')">
                                <FileCheck2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Validasi Laporan Akhir
                            </button>
                            <button type="button" :class="buttonVariants({ variant: 'secondary', size: 'sm' })" @click="openPanel(a, 'tata-naskah')">
                                <FileText class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Cek Tata Naskah &amp; ST
                            </button>
                            <button type="button" :class="buttonVariants({ variant: 'secondary', size: 'sm' })" @click="openPanel(a, 'spj')">
                                <FileCheck2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Verifikasi Kelengkapan SPJ/SPD
                            </button>
                            <button type="button" :class="buttonVariants({ variant: 'secondary', size: 'sm' })" @click="openPanel(a, 'beban-staf')">
                                <UsersRound class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Cek Beban Tugas Staf
                            </button>
                        </div>
                    </TaskCard>
                </div>
            </div>
        </Panel>
    </div>

    <Modal
        :open="panel !== null"
        :title="panelTitle"
        :description="panel?.activity.title"
        :class="panel?.key === 'beban-staf' ? 'max-w-3xl' : 'max-w-2xl'"
        @update:open="onOpenChange"
    >
        <div v-if="panelLoading" class="py-6 text-center text-body text-ink-muted" role="status">
            Memuat data...
        </div>

        <div v-else-if="panelData" class="space-y-4">
            <AlertError v-if="panelError" :errors="[panelError]" />
            <p v-if="panelNotice" class="text-body font-semibold text-success" role="status">{{ panelNotice }}</p>

            <template v-if="panel?.key === 'progres'">
                <dl class="grid gap-3 sm:grid-cols-2">
                    <DetailItem label="Status Kegiatan" :value="`${panelData.status_label}${panelData.code ? ` · ${panelData.code}` : ''}`" />
                    <DetailItem label="Pelaksanaan" :value="`${formatDate(panelData.starts_at)} s.d. ${formatDate(panelData.ends_at)}`" />
                    <DetailItem label="Tim Kerja" :value="panelData.work_team" />
                    <DetailItem label="Ketua Panitia" :value="panelData.ketua" />
                    <DetailItem label="Pendaftar & Terpilih" :value="`${panelData.applicants} pendaftar · ${panelData.selected} terpilih dari kuota ${panelData.quota}`" />
                    <DetailItem
                        label="Kehadiran"
                        :value="panelData.attendance?.pct !== null
                            ? `${panelData.attendance.pct}% (${panelData.attendance.validated}/${panelData.attendance.total} tervalidasi)`
                            : 'Belum ada data presensi'"
                    />
                    <DetailItem label="Sesi" :value="`${panelData.sessions.done} dari ${panelData.sessions.total} sesi selesai`" />
                    <DetailItem
                        label="Berkas Administrasi"
                        :value="panelData.documents_pending > 0
                            ? `${panelData.documents_pending} berkas menunggu pemeriksaan`
                            : 'Semua berkas disetujui'"
                    />
                    <DetailItem
                        label="Antrean TTE"
                        :value="panelData.tte_pending.total > 0
                            ? `${panelData.tte_pending.total} dokumen menunggu TTE (${panelData.tte_pending.certificate} sertifikat)`
                            : 'Tidak ada antrean TTE'"
                    />
                    <DetailItem label="Laporan Akhir" :value="panelData.final_report_status_label" />
                    <DetailItem label="SPJ" :value="panelData.spj_approved_at ? `Disahkan ${formatDateTime(panelData.spj_approved_at)}` : 'Belum disahkan'" />
                </dl>
            </template>

            <template v-else-if="panel?.key === 'sertifikat' || panel?.key === 'tata-naskah'">
                <EmptyState
                    v-if="!panelData.documents.length"
                    bare
                    :icon="PenLine"
                    title="Tidak ada dokumen menunggu TTE"
                    description="Dokumen yang diajukan panitia akan tampil di sini."
                />
                <template v-else>
                    <p class="text-small text-ink-secondary">
                        {{ panelData.documents.length }} dokumen menunggu tanda tangan · Dipilih
                        <span class="tabular-nums">{{ selectedDocs.length }}</span> / 10
                    </p>
                    <div class="overflow-x-auto rounded-inner border border-border">
                        <table class="w-full min-w-[520px] border-collapse text-left">
                            <thead>
                                <tr class="border-b border-border text-table-head text-ink-secondary">
                                    <th class="px-3 py-2" scope="col">Pilih</th>
                                    <th class="px-3 py-2" scope="col">Nomor</th>
                                    <th class="px-3 py-2" scope="col">Jenis</th>
                                    <th class="px-3 py-2" scope="col">Penerima</th>
                                    <th class="px-3 py-2" scope="col">PDF</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="d in panelData.documents" :key="d.id" class="border-b border-border last:border-b-0">
                                    <td class="px-3 py-2">
                                        <Checkbox
                                            :model-value="selectedDocs.includes(d.id)"
                                            :disabled="!selectedDocs.includes(d.id) && selectedDocs.length >= 10"
                                            :aria-label="`Pilih dokumen ${d.document_number}`"
                                            @update:model-value="toggleDoc(d.id)"
                                        />
                                    </td>
                                    <td class="px-3 py-2 text-table-cell font-semibold text-ink">{{ d.document_number }}</td>
                                    <td class="px-3 py-2 text-table-cell text-ink">{{ d.doc_type_label }}</td>
                                    <td class="px-3 py-2 text-table-cell text-ink">{{ d.recipient_name ?? '-' }}</td>
                                    <td class="px-3 py-2">
                                        <a
                                            :href="`/surat/${d.id}/preview`"
                                            target="_blank"
                                            rel="noopener"
                                            class="inline-flex min-h-11 items-center gap-1.5 text-small font-semibold text-primary underline decoration-primary/35 underline-offset-4 md:min-h-9"
                                        >
                                            <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                            Lihat PDF
                                        </a>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="grid gap-3 soft-inner p-4 sm:grid-cols-2 sm:items-end">
                        <FormField label="Passphrase TTE (tidak disimpan)" for-id="panel-tte-passphrase">
                            <Input
                                id="panel-tte-passphrase"
                                v-model="passphrase"
                                type="password"
                                :icon="Lock"
                                autocomplete="off"
                                placeholder="Masukkan passphrase"
                            />
                        </FormField>
                        <div class="flex flex-wrap items-end gap-2">
                            <FormField v-if="panelData.modes?.length > 1" label="Mode" for-id="panel-tte-mode" class="min-w-[9rem] flex-1">
                                <InputIcon :icon="Settings2">
                                    <select id="panel-tte-mode" v-model="mode" class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink">
                                        <option v-for="m in panelData.modes" :key="m" :value="m">
                                            {{ m === 'fake' ? 'Contoh (local/testing)' : 'BSrE' }}
                                        </option>
                                    </select>
                                </InputIcon>
                            </FormField>
                            <Button type="button" :disabled="processing || !selectedDocs.length || !passphrase" @click="signSelected">
                                <ShieldCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                                {{ processing ? 'Memproses...' : `Tandatangani (${selectedDocs.length})` }}
                            </Button>
                        </div>
                    </div>
                </template>
            </template>

            <template v-else-if="panel?.key === 'laporan-akhir'">
                <dl class="grid gap-3 sm:grid-cols-2">
                    <DetailItem label="Status Laporan Akhir" :value="panelData.status_label" />
                    <DetailItem label="Diajukan" :value="formatDateTime(panelData.submitted_at)" />
                    <DetailItem label="Disetujui Internal PJ" :value="formatDateTime(panelData.internal_approved_at)" />
                    <DetailItem label="Disahkan Pimpinan" :value="formatDateTime(panelData.approved_at)" />
                    <DetailItem label="Catatan Internal PJ" :value="panelData.internal_note || '-'" />
                    <DetailItem label="Catatan Pimpinan" :value="panelData.note || '-'" />
                </dl>
                <div class="flex flex-wrap items-center gap-2 border-t border-border pt-4">
                    <Button v-if="panelData.can_approve" type="button" :disabled="processing" @click="approveFinalReport">
                        <BadgeCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                        {{ processing ? 'Memproses...' : 'Sahkan Laporan Akhir' }}
                    </Button>
                    <a
                        v-if="panelData.has_file"
                        :href="`/kegiatan/${panel?.activity.id}/laporan-akhir`"
                        target="_blank"
                        rel="noopener"
                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                    >
                        <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Unduh Laporan Akhir
                    </a>
                    <p v-if="!panelData.can_approve && !panelData.approved_at" class="text-small text-ink-secondary">
                        Laporan akhir dapat disahkan setelah disetujui internal oleh PJ panitia.
                    </p>
                </div>
            </template>

            <template v-else-if="panel?.key === 'spj'">
                <dl class="grid gap-3 sm:grid-cols-2">
                    <DetailItem label="Status SPJ" :value="panelData.spj_approved_at ? `Disahkan ${formatDateTime(panelData.spj_approved_at)}` : 'Belum disahkan'" />
                    <DetailItem
                        label="Daftar Nominatif"
                        :value="panelData.nominative
                            ? `${panelData.nominative.status} · ${panelData.nominative.items_paid}/${panelData.nominative.items_total} item dibayar`
                            : 'Belum dibuat'"
                    />
                    <DetailItem v-if="panelData.nominative" label="Nilai Bruto" :value="formatRupiah(panelData.nominative.total_gross)" />
                    <DetailItem v-if="panelData.nominative" label="Nilai Bersih" :value="formatRupiah(panelData.nominative.total_net)" />
                </dl>
                <div>
                    <h3 class="mb-2 text-body font-bold text-ink">Dokumen SPJ</h3>
                    <p v-if="!panelData.documents.length" class="text-small text-ink-secondary">Belum ada dokumen SPJ diunggah.</p>
                    <ul v-else class="space-y-2">
                        <li v-for="d in panelData.documents" :key="d.id" class="item-surface flex flex-wrap items-center justify-between gap-2 p-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-ink">{{ d.title }}</p>
                                <p v-if="d.review_note" class="text-small text-ink-secondary">{{ d.review_note }}</p>
                            </div>
                            <StatusPill :status="d.review_status ?? 'pending'" />
                        </li>
                    </ul>
                </div>
                <div class="flex flex-wrap items-center gap-2 border-t border-border pt-4">
                    <Button v-if="panelData.can_approve" type="button" :disabled="processing" @click="approveSpj">
                        <BadgeCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                        {{ processing ? 'Memproses...' : 'Sahkan SPJ' }}
                    </Button>
                    <p v-if="!panelData.can_approve && !panelData.spj_approved_at" class="text-small text-ink-secondary">
                        SPJ dapat disahkan setelah daftar nominatif dibayar.
                    </p>
                </div>
            </template>

            <template v-else-if="panel?.key === 'beban-staf'">
                <EmptyState
                    v-if="!panelData.members.length"
                    bare
                    :icon="UsersRound"
                    title="Belum ada staf panitia"
                    description="Tim panitia kegiatan ini belum ditetapkan."
                />
                <div v-else class="overflow-x-auto rounded-inner border border-border">
                    <table class="w-full min-w-[560px] border-collapse text-left">
                        <thead>
                            <tr class="border-b border-border text-table-head text-ink-secondary">
                                <th class="px-3 py-2" scope="col">Nama</th>
                                <th class="px-3 py-2" scope="col">Posisi di Kegiatan Ini</th>
                                <th class="px-3 py-2 text-right" scope="col">Total Penugasan</th>
                                <th class="px-3 py-2" scope="col">Rincian</th>
                                <th class="px-3 py-2" scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in panelData.members" :key="m.user_id" class="border-b border-border last:border-b-0">
                                <td class="px-3 py-2 text-table-cell font-semibold text-ink">{{ m.name }}</td>
                                <td class="px-3 py-2 text-table-cell text-ink">{{ m.position_label }}</td>
                                <td class="px-3 py-2 text-right text-table-cell tabular-nums text-ink">{{ m.total }}</td>
                                <td class="px-3 py-2 text-small text-ink-secondary">
                                    Ketua {{ m.ketua }} · PJ {{ m.pj }} · Anggota {{ m.anggota }} · Keuangan {{ m.keuangan }}
                                </td>
                                <td class="px-3 py-2 text-small text-ink-secondary tabular-nums">
                                    {{ m.berjalan }} berjalan · {{ m.selesai }} selesai
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>

        <div v-else class="space-y-3">
            <AlertError v-if="panelError" :errors="[panelError]" />
            <div v-if="!panelError" class="text-body text-ink-muted">Data tidak tersedia.</div>
            <Button type="button" variant="secondary" size="sm" @click="loadPanel">Coba Lagi</Button>
        </div>
    </Modal>
</template>
