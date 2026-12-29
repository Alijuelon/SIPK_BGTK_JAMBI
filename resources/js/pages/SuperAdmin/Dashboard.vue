<script setup lang="ts">
import Panel from '@/components/Panel.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Activity, ArrowRight, CircleAlert, FileClock, History, LayoutDashboard, Plug, ShieldCheck, UserCog, Users } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import { formatDateTime, formatRelative } from '@/lib/date';

const providerNames: Record<string, string> = { dapodik: 'Dapodik', whatsapp: 'WhatsApp', smtp: 'Email (SMTP)', email: 'Email (SMTP)', ocr: 'OCR', bsre: 'BSrE', sinde: 'SINDE', srikandi: 'SRIKANDI' };

withDefaults(
    defineProps<{
        stats: Record<string, number>;
        integrations?: any[];
        recentAudits?: any[];
    }>(),
    {
        integrations: () => [],
        recentAudits: () => [],
    },
);
</script>

<template>
    <Head title="Dashboard Super Admin" />
    <div class="dashboard-compact">
        <PageHeader
            title="Dashboard Super Admin"
            description="Kendali akun administrator & operasional, data master, integrasi layanan, dan jejak audit sistem."
            :icon="LayoutDashboard"
        >
            <Link
                href="/super-admin/accounts"
                class="inline-flex min-h-11 items-center gap-2 rounded-pill bg-primary px-5 text-body font-semibold text-primary-foreground shadow-item transition hover:bg-primary/90"
            >
                <Users class="size-4" stroke-width="1.75" />
                Kelola Akun
            </Link>
        </PageHeader>

        <section class="mb-3 grid gap-3 lg:grid-cols-[1.2fr_0.8fr]">
            <Panel><div class="card-surface"><h2 class="flex items-center gap-2 text-card-title text-ink"><CircleAlert class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />Perlu tindakan saya</h2><p class="mt-1 text-body text-ink-secondary">Periksa akun administrator, integrasi, dan aktivitas sensitif.</p><Link href="/super-admin/audit" class="mt-4 inline-flex min-h-11 items-center gap-1.5 rounded-pill bg-primary px-4 text-body font-semibold text-primary-foreground"><History class="size-4" stroke-width="1.75" aria-hidden="true" />Buka audit</Link></div></Panel>
            <Panel><div class="card-surface"><h2 class="flex items-center gap-2 text-card-title text-ink"><Activity class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />Kesehatan sistem</h2><p class="mt-1 text-body text-ink-secondary">Status integrasi terakhir tersedia di bawah.</p><Link href="/super-admin/integrations" class="mt-4 inline-flex min-h-11 items-center gap-1.5 rounded-pill border border-border bg-surface px-4 text-body font-semibold text-primary"><Plug class="size-4" stroke-width="1.75" aria-hidden="true" />Lihat integrasi</Link></div></Panel>
        </section>

        <section class="grid gap-3 sm:grid-cols-3">
            <StatCard label="Admin BGTK" :value="stats.admins ?? 0" detail="Akun pengelola operasional" :icon="UserCog" />
            <StatCard label="Pengguna Aktif" :value="stats.active_users ?? 0" detail="Total akun terverifikasi aktif" :icon="Users" />
            <StatCard label="Integrasi Layanan" :value="stats.integrations ?? 0" detail="Koneksi Dapodik, WA, & SMTP" :icon="Plug" />
        </section>

        <section class="mt-3 grid gap-3 lg:grid-cols-2">
            <Panel><div class="card-surface">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <ShieldCheck class="size-5 text-primary" stroke-width="1.75" />
                        <h2 class="text-card-title text-ink">Status Integrasi</h2>
                    </div>
                    <Link
                        href="/super-admin/integrations"
                        class="inline-flex min-h-11 items-center gap-1 rounded-pill border border-border bg-surface px-4 text-small font-semibold text-primary"
                    >
                        Lihat Integrasi
                        <ArrowRight class="size-3.5" stroke-width="1.75" />
                    </Link>
                </div>

                <div v-if="!integrations.length" class="mt-4 soft-inner flex items-center gap-2 p-4 text-body text-ink-secondary">
                    <Plug class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Belum ada integrasi terdaftar.
                </div>
                <div v-else class="mt-4 space-y-2.5">
                    <div
                        v-for="item in integrations"
                        :key="item.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div>
                            <p class="font-bold text-ink">{{ providerNames[item.provider] ?? item.provider }}</p>
                        </div>
                        <StatusPill :label="item.connected ? 'Tersambung' : 'Tidak tersambung'" :tone="item.connected ? 'green' : 'slate'" />
                    </div>
                </div>
            </div></Panel>

            <Panel><div class="card-surface">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <FileClock class="size-5 text-primary" stroke-width="1.75" />
                        <h2 class="text-card-title text-ink">Audit Log Terbaru</h2>
                    </div>
                    <Link
                        href="/super-admin/audit"
                        class="inline-flex min-h-11 items-center gap-1 rounded-pill border border-border bg-surface px-4 text-small font-semibold text-primary"
                    >
                        Semua Log
                        <ArrowRight class="size-3.5" stroke-width="1.75" />
                    </Link>
                </div>

                <div v-if="!recentAudits.length" class="mt-4 soft-inner flex items-center gap-2 p-4 text-body text-ink-secondary">
                    <History class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Belum ada aktivitas audit tercatat.
                </div>
                <div v-else class="mt-4 space-y-2.5">
                    <div
                        v-for="log in recentAudits"
                        :key="log.id"
                        class="item-surface p-3.5 text-body"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-ink">{{ log.event_label ?? log.event }}</span>
                            <span class="text-small text-ink-secondary" :title="formatDateTime(log.created_at)">{{ formatRelative(log.created_at) }}</span>
                        </div>
                        <p class="mt-1 text-small text-ink-secondary">
                            Aktor: {{ log.actor_name || 'Sistem' }} · IP: {{ log.ip_address || '-' }}
                        </p>
                                            </div>
                </div>
            </div></Panel>
        </section>
    </div>
</template>
