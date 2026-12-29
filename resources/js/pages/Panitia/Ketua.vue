<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChartColumn,
    ChevronRight,
    ClipboardCheck,
    Layers3,
    UserCog,
    Users,
} from '@lucide/vue';
import BarChart from '@/components/BarChart.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Modal from '@/components/Modal.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';
import { buttonVariants } from '@/components/ui/button';
import { computed, ref } from 'vue';

const props = defineProps<{
    position: string;
    positionLabel: string;
    positions: { key: string; label: string; href: string }[];
    stats: Record<string, number>;
    actions: { key: string; label: string; count: number; href: string }[];
    activities: any[];
    charts?: {
        applicantsByActivity?: { labels: string[]; values: number[] };
    };
}>();

const actionsOpen = ref(false);
const actionTotal = computed(() =>
    props.actions.reduce((sum, action) => sum + action.count, 0),
);

const sections = [
    { label: 'Kegiatan', description: 'Pengaturan kegiatan, RAB, presensi, kelulusan, dan laporan akhir.', href: '/panitia/ketua/kegiatan', icon: Layers3 },
    { label: 'Peserta', description: 'Persetujuan peserta lolos verifikasi dan penempatan kelas.', href: '/panitia/ketua/peserta', icon: Users },
    { label: 'Tim Panitia', description: 'Komposisi panitia dan narasumber kegiatan.', href: '/panitia/ketua/tim-panitia', icon: UserCog },
];
</script>

<template>
    <PanitiaPage
        title="Panitia — Ketua"
        description="Ringkasan progres kegiatan, peserta, dan tugas."
        :icon="ClipboardCheck"
        :position="props.position"
        :positions="props.positions"
        compact
    >
        <template #actions>
            <button
                type="button"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                aria-haspopup="dialog"
                @click="actionsOpen = true"
            >
                <ClipboardCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                Perlu tindakan saya
                <span class="rounded-pill bg-tag-blue-bg px-2 py-0.5 text-tag text-tag-blue-text">
                    {{ actionTotal }}
                </span>
            </button>
        </template>

        <Modal
            v-model:open="actionsOpen"
            title="Perlu tindakan saya"
            description="Antrean tindakan Ketua yang belum selesai."
        >
            <div v-if="props.actions.length" class="grid gap-2">
                <Link
                    v-for="action in props.actions"
                    :key="action.key"
                    :href="action.href"
                    class="item-surface flex items-center justify-between gap-2 p-3 text-body text-ink transition hover:bg-surface-soft"
                    @click="actionsOpen = false"
                >
                    <span class="min-w-0 font-semibold">{{ action.label }}</span>
                    <span class="rounded-pill bg-tag-blue-bg px-2.5 py-1 text-tag text-tag-blue-text">{{ action.count }}</span>
                </Link>
            </div>
            <EmptyState
                v-else
                bare
                :icon="ClipboardCheck"
                title="Tidak ada antrean"
                description="Semua tindakan Ketua sudah beres."
            />
        </Modal>

        <section class="stat-compact grid gap-2 sm:grid-cols-3">
            <StatCard label="Kegiatan Ditugaskan" :value="props.stats.assigned_activities ?? 0" detail="Posisi Ketua" :icon="CalendarDays" />
            <StatCard label="Total Pendaftar" :value="props.stats.total_applicants ?? 0" detail="Seluruh kegiatan" :icon="Users" />
            <StatCard label="Sesi Kelas" :value="props.stats.active_sessions ?? 0" detail="Sesi pembelajaran & presensi" :icon="Layers3" />
        </section>

        <section v-if="props.activities.length" class="mt-3">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Pendaftar per Kegiatan" :icon="ChartColumn" />
                    <p v-if="!props.charts?.applicantsByActivity?.labels.length" class="text-body text-ink-secondary">Belum ada pendaftar.</p>
                    <BarChart
                        v-else
                        title="Jumlah pendaftar per kegiatan yang ditugaskan"
                        :labels="props.charts.applicantsByActivity.labels"
                        :values="props.charts.applicantsByActivity.values"
                    />
                </div>
            </Panel>
        </section>

        <EmptyState
            v-if="!props.activities.length"
            class="mt-3"
            title="Belum ada kegiatan yang ditugaskan"
            description="Penugasan sebagai Ketua akan muncul setelah ditetapkan oleh Admin BGTK."
            :icon="CalendarDays"
        />

        <section class="mt-5 space-y-3">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <Layers3 class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Menu Ketua
            </h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <Link
                    v-for="item in sections"
                    :key="item.href"
                    :href="item.href"
                    class="item-surface flex items-center justify-between gap-3 p-4 transition hover:bg-surface-soft"
                >
                    <span class="min-w-0">
                        <span class="flex items-center gap-2 font-semibold text-ink">
                            <component :is="item.icon" class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            {{ item.label }}
                        </span>
                        <span class="mt-1 block text-small text-ink-secondary">{{ item.description }}</span>
                    </span>
                    <ChevronRight class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                </Link>
            </div>
        </section>
    </PanitiaPage>
</template>
