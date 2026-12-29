<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    CalendarClock,
    CircleCheck,
    ClipboardCheck,
    LayoutDashboard,
    Layers3,
    ListChecks,
    Target,
    WalletCards,
} from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatDateTime } from '@/lib/date';

type UpcomingSession = {
    id: number;
    title: string;
    activity_title: string | null;
    class_name: string | null;
    starts_at: string | null;
    ends_at: string | null;
    total_jp: number;
};

type ActionItem = {
    label: string;
    detail: string;
    href: string;
    tone: string;
};

const props = withDefaults(
    defineProps<{
        stats?: { jp_year: number; year: number; active_classes: number; pending_gradings: number; pending_rtl: number };
        upcoming_sessions?: UpcomingSession[];
        actions?: ActionItem[];
    }>(),
    {
        stats: () => ({ jp_year: 0, year: new Date().getFullYear(), active_classes: 0, pending_gradings: 0, pending_rtl: 0 }),
        upcoming_sessions: () => [],
        actions: () => [],
    },
);
</script>

<template>
    <Head title="Dashboard Fasilitator" />
    <div class="dashboard-compact">
        <PageHeader
            title="Dashboard Fasilitator"
            description="Jadwal mengajar terdekat, antrean penilaian, dan statistik Jam Pelajaran tahun berjalan."
            :icon="LayoutDashboard"
        >
            <Link href="/fasilitator/pembayaran" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">
                <WalletCards class="size-4" stroke-width="1.75" aria-hidden="true" />
                Data Penerima
            </Link>
            <Link href="/fasilitator/kelas" :class="buttonVariants({ size: 'sm' })">
                <Layers3 class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kelas & Kegiatan
            </Link>
        </PageHeader>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
                label="Jam Pelajaran"
                :value="props.stats.jp_year"
                :detail="`Total JP tahun ${props.stats.year}`"
                :icon="CalendarClock"
            />
            <StatCard
                label="Kelas Aktif"
                :value="props.stats.active_classes"
                detail="Kelas yang sedang berjalan"
                :icon="Layers3"
            />
            <StatCard
                label="Tugas Perlu Dinilai"
                :value="props.stats.pending_gradings"
                detail="Kiriman peserta menunggu skor"
                :icon="ClipboardCheck"
            />
            <StatCard
                label="RTL Menunggu Review"
                :value="props.stats.pending_rtl"
                detail="Laporan tindak lanjut peserta"
                :icon="Target"
            />
        </section>

        <section class="mt-3 grid gap-3 lg:grid-cols-2">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Perlu tindakan" subtitle="Antrean pekerjaan akademik Anda." :icon="ListChecks" />
                    <EmptyState
                        v-if="!props.actions.length"
                        bare
                        title="Tidak ada antrean"
                        description="Semua tugas dan rekap nilai sudah ditangani."
                        :icon="CircleCheck"
                    />
                    <div v-else class="space-y-2">
                        <Link
                            v-for="action in props.actions"
                            :key="action.label"
                            :href="action.href"
                            class="item-surface block p-3 transition-colors hover:border-primary"
                        >
                            <p class="font-semibold text-ink">{{ action.label }}</p>
                            <p class="mt-0.5 text-small text-ink-secondary">{{ action.detail }}</p>
                        </Link>
                    </div>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader title="Jadwal mengajar terdekat" subtitle="Sesi yang belum selesai." :icon="CalendarClock" />
                    <EmptyState
                        v-if="!props.upcoming_sessions.length"
                        bare
                        title="Belum ada jadwal"
                        description="Jadwal sesi akan tampil setelah panitia menugaskan Anda."
                        :icon="CalendarClock"
                    />
                    <div v-else class="space-y-2">
                        <div v-for="session in props.upcoming_sessions" :key="session.id" class="item-surface p-3">
                            <p class="font-semibold text-ink">{{ session.title }}</p>
                            <p class="mt-0.5 text-small text-ink-secondary">
                                {{ session.activity_title }} · {{ session.class_name || 'Tanpa kelas' }}
                            </p>
                            <p class="mt-1 text-small text-ink-muted">
                                {{ formatDateTime(session.starts_at) }} · {{ session.total_jp }} JP
                            </p>
                        </div>
                    </div>
                </div>
            </Panel>
        </section>
    </div>
</template>
