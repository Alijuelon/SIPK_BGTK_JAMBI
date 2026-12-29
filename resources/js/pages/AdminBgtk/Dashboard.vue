<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, Bell, CalendarDays, ChartColumn, CircleCheck, ClipboardList, Clock, Eye, GraduationCap, LayoutDashboard, Layers3, ListChecks, Megaphone, Plus, Settings2, Users } from '@lucide/vue';
import BarChart from '@/components/BarChart.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';

type ChartData = { labels: string[]; values: number[] };

const props = withDefaults(
    defineProps<{
        stats: Record<string, number>;
        actions?: { key: string; label: string; count: number; href: string }[];
        activities: any[];
        charts?: {
            activityStatus: ChartData;
            applicantsByActivity: ChartData;
            levelBreakdown: ChartData;
        };
    }>(),
    {
        charts: () => ({
            activityStatus: { labels: [], values: [] },
            applicantsByActivity: { labels: [], values: [] },
            levelBreakdown: { labels: [], values: [] },
        }),
    },
);

const metrics = [
    { key: 'activities', label: 'Total Kegiatan', detail: 'Seluruh usulan & berjalan', icon: CalendarDays },
    { key: 'open_activities', label: 'Kegiatan Dibuka', detail: 'Menerima pendaftaran GTK', icon: CircleCheck },
    { key: 'pending_approval', label: 'Menunggu Persetujuan', detail: 'Dalam antrean pimpinan', icon: Clock },
    { key: 'applications', label: 'Total Pendaftar', detail: 'Akumulasi peserta', icon: Users },
];

const quickMenus = [
    { label: 'Kelola Kegiatan', href: '/admin-bgtk/activities', icon: Settings2 },
    { label: 'Monitoring', href: '/admin-bgtk/monitoring', icon: ArrowRight },
    { label: 'Pengumuman', href: '/admin-bgtk/announcements', icon: Megaphone },
];
</script>

<template>
    <Head title="Dashboard Admin BGTK" />
    <div class="dashboard-compact space-y-3">
        <PageHeader
            title="Dashboard Admin BGTK"
            :icon="LayoutDashboard"
            description="Kelola program kegiatan dan pantau pelaksanaan peserta."
        >
            <Link
                href="/admin-bgtk/activities/create"
                class="inline-flex min-h-11 items-center gap-2 rounded-pill bg-primary px-5 text-body font-semibold text-primary-foreground shadow-item transition hover:bg-primary/90"
            >
                <Plus class="size-4" stroke-width="1.75" />
                Buat Kegiatan
            </Link>
        </PageHeader>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Ringkasan Kegiatan"
                    :icon="ClipboardList"
                    subtitle="Angka utama program kegiatan dan peserta."
                />
                <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        v-for="metric in metrics"
                        :key="metric.key"
                        class="rounded-inner border border-border bg-surface-soft p-3"
                    >
                        <dt class="flex items-center gap-1.5 text-small font-medium text-ink-secondary">
                            <component :is="metric.icon" class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            {{ metric.label }}
                        </dt>
                        <dd class="mt-1 text-stat tabular-nums text-ink">
                            {{ props.stats[metric.key] ?? 0 }}
                        </dd>
                        <dd class="text-small text-ink-muted">{{ metric.detail }}</dd>
                    </div>
                </dl>
            </div>
        </Panel>

        <section class="grid gap-3 lg:grid-cols-3">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Status Kegiatan" :icon="ChartColumn" />
                    <p v-if="!props.charts.activityStatus.labels.length" class="text-body text-ink-secondary">Belum ada kegiatan.</p>
                    <BarChart
                        v-else
                        title="Jumlah kegiatan per status"
                        :labels="props.charts.activityStatus.labels"
                        :values="props.charts.activityStatus.values"
                    />
                </div>
            </Panel>
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Pendaftar per Kegiatan" :icon="Layers3" />
                    <p v-if="!props.charts.applicantsByActivity.labels.length" class="text-body text-ink-secondary">Belum ada pendaftar.</p>
                    <BarChart
                        v-else
                        title="Jumlah pendaftar tiap kegiatan (8 teratas)"
                        :labels="props.charts.applicantsByActivity.labels"
                        :values="props.charts.applicantsByActivity.values"
                        color="#0d9488"
                    />
                </div>
            </Panel>
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Sebaran Peserta per Jenjang" :icon="GraduationCap" />
                    <p v-if="!props.charts.levelBreakdown.labels.length" class="text-body text-ink-secondary">Belum ada data jenjang.</p>
                    <BarChart
                        v-else
                        title="Jumlah peserta per jenjang"
                        :labels="props.charts.levelBreakdown.labels"
                        :values="props.charts.levelBreakdown.values"
                    />
                </div>
            </Panel>
        </section>

        <section class="grid gap-3 lg:grid-cols-[0.9fr_1.1fr]">
            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="Tindakan & Akses Cepat"
                        :icon="ListChecks"
                        subtitle="Hal yang perlu ditindaklanjuti dan menu operasional."
                    />

                    <div class="space-y-2">
                        <Link
                            v-for="action in props.actions ?? []"
                            :key="action.key"
                            :href="action.href"
                            class="item-surface flex items-center justify-between gap-2 p-3 text-body text-ink transition hover:bg-surface-soft"
                        >
                            <span class="flex min-w-0 items-center gap-1.5 font-semibold">
                                <Bell class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ action.label }}
                            </span>
                            <span class="rounded-pill bg-tag-blue-bg px-2.5 py-1 text-tag text-tag-blue-text">
                                {{ action.count }}
                            </span>
                        </Link>
                        <p
                            v-if="!(props.actions ?? []).length"
                            class="rounded-inner border border-border bg-surface px-3 py-2 text-body text-ink-secondary"
                        >
                            Tidak ada tindakan tertunda saat ini.
                        </p>
                    </div>

                    <div class="mt-3 space-y-2 border-t border-border pt-3">
                        <Link
                            v-for="item in quickMenus"
                            :key="item.href"
                            :href="item.href"
                            class="item-surface flex min-h-11 items-center justify-between rounded-button px-3.5 py-2.5 text-button font-semibold text-ink transition hover:bg-surface-soft"
                        >
                            <span class="flex items-center gap-2.5">
                                <component :is="item.icon" class="size-4 text-primary" stroke-width="1.75" />
                                {{ item.label }}
                            </span>
                            <ArrowRight class="size-4 text-primary" stroke-width="1.75" />
                        </Link>
                    </div>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader title="Daftar Kegiatan Terbaru" :icon="CalendarDays">
                        <template #actions>
                            <Link
                                href="/admin-bgtk/activities"
                                class="inline-flex min-h-11 items-center gap-1 rounded-pill border border-border bg-surface px-4 text-small font-semibold text-primary"
                            >
                                Semua Kegiatan
                                <ArrowRight class="size-3.5" stroke-width="1.75" />
                            </Link>
                        </template>
                    </CardHeader>

                    <EmptyState
                        v-if="!props.activities.length"
                        bare
                        :icon="CalendarDays"
                        title="Belum ada kegiatan"
                        description="Mulai dengan membuat kegiatan baru."
                    />

                    <div
                        v-else
                        class="overflow-hidden rounded-inner border border-border bg-surface"
                    >
                        <div class="hidden sm:block">
                            <table class="w-full text-left">
                                <thead class="border-b border-border text-table-head text-ink-secondary">
                                    <tr>
                                        <th class="px-4 py-3 text-table-head text-ink-secondary">Judul Kegiatan</th>
                                        <th class="px-4 py-3 text-table-head text-ink-secondary">Status</th>
                                        <th class="px-4 py-3 text-table-head text-ink-secondary">Persetujuan</th>
                                        <th class="px-4 py-3 text-right text-table-head text-ink-secondary">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="a in props.activities"
                                        :key="a.id"
                                        class="border-b border-border transition-colors last:border-0 hover:bg-surface-soft"
                                    >
                                        <td class="px-4 py-3 text-table-cell font-semibold text-ink">
                                            <Link :href="`/admin-bgtk/activities/${a.id}`" class="hover:text-primary hover:underline">
                                                {{ a.title }}
                                            </Link>
                                        </td>
                                        <td class="px-4 py-3"><StatusPill :status="a.status" /></td>
                                        <td class="px-4 py-3"><StatusPill :status="a.approval_status" /></td>
                                        <td class="px-4 py-3 text-right">
                                            <Link
                                                :href="`/admin-bgtk/activities/${a.id}`"
                                                class="inline-flex items-center gap-1.5 text-small font-semibold text-primary hover:underline"
                                            >
                                                <Eye class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                                Detail
                                            </Link>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="divide-y divide-border sm:hidden">
                            <div v-for="a in props.activities" :key="a.id" class="space-y-2 p-4">
                                <Link
                                    :href="`/admin-bgtk/activities/${a.id}`"
                                    class="block font-bold text-ink hover:text-primary"
                                >
                                    {{ a.title }}
                                </Link>
                                <div class="flex flex-wrap gap-2">
                                    <StatusPill :status="a.status" />
                                    <StatusPill :status="a.approval_status" />
                                </div>
                                <Link
                                    :href="`/admin-bgtk/activities/${a.id}`"
                                    class="inline-flex min-h-11 items-center gap-1.5 text-small font-semibold text-primary"
                                >
                                    <Eye class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                    Lihat Detail
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </Panel>
        </section>
    </div>
</template>
