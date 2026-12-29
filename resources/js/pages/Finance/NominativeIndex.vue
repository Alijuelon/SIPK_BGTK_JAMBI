<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, CalendarDays, FileSpreadsheet } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { buttonVariants } from '@/components/ui/button';
import { useActivityBack } from '@/lib/back';

const activityBack = useActivityBack();

type ActivityRow = {
    id: number;
    code: string | null;
    title: string;
    status: string;
    fiscal_year: number | null;
    mak_code: string | null;
    sinde_reference: string | null;
    starts_at: string | null;
    ends_at: string | null;
    applications_count: number;
    nominative_status: string | null;
};

defineProps<{ activities: ActivityRow[] }>();
</script>

<template>
    <Head title="Daftar Nominatif" />
    <div>
        <PageHeader
            :back-href="activityBack(null, 'nominatif')"
            title="Daftar Nominatif"
            description="Buat dan kelola daftar nominatif pembayaran per kegiatan berdasarkan tarif dan aturan pajak aktif."
            :icon="FileSpreadsheet"
        />

        <Panel>
            <div class="card-surface">
                <CardHeader title="Kegiatan" :icon="CalendarDays" />
                <EmptyState
                    v-if="!activities.length"
                    bare
                    title="Belum ada kegiatan"
                    description="Kegiatan yang tersedia akan tampil di sini."
                    :icon="CalendarDays"
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="a in activities"
                        :key="a.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p class="flex items-center gap-1.5 font-semibold text-ink">
                                <CalendarDays class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                <span>{{ a.title }}</span>
                            </p>
                            <p class="mt-1 text-small text-ink-muted">
                                {{ a.code ?? `Kegiatan #${a.id}` }} · TA {{ a.fiscal_year ?? '-' }} · MAK
                                {{ a.mak_code ?? '-' }} · {{ a.applications_count }} pendaftar
                            </p>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-small text-ink-muted">
                                <StatusPill :status="a.status" />
                                <span v-if="a.sinde_reference">SINDE: {{ a.sinde_reference }}</span>
                                <span v-if="a.nominative_status">
                                    Nominatif: {{ a.nominative_status }}
                                </span>
                            </div>
                        </div>
                        <Link
                            :href="`/kegiatan/${a.id}/keuangan/nominatif`"
                            :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                        >
                            <FileSpreadsheet class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Buka Nominatif
                            <ArrowRight class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        </Link>
                    </div>
                </div>
            </div>
        </Panel>
    </div>
</template>
