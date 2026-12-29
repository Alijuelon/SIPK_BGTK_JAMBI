<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChevronRight,
    ClipboardCheck,
    Layers3,
    NotebookPen,
    Users,
} from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';

const props = defineProps<{
    position: string;
    positionLabel: string;
    positions: { key: string; label: string; href: string }[];
    stats: Record<string, number>;
    actions: { key: string; label: string; count: number; href: string }[];
    activities: any[];
}>();

const sections = [
    { label: 'Kegiatan', description: 'Informasi, jadwal, dan pelaksanaan kegiatan.', href: '/panitia/anggota/kegiatan', icon: Layers3 },
    { label: 'Peserta', description: 'Registrasi, verifikasi, dan absensi peserta sesuai penugasan.', href: '/panitia/anggota/peserta', icon: Users },
    { label: 'Tugas Saya', description: 'Daftar tugas, unggah dokumen, dokumentasi, dan notula.', href: '/panitia/anggota/tugas-saya', icon: NotebookPen },
];
</script>

<template>
    <PanitiaPage
        title="Panitia — Anggota"
        description="Ringkasan tugas dan progres pekerjaan operasional harian."
        :icon="ClipboardCheck"
        :position="props.position"
        :positions="props.positions"
        compact
    >
        <section class="mb-3 grid gap-3 lg:grid-cols-[1.2fr_0.8fr]">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Perlu tindakan saya" :icon="ClipboardCheck" />
                    <div v-if="props.actions.length" class="grid gap-2">
                        <Link
                            v-for="action in props.actions"
                            :key="action.key"
                            :href="action.href"
                            class="item-surface flex items-center justify-between gap-2 p-3 text-body text-ink transition hover:bg-surface-soft"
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
                        description="Semua tindakan harian sudah beres."
                    />
                </div>
            </Panel>
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Presensi tertunda" subtitle="Validasi presensi sesi kelas." :icon="ClipboardCheck" />
                    <p class="text-body text-ink-secondary">
                        Menunggu validasi: <span class="font-semibold text-ink">{{ props.stats.pending_attendance ?? 0 }}</span> catatan presensi.
                    </p>
                </div>
            </Panel>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <StatCard label="Kegiatan Ditugaskan" :value="props.stats.assigned_activities ?? 0" detail="Posisi Anggota" :icon="CalendarDays" />
            <StatCard label="Total Pendaftar" :value="props.stats.total_applicants ?? 0" detail="Seluruh kegiatan" :icon="Users" />
            <StatCard label="Sesi Kelas" :value="props.stats.active_sessions ?? 0" detail="Sesi pembelajaran & presensi" :icon="Layers3" />
            <StatCard label="Pendaftar Perlu Verifikasi" :value="props.stats.pending_applications ?? 0" detail="Menunggu tinjauan berkas" :icon="ClipboardCheck" />
            <StatCard label="Tugas Kegiatan" :value="props.stats.tasks ?? 0" detail="Definisi tugas kegiatan" :icon="NotebookPen" />
        </section>

        <EmptyState
            v-if="!props.activities.length"
            class="mt-3"
            title="Belum ada kegiatan yang ditugaskan"
            description="Penugasan sebagai Anggota akan muncul setelah ditetapkan oleh Admin BGTK."
            :icon="CalendarDays"
        />

        <section class="mt-5 space-y-3">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <NotebookPen class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Menu Anggota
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
