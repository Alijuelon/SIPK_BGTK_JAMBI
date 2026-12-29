<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChevronRight,
    ClipboardCheck,
    FileCheck2,
    FileText,
    GraduationCap,
    Layers3,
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
    { label: 'Kegiatan', description: 'Informasi kegiatan, pelaksanaan, laporan, dan dokumen untuk diperiksa.', href: '/panitia/pj/kegiatan', icon: Layers3 },
    { label: 'Monitoring', description: 'Progres panitia, anggaran, dan penyelesaian SPJ.', href: '/panitia/pj/monitoring', icon: ClipboardCheck },
    { label: 'Persetujuan', description: 'Pemeriksaan dokumen, persetujuan internal, dan revisi.', href: '/panitia/pj/persetujuan', icon: FileCheck2 },
];
</script>

<template>
    <PanitiaPage
        title="Panitia — Penanggung Jawab"
        description="Ringkasan dan progres kegiatan, monitoring, serta persetujuan internal."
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
                        description="Semua tindakan Penanggung Jawab sudah beres."
                    />
                </div>
            </Panel>
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Kelulusan & laporan" subtitle="Finalisasi dan laporan akhir kegiatan." :icon="GraduationCap" />
                    <p class="text-body text-ink-secondary">
                        Kelulusan belum final: <span class="font-semibold text-ink">{{ props.stats.unfinalized_graduations ?? 0 }}</span> kegiatan.
                    </p>
                </div>
            </Panel>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <StatCard label="Kegiatan Ditugaskan" :value="props.stats.assigned_activities ?? 0" detail="Posisi Penanggung Jawab" :icon="CalendarDays" />
            <StatCard label="Total Pendaftar" :value="props.stats.total_applicants ?? 0" detail="Seluruh kegiatan" :icon="Users" />
            <StatCard label="Peserta Lulus" :value="props.stats.passed ?? 0" detail="Hasil kelulusan tercatat" :icon="GraduationCap" />
            <StatCard label="Kelulusan Belum Final" :value="props.stats.unfinalized_graduations ?? 0" detail="Perlu difinalkan" :icon="FileCheck2" />
            <StatCard label="Dokumen Perlu Ditinjau" :value="props.stats.pending_document_reviews ?? 0" detail="Menunggu tinjauan PJ" :icon="FileText" />
            <StatCard label="Notula Belum Disahkan" :value="props.stats.unsigned_minutes ?? 0" detail="Menunggu pengesahan PJ" :icon="ClipboardCheck" />
        </section>

        <EmptyState
            v-if="!props.activities.length"
            class="mt-3"
            title="Belum ada kegiatan yang ditugaskan"
            description="Penugasan sebagai Penanggung Jawab akan muncul setelah ditetapkan oleh Admin BGTK."
            :icon="CalendarDays"
        />

        <section class="mt-5 space-y-3">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <Layers3 class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Menu Penanggung Jawab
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
