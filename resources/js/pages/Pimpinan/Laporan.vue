<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    CalendarDays,
    Download,
    FileSpreadsheet,
    FileText,
    Filter,
    GraduationCap,
    MapPin,
    Search,
    WalletCards,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatRupiah } from '@/lib/status';

type Filters = { region: string; level: string; date_from: string; date_to: string };

const props = withDefaults(
    defineProps<{
        filters?: Filters;
        filterOptions?: { regions: string[]; levels: string[] };
        stats: Record<string, number | null>;
        activityReports?: any[];
    }>(),
    {
        filters: () => ({ region: '', level: '', date_from: '', date_to: '' }),
        filterOptions: () => ({ regions: [], levels: [] }),
        activityReports: () => [],
    },
);

const region = ref(props.filters.region ?? '');
const level = ref(props.filters.level ?? '');
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');

const query = computed(() => {
    const q: Record<string, string> = {};
    if (region.value) q.region = region.value;
    if (level.value) q.level = level.value;
    if (dateFrom.value) q.date_from = dateFrom.value;
    if (dateTo.value) q.date_to = dateTo.value;
    return q;
});

const exportUrl = (path: string) => {
    const qs = new URLSearchParams(query.value).toString();
    return qs ? `${path}?${qs}` : path;
};

const applyFilter = () => router.get('/pimpinan/laporan', query.value, { preserveScroll: true, preserveState: true, replace: true });
</script>

<template>
    <Head title="Laporan Pimpinan" />
    <div class="dashboard-compact space-y-3">
        <PageHeader
            title="Laporan Pimpinan"
            :icon="FileSpreadsheet"
            description="Laporan per kegiatan sesuai filter wilayah, jenjang, dan periode."
            back-href="/pimpinan"
            back-label="Kembali ke Dashboard"
        />

        <Panel>
            <div class="card-surface">
                <CardHeader title="Filter Laporan" :icon="Filter" subtitle="Filter wilayah, jenjang, dan periode kegiatan untuk laporan dan ekspor." />
                <form class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end" @submit.prevent="applyFilter">
                    <FormField label="Wilayah" for-id="filter-region">
                        <InputIcon :icon="MapPin">
                            <select id="filter-region" v-model="region" class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink">
                                <option value="">Semua wilayah</option>
                                <option v-for="r in filterOptions.regions" :key="r" :value="r">{{ r }}</option>
                            </select>
                        </InputIcon>
                    </FormField>
                    <FormField label="Jenjang" for-id="filter-level">
                        <InputIcon :icon="GraduationCap">
                            <select id="filter-level" v-model="level" class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink">
                                <option value="">Semua jenjang</option>
                                <option v-for="l in filterOptions.levels" :key="l" :value="l">{{ l }}</option>
                            </select>
                        </InputIcon>
                    </FormField>
                    <FormField label="Mulai" for-id="filter-from">
                        <Input id="filter-from" v-model="dateFrom" type="date" :icon="CalendarDays" />
                    </FormField>
                    <FormField label="Sampai" for-id="filter-to">
                        <Input id="filter-to" v-model="dateTo" type="date" :icon="CalendarDays" />
                    </FormField>
                    <div class="flex flex-wrap gap-2">
                        <Button type="submit">
                            <Search class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Terapkan
                        </Button>
                        <a :href="exportUrl('/pimpinan/laporan/export')" :class="buttonVariants({ variant: 'secondary', size: 'default' })">
                            <Download class="size-4" stroke-width="1.75" aria-hidden="true" /> CSV
                        </a>
                        <a :href="exportUrl('/pimpinan/laporan/pdf')" :class="buttonVariants({ variant: 'secondary', size: 'default' })">
                            <FileText class="size-4" stroke-width="1.75" aria-hidden="true" />
                            PDF
                        </a>
                    </div>
                </form>
            </div>
        </Panel>

        <section class="grid gap-3 sm:grid-cols-3">
            <StatCard label="Peserta Lulus" :value="stats.passed_participants ?? 0" :detail="`Dari ${stats.total_participants ?? 0} pendaftar · ${stats.total_activities ?? 0} kegiatan`" :icon="GraduationCap" />
            <StatCard label="Realisasi Cair" :value="formatRupiah(Number(stats.claims_paid ?? 0))" :detail="`Komitmen: ${formatRupiah(Number(stats.budget_committed ?? 0))}`" :icon="WalletCards" />
            <StatCard label="Pagu Kegiatan" :value="formatRupiah(Number(stats.budget_ceiling ?? 0))" detail="Total pagu sesuai filter" :icon="FileSpreadsheet" />
        </section>

        <Panel id="laporan">
            <div class="card-surface">
                <CardHeader title="Laporan per Kegiatan" :icon="FileSpreadsheet" :subtitle="`${activityReports.length} kegiatan sesuai filter`" />
                <EmptyState v-if="!activityReports.length" bare :icon="CalendarDays" title="Belum ada kegiatan" description="Ubah filter atau tunggu kegiatan dibuat." />
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-small">
                        <thead>
                            <tr class="border-b border-border text-ink-secondary">
                                <th class="px-3 py-2">Kegiatan</th>
                                <th class="px-3 py-2">Wilayah</th>
                                <th class="px-3 py-2">Jenjang</th>
                                <th class="px-3 py-2">Status</th>
                                <th class="px-3 py-2 text-right">Pendaftar</th>
                                <th class="px-3 py-2 text-right">Lulus</th>
                                <th class="px-3 py-2 text-right">Presensi</th>
                                <th class="px-3 py-2 text-right">Pagu</th>
                                <th class="px-3 py-2 text-right">Realisasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in activityReports" :key="row.id" class="border-b border-border last:border-0">
                                <td class="px-3 py-2 font-semibold text-ink">{{ row.title }}</td>
                                <td class="px-3 py-2 text-ink-secondary">{{ row.region ?? '-' }}</td>
                                <td class="px-3 py-2 text-ink-secondary">{{ row.level ?? '-' }}</td>
                                <td class="px-3 py-2"><StatusPill :status="row.status" /></td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ row.participants }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ row.passed }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ row.avg_attendance ?? '-' }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ formatRupiah(row.budget_ceiling) }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ formatRupiah(row.budget_realized) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </Panel>
    </div>
</template>
