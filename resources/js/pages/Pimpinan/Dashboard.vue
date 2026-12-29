<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    Banknote,
    CalendarDays,
    ClipboardCheck,
    FileCheck2,
    GraduationCap,
    MapPin,
    ShieldCheck,
    Target,
    WalletCards,
} from '@lucide/vue';
import BarChart from '@/components/BarChart.vue';
import CardHeader from '@/components/CardHeader.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import StatCard from '@/components/StatCard.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatRupiah } from '@/lib/status';

type MacroSummary = {
    year: number;
    planned: number;
    ongoing: number;
    done: number;
    trained_total: number;
    trained_by_region: { region: string; total: number }[];
    budget_ceiling: number;
    budget_committed: number;
    budget_realized: number;
    absorption_pct: number | null;
    final_report_approved: number;
    spj_approved: number;
    spj_pct: number | null;
};

type PendingTte = {
    activity_id: number;
    activity_title: string;
    doc_type: string;
    doc_type_label: string;
    is_certificate: boolean;
    total: number;
};

type PendingDocumentReview = {
    activity_id: number;
    activity_title: string;
    total: number;
};

const props = withDefaults(
    defineProps<{
        stats: Record<string, number | null>;
        macro?: MacroSummary;
        pendingActivities: any[];
        pendingSelections?: any[];
        pendingEndorsements?: any[];
        pendingTte?: PendingTte[];
        pendingDocumentReviews?: PendingDocumentReview[];
        regionBreakdown?: any[];
        levelBreakdown?: any[];
        rtlStats?: any[];
    }>(),
    {
        macro: () => ({
            year: new Date().getFullYear(),
            planned: 0,
            ongoing: 0,
            done: 0,
            trained_total: 0,
            trained_by_region: [],
            budget_ceiling: 0,
            budget_committed: 0,
            budget_realized: 0,
            absorption_pct: null,
            final_report_approved: 0,
            spj_approved: 0,
            spj_pct: null,
        }),
        pendingSelections: () => [],
        pendingEndorsements: () => [],
        pendingTte: () => [],
        pendingDocumentReviews: () => [],
        regionBreakdown: () => [],
        levelBreakdown: () => [],
        rtlStats: () => [],
    },
);

const totalActivities = computed(() => props.macro.planned + props.macro.ongoing + props.macro.done);
const totalRtl = computed(() =>
    Math.max(1, props.rtlStats.reduce((sum, r) => sum + Number(r.total || 0), 0)),
);
const pctLabel = (value: number | null) => (value === null ? '-' : `${value}%`);

const pendingCounts = computed(() => {
    const activities = props.pendingActivities.length;
    const selections = props.pendingSelections.filter((p) => p.status === 'pending_approval').length;
    const endorsements = props.pendingEndorsements.length;
    const tte = props.pendingTte.reduce((sum, t) => sum + Number(t.total || 0), 0);
    const documents = props.pendingDocumentReviews.reduce((sum, d) => sum + Number(d.total || 0), 0);

    return { activities, selections, endorsements, tte, documents, total: activities + selections + endorsements + tte + documents };
});
</script>

<template>
    <Head title="Beranda Pimpinan" />
    <div class="dashboard-compact space-y-3">
        <PageHeader
            title="Beranda"
            :icon="ShieldCheck"
            description="Statistik makro balai."
        >
            <Link href="/pimpinan/persetujuan" :class="buttonVariants({ size: 'default' })">
                <ClipboardCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                Persetujuan
                <span
                    v-if="pendingCounts.total > 0"
                    class="rounded-pill bg-surface px-2 py-0.5 text-tag font-bold text-primary tabular-nums"
                >
                    {{ pendingCounts.total }}
                </span>
            </Link>
        </PageHeader>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
                label="Kegiatan Tahun Berjalan"
                :value="totalActivities"
                :detail="`Direncanakan ${macro.planned} · Berjalan ${macro.ongoing} · Selesai ${macro.done}`"
                :icon="CalendarDays"
            />
            <StatCard
                label="GTK Terlatih"
                :value="macro.trained_total"
                :detail="`Peserta lulus di ${macro.trained_by_region.length} kabupaten/kota · ${macro.year}`"
                :icon="GraduationCap"
            />
            <StatCard
                label="Serapan Anggaran"
                :value="pctLabel(macro.absorption_pct)"
                :detail="`Realisasi ${formatRupiah(macro.budget_realized)} dari pagu ${formatRupiah(macro.budget_ceiling)} · seluruh kegiatan`"
                :icon="WalletCards"
            />
            <StatCard
                label="Pengesahan SPJ"
                :value="pctLabel(macro.spj_pct)"
                :detail="`${macro.spj_approved} dari ${macro.final_report_approved} laporan akhir disahkan`"
                :icon="FileCheck2"
            />
        </section>

        <section id="anggaran" class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
            <Panel class="md:col-span-2">
                <div class="card-surface">
                    <CardHeader title="GTK Terlatih per Kabupaten/Kota" :icon="MapPin" />
                    <p v-if="!macro.trained_by_region.length" class="text-body text-ink-secondary">
                        Belum ada peserta lulus tahun ini.
                    </p>
                    <BarChart
                        v-else
                        title="Jumlah peserta lulus per kabupaten/kota"
                        :labels="macro.trained_by_region.map((r) => r.region)"
                        :values="macro.trained_by_region.map((r) => r.total)"
                    />
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader title="Status Laporan RTL" :icon="Target" />
                    <p v-if="!rtlStats.length" class="text-body text-ink-secondary">Belum ada data RTL.</p>
                    <div v-else class="space-y-3">
                        <ProgressBar
                            v-for="r in rtlStats"
                            :key="r.status"
                            :label="r.label ?? r.status"
                            :value="Number(r.total)"
                            :max="totalRtl"
                            :caption="`${r.total} laporan`"
                        />
                    </div>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader title="Sebaran Peserta per Jenjang" :icon="GraduationCap" />
                    <p v-if="!levelBreakdown.length" class="text-body text-ink-secondary">Belum ada data jenjang.</p>
                    <BarChart
                        v-else
                        title="Jumlah peserta per jenjang"
                        :labels="levelBreakdown.map((l) => l.level)"
                        :values="levelBreakdown.map((l) => Number(l.total))"
                        color="#0d9488"
                    />
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader title="Serapan Anggaran" :icon="Banknote" />
                    <div class="space-y-3">
                        <ProgressBar
                            label="Komitmen Berjalan"
                            :value="Number(stats.budget_committed ?? 0)"
                            :max="Math.max(1, Number(stats.budget_ceiling ?? 1))"
                            :caption="formatRupiah(Number(stats.budget_committed ?? 0))"
                        />
                        <ProgressBar
                            label="Pembayaran Cair"
                            :value="Number(stats.claims_paid ?? 0)"
                            :max="Math.max(1, Number(stats.budget_ceiling ?? 1))"
                            :caption="formatRupiah(Number(stats.claims_paid ?? 0))"
                        />
                    </div>
                </div>
            </Panel>
        </section>
    </div>
</template>
