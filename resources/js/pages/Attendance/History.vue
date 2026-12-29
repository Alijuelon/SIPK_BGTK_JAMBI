<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, Clock, History } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';

defineProps<{ records: any[] }>();
</script>

<template>
    <Head title="Riwayat Presensi" />
    <div>
        <PageHeader
            title="Riwayat Presensi"
            description="Daftar kehadiran sesi yang telah Anda catat."
            :icon="History"
        >
            <Link
                href="/kegiatan-saya"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>

        <EmptyState
            v-if="!records.length"
            title="Belum ada riwayat presensi"
            description="Presensi sesi yang Anda ikuti akan tampil di sini."
            :icon="History"
        />

        <Panel v-else><div class="card-surface">
            <ul class="space-y-2">
                <li
                    v-for="r in records"
                    :key="r.id"
                    class="item-surface flex flex-wrap items-start justify-between gap-3 p-4"
                >
                    <div class="min-w-0">
                        <p class="inline-flex items-center gap-1.5 font-semibold text-ink">
                            <CalendarDays class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            {{ r.activity_title }} — {{ r.session_title }}
                        </p>
                        <p class="mt-1 inline-flex items-center gap-1.5 text-small text-ink-secondary tabular-nums">
                            <Clock class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            {{ r.checked_in_at }}
                        </p>
                    </div>
                    <StatusPill :status="r.validation_status" />
                </li>
            </ul>
        </div></Panel>
    </div>
</template>
