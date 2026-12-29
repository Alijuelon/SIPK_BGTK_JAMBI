<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    CalendarRange,
    Eye,
    FileCheck2,
    FolderOpen,
    Hash,
    MapPin,
    Paperclip,
    Printer,
    UserRound,
    Users,
} from '@lucide/vue';
import type { TagTone } from '@/components/TagChip.vue';
import DetailItem from '@/components/DetailItem.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import PanitiaDocumentActions from '@/components/PanitiaDocumentActions.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatDateTime, dateKey } from '@/lib/date';
import { formatStatusLabel } from '@/lib/status';
import type { PanitiaActivity } from '@/components/PanitiaActivityCard.vue';

const props = defineProps<{
    activities: PanitiaActivity[];
    counts: Record<string, number>;
    filters: { peran: string; tahun: string; dari: string; sampai: string };
    years: number[];
    positions: { key: string; label: string }[];
}>();

const visit = (peran: string, tahun: string, dari: string, sampai: string) => {
    const query: Record<string, string> = {};
    if (peran) query.peran = peran;
    if (tahun) query.tahun = tahun;
    if (dari) query.dari = dari;
    if (sampai) query.sampai = sampai;
    router.get('/panitia/riwayat', query, { preserveState: true, replace: true });
};

const countOf = (key: string): number => props.counts[key || 'all'] ?? 0;

const peranOptions = computed(() => [
    { key: 'all', label: countOf('') > 0 ? `Semua Peran (${countOf('')})` : 'Semua Peran' },
    ...props.positions.map((position) => ({
        key: position.key,
        label: countOf(position.key) > 0 ? `${position.label} (${countOf(position.key)})` : position.label,
    })),
]);
const tahunOptions = computed(() => [
    { key: 'all', label: 'Semua Tahun' },
    ...props.years.map((year) => ({ key: String(year), label: String(year) })),
]);

const peran = computed({
    get: () => props.filters.peran || 'all',
    set: (value: string) => visit(value === 'all' ? '' : value, props.filters.tahun, props.filters.dari, props.filters.sampai),
});
const tahun = computed({
    get: () => props.filters.tahun || 'all',
    set: (value: string) => visit(props.filters.peran, value === 'all' ? '' : value, props.filters.dari, props.filters.sampai),
});

const updateDate = (key: 'dari' | 'sampai', value: string) =>
    visit(props.filters.peran, props.filters.tahun, key === 'dari' ? value : props.filters.dari, key === 'sampai' ? value : props.filters.sampai);

const clearFilters = () => visit('', '', '', '');
const hasFilters = computed(() => Boolean(props.filters.peran || props.filters.tahun || props.filters.dari || props.filters.sampai));

const roleTone: Record<string, TagTone> = {
    pj: 'rose',
    ketua: 'blue',
    keuangan: 'teal',
    anggota: 'amber',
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
    return Number.isNaN(parsed.getTime()) ? String(value) : dateFormat.format(parsed);
};

const dateRange = (a: PanitiaActivity): string => {
    if (!a.starts_at) return '-';
    return a.ends_at && a.ends_at !== a.starts_at
        ? `${fmtDate(a.starts_at)} – ${fmtDate(a.ends_at)}`
        : fmtDate(a.starts_at);
};

const detailOpen = ref(false);
const selected = ref<PanitiaActivity | null>(null);

const openDetail = (activity: PanitiaActivity) => {
    selected.value = activity;
    detailOpen.value = true;
};

const pdfUrl = (a: PanitiaActivity): string => `/panitia/riwayat/${a.id}/pdf?peran=${a.position}`;

const finalReportLabels: Record<string, string> = {
    '': 'Belum diajukan',
    draft: 'Draf',
    submitted: 'Diajukan',
    revision: 'Perlu revisi',
    internally_approved: 'Disetujui internal',
    approved: 'Disahkan',
};

const summaryRows = computed(() => {
    const a = selected.value;
    if (!a) return [];
    const validAttendance = Math.max(0, a.attendance_total - a.pending_attendance);
    const canViewParticipants = ['pj', 'ketua', 'anggota'].includes(a.position);
    const canViewFinance = ['pj', 'ketua', 'keuangan'].includes(a.position);
    const rows: { label: string; value: string }[] = [];

    if (canViewParticipants) {
        rows.push({
            label: 'Pendaftar',
            value: `${a.applicants_count} pendaftar · ${a.selected_count} terpilih`,
        });
    }
    rows.push({
        label: 'Kelulusan',
        value: `${a.passed_count} lulus · ${a.failed_count} tidak lulus · ${a.graduation_finalized ? 'sudah final' : 'belum final'}`,
    });
    if (canViewParticipants) {
        rows.push({
            label: 'Kelas & Presensi',
            value: `${a.sessions_count} sesi · ${validAttendance}/${a.attendance_total} presensi tervalidasi`,
        });
    }
    rows.push({
        label: 'Laporan Akhir',
        value: finalReportLabels[a.final_report_status] ?? (a.final_report_status || 'Belum diajukan'),
    });
    if (canViewFinance) {
        rows.push({
            label: 'Klaim & Nominatif',
            value: `${a.verified_claims} terverifikasi · ${a.draft_claims} draf · nominatif ${a.nominative_status ? formatStatusLabel(a.nominative_status) : 'belum dibuat'}`,
        });
        rows.push({
            label: 'Pengesahan SPJ',
            value: a.spj_approved_at ? `Disahkan ${formatDateTime(a.spj_approved_at)}` : 'Belum disahkan',
        });
    }

    return rows;
});
</script>

<template>
    <Head title="Riwayat Kegiatan" />
    <div>
        <PageHeader
            title="Riwayat Kegiatan"
            :icon="FileCheck2"
            description="Arsip penugasan panitia pada kegiatan selesai dan diarsipkan."
        />

        <Panel class="mb-3">
            <div class="card-surface">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-card-title font-bold text-ink">Saring riwayat</h2>
                        <p class="mt-0.5 text-small text-ink-secondary">Pilih peran dan waktu pelaksanaan.</p>
                    </div>
                    <Button v-if="hasFilters" type="button" variant="ghost" size="sm" @click="clearFilters">Hapus filter</Button>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <FormField label="Peran kepanitiaan" for-id="riwayat-peran">
                    <Select v-model="peran">
                        <SelectTrigger id="riwayat-peran" class="w-full">
                            <SelectValue placeholder="Semua Peran" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="option in peranOptions" :key="option.key" :value="option.key">
                                {{ option.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField v-if="props.years.length" label="Tahun kegiatan" for-id="riwayat-tahun">
                    <Select v-model="tahun">
                        <SelectTrigger id="riwayat-tahun" class="w-full">
                            <SelectValue placeholder="Semua Tahun" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="option in tahunOptions" :key="option.key" :value="option.key">
                                {{ option.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </FormField>
                <FormField label="Mulai tanggal" for-id="riwayat-dari">
                    <input id="riwayat-dari" type="date" :value="props.filters.dari" class="min-h-11 w-full rounded-input border border-input-border bg-surface px-3 text-ink focus-visible:outline-primary" @change="updateDate('dari', ($event.target as HTMLInputElement).value)" />
                </FormField>
                <FormField label="Sampai tanggal" for-id="riwayat-sampai">
                    <input id="riwayat-sampai" type="date" :value="props.filters.sampai" class="min-h-11 w-full rounded-input border border-input-border bg-surface px-3 text-ink focus-visible:outline-primary" @change="updateDate('sampai', ($event.target as HTMLInputElement).value)" />
                </FormField>
                </div>
                <p v-if="props.activities.length" class="mt-4 flex items-center gap-2 border-t border-border pt-3 text-small text-ink-secondary" aria-live="polite">
                    <CalendarRange class="size-4 shrink-0 text-primary" stroke-width="1.75" aria-hidden="true" />
                    {{ props.activities.length }} kegiatan ditemukan
                </p>
            </div>
        </Panel>

        <Panel v-if="props.activities.length">
            <div class="card-surface">
                <ul class="divide-y divide-border">
                    <li
                        v-for="activity in props.activities"
                        :key="`${activity.position}-${activity.id}`"
                        class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <TagChip :tone="roleTone[activity.position] ?? 'slate'">
                                    {{ activity.position_label }}
                                </TagChip>
                                <StatusPill :label="activity.status_label" />
                            </div>
                            <p class="mt-1.5 font-semibold break-words text-ink">
                                {{ activity.title }}
                            </p>
                            <p class="mt-0.5 text-small text-ink-secondary">
                                {{ activity.code ?? '-' }} · {{ dateRange(activity) }}
                                · {{ activity.location || '-' }} ({{ activity.mode }})
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <Button type="button" variant="secondary" size="sm" @click="openDetail(activity)">
                                <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Detail
                            </Button>
                            <PanitiaDocumentActions :activity="activity" />
                        </div>
                    </li>
                </ul>
            </div>
        </Panel>
        <EmptyState
            v-else
            title="Belum ada riwayat kegiatan"
            description="Kegiatan yang telah selesai atau diarsipkan akan tersimpan permanen di sini."
            :icon="FileCheck2"
        />

        <Modal
            :open="detailOpen"
            :title="selected?.title ?? 'Detail Kegiatan'"
            :description="
                selected
                    ? `${selected.code ?? '-'} · ${selected.position_label} · ${selected.status_label}`
                    : undefined
            "
            class="max-w-3xl"
            @update:open="detailOpen = $event"
        >
            <div v-if="selected" class="space-y-4">
                <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                    <DetailItem label="Kode Kegiatan" :value="selected.code ?? '-'" :icon="Hash" />
                    <DetailItem label="Peran" :value="selected.position_label" :icon="UserRound" />
                    <DetailItem label="Pelaksanaan" :value="dateRange(selected)" :icon="CalendarDays" />
                    <DetailItem
                        label="Lokasi & Moda"
                        :value="`${selected.location || '-'} · ${selected.mode || '-'}`"
                        :icon="MapPin"
                    />
                    <DetailItem label="Kuota" :value="`${selected.quota} peserta`" :icon="Users" />
                    <DetailItem label="Tahun Anggaran" :value="selected.fiscal_year ?? '-'" :icon="CalendarDays" />
                    <DetailItem
                        label="Surat Tugas"
                        :value="selected.nomor_st ? `${selected.nomor_st} · ${fmtDate(selected.tgl_st)}` : '-'"
                        :icon="FolderOpen"
                    />
                </dl>

                <section>
                    <h3 class="mb-2 text-card-title text-ink">Ringkasan Pelaksanaan</h3>
                    <dl class="divide-y divide-border rounded-inner border border-border text-body">
                        <div
                            v-for="row in summaryRows"
                            :key="row.label"
                            class="grid gap-1 px-3 py-2.5 sm:grid-cols-[180px_1fr] sm:gap-3"
                        >
                            <dt class="text-ink-secondary">{{ row.label }}</dt>
                            <dd class="font-medium break-words text-ink">{{ row.value }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <template #footer>
                <a
                    v-if="selected?.file_st_url"
                    :href="selected.file_st_url"
                    target="_blank"
                    rel="noopener"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <Paperclip class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Unduh Surat Tugas
                </a>
                <a
                    v-if="selected"
                    :href="pdfUrl(selected)"
                    target="_blank"
                    rel="noopener"
                    :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                >
                    <Printer class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Cetak PDF
                </a>
                <Button type="button" size="sm" @click="detailOpen = false">Tutup</Button>
            </template>
        </Modal>
    </div>
</template>
