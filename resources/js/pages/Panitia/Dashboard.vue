<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    CalendarCheck2,
    CalendarClock,
    CheckCircle2,
    ClipboardCheck,
    History,
    Layers3,
    ListChecks,
} from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import BarChart from '@/components/BarChart.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import TagChip from '@/components/TagChip.vue';
import { buttonVariants } from '@/components/ui/button';

type RoleCount = { key: string; label: string; count: number };
type ActionItem = {
    label: string;
    count: number;
    href: string;
    activity_id: number;
    activity_title: string;
    position: string;
    position_label: string;
};

const props = defineProps<{
    userName: string;
    stats: {
        active_activities: number;
        completed_activities: number;
        completed_this_year: number;
        year: number;
        role_counts: RoleCount[];
    };
    actions: ActionItem[];
}>();

const activeRoles = computed(
    () => props.stats.role_counts.filter((role) => role.count > 0).length,
);

const activityTotal = computed(
    () => props.stats.active_activities + props.stats.completed_activities,
);
const activityChart = computed(() => ({
    labels: ['Aktif', 'Selesai'],
    values: [props.stats.active_activities, props.stats.completed_activities],
}));
const roleChart = computed(() => {
    const roles = props.stats.role_counts.filter((role) => role.count > 0);

    return {
        labels: roles.map((role) => role.label),
        values: roles.map((role) => role.count),
    };
});
</script>

<template>
    <Head title="Dashboard Panitia" />
    <div class="dashboard-compact space-y-3">
        <PageHeader
            title="Dashboard Panitia"
            :icon="ClipboardCheck"
            :description="`Halo, ${props.userName}. Ringkasan tugas kepanitiaan Anda.`"
        >
            <Link
                href="/panitia/kegiatan"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <Layers3
                    class="size-4"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Kegiatan
            </Link>
            <Link
                href="/panitia/riwayat"
                :class="buttonVariants({ size: 'sm' })"
            >
                <History
                    class="size-4"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Riwayat Kegiatan
            </Link>
        </PageHeader>

        <Panel>
            <section class="card-surface" aria-label="Kegiatan dan peran">
                <CardHeader
                    title="Kegiatan dan peran"
                    subtitle="Ringkasan penugasan kepanitiaan Anda."
                    :icon="CalendarClock"
                />
                <div
                    class="mt-4 grid gap-5 md:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]"
                >
                    <div>
                        <div class="flex items-end justify-between gap-3">
                            <div>
                                <p class="text-small text-ink-secondary">
                                    Total kegiatan
                                </p>
                                <p class="text-stat text-ink tabular-nums">
                                    {{ activityTotal }}
                                </p>
                            </div>
                            <p
                                class="text-small max-w-40 text-right text-ink-secondary"
                            >
                                {{ props.stats.completed_this_year }} selesai
                                pada {{ props.stats.year }}
                            </p>
                        </div>
                        <BarChart
                            class="mt-3"
                            title="Jumlah kegiatan aktif dan selesai"
                            :labels="activityChart.labels"
                            :values="activityChart.values"
                        />
                    </div>
                    <div
                        class="border-t border-border pt-4 md:border-t-0 md:border-l md:pt-0 md:pl-5"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-card-title text-ink">
                                Sebaran peran
                            </p>
                            <span class="text-small text-ink-secondary"
                                >{{ activeRoles }} peran</span
                            >
                        </div>
                        <BarChart
                            v-if="roleChart.labels.length"
                            class="mt-3"
                            title="Jumlah kegiatan berdasarkan peran"
                            :labels="roleChart.labels"
                            :values="roleChart.values"
                        />
                        <p v-else class="text-small mt-3 text-ink-secondary">
                            Belum ada penugasan.
                        </p>
                    </div>
                </div>
            </section>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Perlu tindakan"
                    subtitle="Antrean lintas peran kepanitiaan Anda."
                    :icon="ListChecks"
                />
                <EmptyState
                    v-if="!props.actions.length"
                    bare
                    title="Tidak ada tindakan tertunda"
                    description="Semua antrean kepanitiaan Anda sudah beres."
                    :icon="CheckCircle2"
                />
                <div
                    v-else
                    class="divide-y divide-border rounded-inner border border-border"
                >
                    <Link
                        v-for="(action, index) in props.actions"
                        :key="`${action.activity_id}-${action.position}-${index}`"
                        :href="action.href"
                        class="text-body flex items-center justify-between gap-3 p-3 text-ink transition hover:bg-surface-soft"
                    >
                        <span class="flex min-w-0 items-start gap-2.5">
                            <TagChip tone="blue" class="mt-0.5">{{
                                action.position_label
                            }}</TagChip>
                            <span class="min-w-0">
                                <span class="block font-semibold">{{
                                    action.activity_title
                                }}</span>
                                <span
                                    class="text-small block text-ink-secondary"
                                    >{{ action.label }}</span
                                >
                            </span>
                        </span>
                        <span
                            class="text-tag shrink-0 rounded-pill bg-tag-amber-bg px-3 py-1.5 font-semibold text-tag-amber-text tabular-nums"
                            :aria-label="`${action.count} item perlu tindakan`"
                        >
                            {{ action.count }}
                        </span>
                    </Link>
                </div>
            </div>
        </Panel>
    </div>
</template>
