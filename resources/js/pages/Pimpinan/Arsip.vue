<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    Archive,
    CalendarDays,
    Download,
    Eye,
    FileCheck2,
    FileSpreadsheet,
    FileText,
    FolderArchive,
    Search,
    UsersRound,
} from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DetailItem from '@/components/DetailItem.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import StatusPill from '@/components/StatusPill.vue';
import TaskCard from '@/components/TaskCard.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatRupiah } from '@/lib/status';
import { dateKey } from '@/lib/date';

type CompletedActivity = {
    id: number;
    code: string | null;
    title: string;
    status: string;
    status_label: string;
    work_team: string;
    ketua: string;
    starts_at: string | null;
    ends_at: string | null;
    archived_at: string | null;
    final_report_approved: boolean;
    spj_approved: boolean;
    panitia: { name: string; position_label: string }[];
};

type Bundle = {
    id: number;
    document_number: string;
    archive_number: string | null;
    classification_code: string | null;
    verification_status: string | null;
    verification_note: string | null;
    archived_at: string | null;
    activity_code: string | null;
    activity_title: string;
};

const props = withDefaults(
    defineProps<{
        completedActivities?: CompletedActivity[];
        bundles?: Bundle[];
        filterOptions?: { regions: string[]; levels: string[] };
    }>(),
    {
        completedActivities: () => [],
        bundles: () => [],
        filterOptions: () => ({ regions: [], levels: [] }),
    },
);

const detail = ref<CompletedActivity | null>(null);
const previewSrc = ref<string | null>(null);
const previewOpen = ref(false);

const openPreview = (activity: CompletedActivity) => {
    detail.value = null;
    previewSrc.value = `/kegiatan/${activity.id}/laporan-akhir/pratinjau`;
    previewOpen.value = true;
};

const formatDate = (value: string | null): string => dateKey(value) || '-';

// Popup Laporan & Ekspor
const reportOpen = ref(false);
const region = ref('');
const level = ref('');
const dateFrom = ref('');
const dateTo = ref('');
const reportQuery = computed(() => {
    const q = new URLSearchParams();
    if (region.value) q.set('region', region.value);
    if (level.value) q.set('level', level.value);
    if (dateFrom.value) q.set('date_from', dateFrom.value);
    if (dateTo.value) q.set('date_to', dateTo.value);
    return q.toString();
});
const reportUrl = (path: string) => (reportQuery.value ? `${path}?${reportQuery.value}` : path);

type ReportPreview = {
    stats: Record<string, number>;
    activityReports: {
        id: number;
        title: string;
        region: string | null;
        level: string | null;
        status: string;
        participants: number;
        passed: number;
        budget_ceiling: number;
        budget_realized: number;
    }[];
};
const reportPreview = ref<ReportPreview | null>(null);
const reportLoading = ref(false);
let reportTimer: ReturnType<typeof setTimeout> | null = null;
let reportController: AbortController | null = null;

watch(
    [reportOpen, region, level, dateFrom, dateTo],
    ([open]) => {
        if (!open) return;
        if (reportTimer) clearTimeout(reportTimer);
        reportTimer = setTimeout(async () => {
            reportController?.abort();
            reportController = new AbortController();
            reportLoading.value = true;
            try {
                const res = await fetch(reportUrl('/pimpinan/laporan/pratinjau'), {
                    headers: { Accept: 'application/json' },
                    signal: reportController.signal,
                });
                if (res.ok) reportPreview.value = await res.json();
            } catch {
                // abaikan pembatalan permintaan
            } finally {
                reportLoading.value = false;
            }
        }, 350);
    },
    { immediate: true },
);

// Popup Bundel Arsip
const bundleOpen = ref(false);
const bundleStatus = ref('');
const bundleSearch = ref('');
const filteredBundles = computed(() => {
    const keyword = bundleSearch.value.trim().toLowerCase();
    return props.bundles.filter((b) => {
        const status = b.verification_status ?? 'pending';
        if (bundleStatus.value && status !== bundleStatus.value) return false;
        if (!keyword) return true;
        return `${b.archive_number ?? ''} ${b.document_number} ${b.activity_code ?? ''} ${b.activity_title}`
            .toLowerCase()
            .includes(keyword);
    });
});
</script>

<template>
    <Head title="Rekapitulasi Pimpinan" />
    <div class="dashboard-compact space-y-3">
        <PageHeader
            title="Rekapitulasi"
            :icon="Archive"
            description="Kegiatan selesai, laporan akhir, dan arsipnya."
        >
            <Button type="button" variant="secondary" size="sm" @click="reportOpen = true">
                <FileSpreadsheet class="size-4" stroke-width="1.75" aria-hidden="true" />
                Laporan &amp; Ekspor
            </Button>
            <Button type="button" variant="secondary" size="sm" @click="bundleOpen = true">
                <FolderArchive class="size-4" stroke-width="1.75" aria-hidden="true" />
                Bundel Arsip
            </Button>
        </PageHeader>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Kegiatan Selesai"
                    :icon="FileCheck2"
                    :subtitle="`${props.completedActivities.length} kegiatan selesai/diarsipkan`"
                />
                <EmptyState
                    v-if="!props.completedActivities.length"
                    bare
                    :icon="Archive"
                    title="Belum ada kegiatan selesai"
                    description="Kegiatan yang sudah selesai atau diarsipkan akan tampil di sini."
                />
                <div v-else class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <TaskCard
                        v-for="c in props.completedActivities"
                        :key="c.id"
                        :title="c.title"
                        :description="`${c.code ?? '-'} · Tim Kerja: ${c.work_team}`"
                        :tags="[{ label: c.status_label, tone: c.status === 'archived' ? 'slate' : 'green' }]"
                    >
                        <p class="flex items-center gap-1.5 text-small text-ink-secondary">
                            <CalendarDays class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            <span class="tabular-nums">{{ formatDate(c.starts_at) }} s.d. {{ formatDate(c.ends_at) }}</span>
                        </p>
                        <p class="text-small text-ink-secondary">Ketua: <span class="font-semibold text-ink">{{ c.ketua }}</span></p>
                        <template #footer>
                            <button
                                type="button"
                                :class="[buttonVariants({ variant: 'secondary', size: 'sm' }), 'ml-auto']"
                                @click="detail = c"
                            >
                                Lihat Detail
                            </button>
                        </template>
                    </TaskCard>
                </div>
            </div>
        </Panel>

        <Modal
            :open="detail !== null"
            :title="detail?.title"
            :description="detail ? `${detail.code ?? '-'} · Tim Kerja: ${detail.work_team}` : undefined"
            @update:open="(open) => { if (!open) detail = null }"
        >
            <dl v-if="detail" class="grid gap-3 sm:grid-cols-2">
                <DetailItem label="Status" :value="detail.status_label" :icon="FileCheck2" />
                <DetailItem label="Ketua Panitia" :value="detail.ketua" :icon="UsersRound" />
                <DetailItem
                    label="Pelaksanaan"
                    :value="`${formatDate(detail.starts_at)} s.d. ${formatDate(detail.ends_at)}`"
                    :icon="CalendarDays"
                />
                <DetailItem
                    label="Laporan Akhir"
                    :value="detail.final_report_approved ? 'Disahkan' : 'Belum disahkan'"
                    :icon="FileText"
                />
                <DetailItem
                    label="SPJ"
                    :value="detail.spj_approved ? 'Disahkan' : 'Belum disahkan'"
                    :icon="FileCheck2"
                />
                <DetailItem
                    label="Diarsipkan"
                    :value="detail.archived_at ? formatDate(detail.archived_at) : '-'"
                    :icon="Archive"
                />
            </dl>
            <div v-if="detail" class="mt-4">
                <p class="mb-2 text-small font-semibold text-ink">Tim Panitia</p>
                <p v-if="!detail.panitia?.length" class="text-small text-ink-secondary">Belum ada penugasan panitia.</p>
                <ul v-else class="grid gap-1.5 sm:grid-cols-2">
                    <li
                        v-for="p in detail.panitia"
                        :key="`${p.position_label}-${p.name}`"
                        class="item-surface flex items-center justify-between gap-2 px-3 py-2 text-small"
                    >
                        <span class="min-w-0 font-medium text-ink">{{ p.name }}</span>
                        <span class="shrink-0 text-ink-secondary">{{ p.position_label }}</span>
                    </li>
                </ul>
            </div>
            <template #footer>
                <template v-if="detail?.final_report_approved">
                    <button
                        type="button"
                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                        @click="openPreview(detail)"
                    >
                        <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Pratinjau
                    </button>
                    <a
                        :href="`/kegiatan/${detail.id}/laporan-akhir`"
                        :class="[buttonVariants({ variant: 'secondary', size: 'sm' }), 'text-primary']"
                    >
                        <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Unduh Laporan Akhir
                    </a>
                </template>
                <Link
                    v-else-if="detail"
                    :href="`/kegiatan/${detail.id}/kelulusan#laporan-akhir`"
                    :class="buttonVariants({ variant: 'ghost', size: 'sm' })"
                >
                    <FileCheck2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Lihat Laporan
                </Link>
            </template>
        </Modal>

        <Modal
            v-model:open="reportOpen"
            title="Laporan & Ekspor"
            description="Pilih filter, pratinjau diperbarui otomatis."
            class="max-w-3xl"
        >
            <div class="grid gap-3 sm:grid-cols-2">
                <FormField label="Wilayah" for-id="report-region">
                    <select id="report-region" v-model="region" class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink">
                        <option value="">Semua wilayah</option>
                        <option v-for="r in props.filterOptions.regions" :key="r" :value="r">{{ r }}</option>
                    </select>
                </FormField>
                <FormField label="Jenjang" for-id="report-level">
                    <select id="report-level" v-model="level" class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink">
                        <option value="">Semua jenjang</option>
                        <option v-for="l in props.filterOptions.levels" :key="l" :value="l">{{ l }}</option>
                    </select>
                </FormField>
                <FormField label="Dari tanggal" for-id="report-from">
                    <Input id="report-from" v-model="dateFrom" type="date" :icon="CalendarDays" />
                </FormField>
                <FormField label="Sampai tanggal" for-id="report-to">
                    <Input id="report-to" v-model="dateTo" type="date" :icon="CalendarDays" />
                </FormField>
            </div>

            <div class="mt-4 rounded-inner border border-border p-3" aria-live="polite">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <p class="text-small font-semibold text-ink">Pratinjau</p>
                    <span v-if="reportLoading" class="text-small text-ink-muted" role="status">Memuat...</span>
                </div>
                <template v-if="reportPreview">
                    <div class="mb-3 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-inner bg-surface-soft p-2">
                            <p class="text-small text-ink-secondary">Kegiatan</p>
                            <p class="text-body font-semibold tabular-nums text-ink">{{ reportPreview.stats.total_activities ?? 0 }}</p>
                        </div>
                        <div class="rounded-inner bg-surface-soft p-2">
                            <p class="text-small text-ink-secondary">Peserta lulus</p>
                            <p class="text-body font-semibold tabular-nums text-ink">{{ reportPreview.stats.passed_participants ?? 0 }}</p>
                        </div>
                        <div class="rounded-inner bg-surface-soft p-2">
                            <p class="text-small text-ink-secondary">Pagu</p>
                            <p class="text-body font-semibold tabular-nums text-ink">{{ formatRupiah(Number(reportPreview.stats.budget_ceiling ?? 0)) }}</p>
                        </div>
                    </div>
                    <p v-if="!reportPreview.activityReports.length" class="text-small text-ink-secondary">Tidak ada kegiatan sesuai filter.</p>
                    <div v-else class="max-h-56 overflow-auto rounded-inner border border-border">
                        <table class="w-full text-left text-small">
                            <thead class="sticky top-0 bg-surface-soft">
                                <tr class="text-ink-secondary">
                                    <th class="px-2.5 py-1.5">Kegiatan</th>
                                    <th class="px-2.5 py-1.5 text-right">Pendaftar</th>
                                    <th class="px-2.5 py-1.5 text-right">Lulus</th>
                                    <th class="px-2.5 py-1.5 text-right">Pagu</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in reportPreview.activityReports" :key="row.id" class="border-t border-border">
                                    <td class="px-2.5 py-1.5 font-medium text-ink">
                                        {{ row.title }}
                                        <span class="block text-ink-muted">{{ row.region ?? '-' }} · {{ row.level ?? '-' }}</span>
                                    </td>
                                    <td class="px-2.5 py-1.5 text-right tabular-nums">{{ row.participants }}</td>
                                    <td class="px-2.5 py-1.5 text-right tabular-nums">{{ row.passed }}</td>
                                    <td class="px-2.5 py-1.5 text-right tabular-nums">{{ formatRupiah(row.budget_ceiling) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>

            <template #footer>
                <a :href="reportUrl('/pimpinan/laporan/export')" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">
                    <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Unduh CSV
                </a>
                <a :href="reportUrl('/pimpinan/laporan/pdf')" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">
                    <FileText class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Unduh PDF
                </a>
            </template>
        </Modal>

        <Modal
            v-model:open="bundleOpen"
            title="Bundel Arsip"
            description="Daftar bundel arsip kegiatan."
            class="max-w-3xl"
        >
            <div class="mb-3 grid gap-2 sm:grid-cols-[1fr_auto]">
                <Input
                    v-model="bundleSearch"
                    placeholder="Cari nomor atau kegiatan"
                    aria-label="Cari bundel arsip"
                    :icon="Search"
                />
                <select
                    v-model="bundleStatus"
                    aria-label="Filter status verifikasi"
                    class="h-11 rounded-input border border-input-border bg-surface px-3 text-body text-ink"
                >
                    <option value="">Semua status</option>
                    <option value="pending">Belum diverifikasi</option>
                    <option value="verified">Terverifikasi</option>
                    <option value="revision">Perlu perbaikan</option>
                </select>
            </div>
            <EmptyState
                v-if="!filteredBundles.length"
                bare
                :icon="FolderArchive"
                title="Tidak ada bundel arsip"
                description="Ubah filter atau tunggu kegiatan diarsipkan."
            />
            <ul v-else class="space-y-2">
                <li
                    v-for="b in filteredBundles"
                    :key="b.id"
                    class="item-surface flex flex-wrap items-center justify-between gap-2 p-3"
                >
                    <div class="min-w-0">
                        <p class="font-semibold text-ink">{{ b.archive_number ?? b.document_number }}</p>
                        <p class="text-small text-ink-secondary">{{ b.activity_code }} · {{ b.activity_title }}</p>
                        <p v-if="b.verification_note" class="text-small text-tag-amber-text">Catatan: {{ b.verification_note }}</p>
                    </div>
                    <StatusPill :status="b.verification_status ?? 'pending'" />
                </li>
            </ul>
        </Modal>

        <PdfPreviewModal
            v-model:open="previewOpen"
            :src="previewSrc"
            title="Pratinjau Laporan Akhir"
        />
    </div>
</template>
