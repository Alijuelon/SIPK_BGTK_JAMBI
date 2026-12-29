<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Award,
    BookOpen,
    CalendarDays,
    ChartColumn,
    CheckCircle2,
    ClipboardCheck,
    GraduationCap,
    IdCard,
    KeyRound,
    Layers3,
    LayoutDashboard,
    NotebookPen,
    Pencil,
    ShieldAlert,
    Target,
    Zap,
} from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import BarChart from '@/components/BarChart.vue';
import CardHeader from '@/components/CardHeader.vue';
import PageHeader from '@/components/PageHeader.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import { useRoleNav } from '@/composables/useRoleNav';
import { dateKey } from '@/lib/date';
import { computed } from 'vue';

type AppItem = {
    id: number;
    activity_id: number;
    status: string;
    activity_title: string;
    activity_mode: string;
    starts_at: string | null;
    session_id: number | null;
    rtl_report_id?: number | null;
};

const props = withDefaults(
    defineProps<{
        stats?: Record<string, number>;
        applications?: AppItem[];
        todos?: { key: string; label: string; count: number; href: string }[];
        charts?: {
            taskProgress?: { labels: string[]; values: number[] };
            applicationStatus?: { labels: string[]; values: number[] };
        };
    }>(),
    {
        stats: () => ({
            total_applications: 0,
            active_or_passed: 0,
            pending_tasks: 0,
            certificates: 0,
        }),
        applications: () => [],
        todos: () => [],
        charts: () => ({
            taskProgress: { labels: ['Selesai', 'Belum'], values: [0, 0] },
            applicationStatus: { labels: [], values: [] },
        }),
    },
);

const page = usePage();
const onboarding = computed(
    () =>
        (page.props.onboarding as
            | { needs_otp?: boolean; needs_gtk_check?: boolean }
            | undefined) ?? {},
);
const needsOtp = computed(() => Boolean(onboarding.value.needs_otp));
const needsGtk = computed(() => Boolean(onboarding.value.needs_gtk_check));
const needsAction = computed(() => needsOtp.value || needsGtk.value);
const roles = page.props.auth.roles ?? ['peserta'];
const { roleLabel } = useRoleNav();

const roleShortcuts = [
    { role: 'super_admin', label: 'Dashboard Super Admin', href: '/super-admin' },
    { role: 'admin_bgtk', label: 'Dashboard Admin BGTK', href: '/admin-bgtk' },
    { role: 'panitia', label: 'Halaman Panitia', href: '/panitia' },
    { role: 'fasilitator', label: 'Dashboard Fasilitator', href: '/fasilitator' },
    { role: 'pimpinan', label: 'Dashboard Pimpinan', href: '/pimpinan' },
].filter((item) => roles.includes(item.role));
</script>

<template>
    <Head title="Beranda" />
    <div class="dashboard-compact">
        <PageHeader
            :title="`Selamat datang, ${page.props.auth.user?.name ?? 'Peserta'}`"
            :description="`Peran aktif: ${roleLabel}`"
            :icon="LayoutDashboard"
        >
            <Link
                href="/program"
                class="inline-flex min-h-11 items-center gap-2 rounded-button bg-primary px-5 text-button font-semibold text-primary-foreground shadow-item transition hover:bg-primary-dark"
            >
                <BookOpen class="size-4" stroke-width="1.75" />
                Jelajahi Program
            </Link>
        </PageHeader>

        <Panel v-if="needsAction" class="mb-3">
            <div class="card-surface">
                <div class="flex flex-wrap items-start gap-3">
                    <ShieldAlert class="mt-0.5 size-5 shrink-0 text-primary" stroke-width="1.75" />
                    <div class="min-w-0 flex-1">
                        <h2 class="text-card-title text-ink">Perlu tindakan saya</h2>
                        <p class="mt-1 text-small text-ink-secondary">
                            Lengkapi verifikasi berikut agar pendaftaran kegiatan dapat diproses.
                        </p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <Link
                                v-if="needsOtp"
                                href="/verifikasi-otp"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-button bg-primary px-4 text-button font-semibold text-primary-foreground shadow-item transition hover:bg-primary-dark"
                            >
                                <KeyRound class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Verifikasi OTP
                            </Link>
                            <Link
                                v-if="needsGtk"
                                href="/cek-gtk"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-button font-semibold text-primary transition hover:bg-surface-soft"
                            >
                                <IdCard class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Cek NUPTK/NIK
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </Panel>

        <Panel v-if="props.todos?.length" class="mb-3">
            <div class="card-surface">
                <div class="flex flex-wrap items-start gap-3">
                    <ClipboardCheck class="mt-0.5 size-5 shrink-0 text-primary" stroke-width="1.75" />
                    <div class="min-w-0 flex-1">
                        <h2 class="text-card-title text-ink">Perlu tindakan saya</h2>
                        <div class="mt-3 grid gap-2 sm:grid-cols-2">
                            <Link
                                v-for="todo in props.todos"
                                :key="todo.key"
                                :href="todo.href"
                                class="item-surface flex items-center justify-between gap-2 p-3 text-body text-ink transition hover:bg-surface-soft"
                            >
                                <span class="min-w-0 font-semibold">{{ todo.label }}</span>
                                <span class="rounded-pill bg-tag-blue-bg px-2.5 py-1 text-tag text-tag-blue-text">{{ todo.count }}</span>
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </Panel>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard label="Program Diikuti" :value="props.stats.total_applications ?? 0" detail="Total pendaftaran Anda" :icon="Layers3" />
            <StatCard label="Aktif / Lulus" :value="props.stats.active_or_passed ?? 0" detail="Terpilih atau selesai" :icon="GraduationCap" />
            <StatCard label="Tugas Menunggu" :value="props.stats.pending_tasks ?? 0" detail="Perlu dikumpulkan" :icon="ClipboardCheck" />
            <StatCard label="Sertifikat Valid" :value="props.stats.certificates ?? 0" detail="Telah ditandatangani" :icon="Award" />
        </section>

        <section class="mt-3 grid gap-3 lg:grid-cols-2">
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Progres Tugas & Evaluasi" :icon="ChartColumn" />
                    <BarChart
                        title="Jumlah tugas selesai dan belum dikumpulkan"
                        :labels="props.charts.taskProgress?.labels ?? ['Selesai', 'Belum']"
                        :values="props.charts.taskProgress?.values ?? [0, 0]"
                    />
                </div>
            </Panel>
            <Panel>
                <div class="card-surface">
                    <CardHeader title="Status Pendaftaran Kegiatan" :icon="Layers3" />
                    <p v-if="!props.charts.applicationStatus?.labels.length" class="text-body text-ink-secondary">Belum ada pendaftaran.</p>
                    <BarChart
                        v-else
                        title="Jumlah pendaftaran per kelompok status"
                        :labels="props.charts.applicationStatus.labels"
                        :values="props.charts.applicationStatus.values"
                        color="#0d9488"
                    />
                </div>
            </Panel>
        </section>

        <div class="mt-3 grid gap-3 lg:grid-cols-[1.35fr_0.65fr]">
            <Panel><div class="card-surface">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="flex items-center gap-1.5 text-card-title text-ink"><CalendarDays class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />Kegiatan Saya</h2>
                        <p class="mt-0.5 text-small text-ink-secondary">Pantau progres pendaftaran, tugas sesi, dan kelulusan.</p>
                    </div>
                    <Link
                        href="/kegiatan-saya"
                        class="inline-flex min-h-11 items-center gap-1 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft"
                    >
                        Lihat Semua
                        <ArrowRight class="size-3.5" stroke-width="1.75" />
                    </Link>
                </div>

                <div v-if="!props.applications.length" class="mt-4">
                    <EmptyState
                        bare
                        :icon="NotebookPen"
                        title="Belum ada pendaftaran kegiatan"
                        description="Pilih program pelatihan yang dibuka melalui katalog program."
                    >
                        <Link
                            href="/program"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-button font-semibold text-primary transition hover:bg-surface-soft"
                        >
                            <BookOpen class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Lihat Katalog Program
                        </Link>
                    </EmptyState>
                </div>

                <div v-else class="mt-4 space-y-3">
                    <div
                        v-for="app in props.applications"
                        :key="app.id"
                        class="item-surface p-4"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-bold text-ink">{{ app.activity_title }}</p>
                                <p class="mt-1 text-small text-ink-secondary">
                                    Moda: {{ app.activity_mode }} · Mulai: {{ dateKey(app.starts_at) || '-' }}
                                </p>
                            </div>
                            <StatusPill :status="app.status" />
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <Link
                                v-if="app.status === 'draft' || app.status === 'needs_revision'"
                                :href="`/kegiatan/${app.activity_id}/daftar`"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface-soft px-3.5 text-small font-semibold text-primary transition hover:bg-surface"
                            >
                                <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Lanjutkan Pendaftaran
                            </Link>
                            <Link
                                v-if="app.session_id"
                                :href="`/sesi/${app.session_id}/tugas`"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-3.5 text-small font-semibold text-primary transition hover:bg-surface-soft"
                            >
                                <NotebookPen class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Tugas Sesi
                            </Link>
                            <Link
                                v-if="app.rtl_report_id"
                                :href="`/rtl/${app.rtl_report_id}`"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-3.5 text-small font-semibold text-primary transition hover:bg-surface-soft"
                            >
                                <Target class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Laporan RTL
                            </Link>
                            <Link
                                :href="`/pendaftaran/${app.id}/hasil-kelulusan`"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-3.5 text-small font-semibold text-primary transition hover:bg-surface-soft"
                            >
                                <GraduationCap class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Hasil Kelulusan
                            </Link>
                        </div>
                    </div>
                </div>
            </div></Panel>

            <div class="space-y-3">
                <Panel><div class="card-surface">
                    <h2 class="flex items-center gap-1.5 text-card-title text-ink"><ChartColumn class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />Ringkasan Capaian</h2>
                    <div class="mt-4 space-y-3">
                        <ProgressBar
                            label="Kegiatan Aktif / Lulus"
                            :value="props.stats.active_or_passed ?? 0"
                            :max="Math.max(1, props.stats.total_applications ?? 1)"
                            :caption="`${props.stats.active_or_passed ?? 0} dari ${props.stats.total_applications ?? 0}`"
                        />
                        <ProgressBar
                            label="Sertifikat Diterbitkan"
                            :value="props.stats.certificates ?? 0"
                            :max="Math.max(1, props.stats.active_or_passed ?? 1)"
                            :caption="`${props.stats.certificates ?? 0} sertifikat`"
                        />
                    </div>
                </div></Panel>

                <Panel><div class="card-surface">
                    <h2 class="flex items-center gap-1.5 text-card-title text-ink"><Zap class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />Layanan Cepat</h2>
                    <div class="mt-3 space-y-2">
                        <Link
                            href="/cek-gtk"
                            class="flex min-h-11 items-center justify-between rounded-button border border-border bg-surface px-3.5 py-2.5 text-button font-semibold text-ink transition hover:bg-surface-soft"
                        >
                            <span class="flex items-center gap-2.5">
                                <ClipboardCheck class="size-4 text-primary" stroke-width="1.75" />
                                Cek Sasaran GTK
                            </span>
                            <ArrowRight class="size-4 text-primary" stroke-width="1.75" />
                        </Link>
                        <Link
                            href="/cek-sertifikat"
                            class="flex min-h-11 items-center justify-between rounded-button border border-border bg-surface px-3.5 py-2.5 text-button font-semibold text-ink transition hover:bg-surface-soft"
                        >
                            <span class="flex items-center gap-2.5">
                                <Award class="size-4 text-primary" stroke-width="1.75" />
                                Cek Sertifikat
                            </span>
                            <ArrowRight class="size-4 text-primary" stroke-width="1.75" />
                        </Link>
                        <Link
                            v-for="item in roleShortcuts"
                            :key="item.href + item.label"
                            :href="item.href"
                            class="flex min-h-11 items-center justify-between rounded-button border border-border bg-surface-soft px-3.5 py-2.5 text-button font-semibold text-primary transition hover:bg-surface"
                        >
                            <span class="flex items-center gap-2">
                                <CheckCircle2 class="size-4" stroke-width="1.75" />
                                {{ item.label }}
                            </span>
                            <ArrowRight class="size-4" stroke-width="1.75" />
                        </Link>
                    </div>
                </div></Panel>
            </div>
        </div>
    </div>
</template>
