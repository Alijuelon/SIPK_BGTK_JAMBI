<script setup lang="ts">
import { ChartColumn } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';

defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    evaluations: { activity_id: number; id: number; title: string; responses_count: number }[];
}>();
</script>

<template>
    <PanitiaPage title="Rekap Evaluasi Penyelenggaraan" description="Jumlah respons survei pada kegiatan yang menjadi penugasan PJ." :icon="ChartColumn" :position="position" :positions="positions">
        <Panel>
            <div class="card-surface">
                <CardHeader title="Survei kegiatan" :icon="ChartColumn" />
                <div v-if="evaluations.length" class="divide-y divide-border">
                    <article v-for="evaluation in evaluations" :key="evaluation.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <h2 class="font-semibold text-ink">{{ evaluation.title }}</h2>
                            <p class="text-small text-ink-muted">Kegiatan #{{ evaluation.activity_id }}</p>
                        </div>
                        <p class="text-small text-ink-secondary">{{ evaluation.responses_count }} respons</p>
                    </article>
                </div>
                <p v-else class="py-5 text-small text-ink-muted">Belum ada survei atau respons evaluasi.</p>
            </div>
        </Panel>
    </PanitiaPage>
</template>
