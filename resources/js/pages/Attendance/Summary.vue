<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChartColumn, Percent } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import { useActivityBack } from '@/lib/back';

const activityBack = useActivityBack();

defineProps<{ session: any; percentage: number }>();
</script>

<template>
    <Head title="Rekap presensi" />
    <div>
        <PageHeader
            :back-href="activityBack(session?.activity_id, 'presensi')" :title="`Rekap ${session.title}`" :icon="ChartColumn" />

        <Panel class="mx-auto max-w-xl">
            <div class="card-surface">
                <p class="inline-flex items-center gap-1.5 text-body font-medium text-ink-secondary">
                    <Percent class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Persentase kehadiran tervalidasi (berbasis jumlah peserta)
                </p>
                <p class="mt-2 text-stat text-primary">{{ percentage }}%</p>
                <div class="mt-4">
                    <ProgressBar
                        :value="Number(percentage) || 0"
                        :max="100"
                        :caption="`${percentage}%`"
                    />
                </div>
                <p class="mt-3 text-small text-ink-muted">
                    Rekap per peserta di halaman Rekap Kegiatan dihitung berbasis total JP sesi tervalidasi.
                </p>
            </div>
        </Panel>
    </div>
</template>
