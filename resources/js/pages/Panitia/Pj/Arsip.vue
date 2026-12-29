<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { FileText } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import { buttonVariants } from '@/components/ui/button';

defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    documents: { id: number; activity_id: number; category: string; title: string; original_name: string; review_status: string | null }[];
}>();
</script>

<template>
    <PanitiaPage title="Arsip Kegiatan" description="Dokumen kegiatan yang ditugaskan kepada Anda sebagai PJ." :icon="FileText" :position="position" :positions="positions">
        <Panel>
            <div class="card-surface">
                <CardHeader title="Dokumen kegiatan" :icon="FileText" />
                <div v-if="documents.length" class="divide-y divide-border">
                    <article v-for="document in documents" :key="document.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <h2 class="font-semibold text-ink">{{ document.title }}</h2>
                            <p class="text-small text-ink-muted">{{ document.original_name }} · {{ document.review_status ?? 'Belum ditinjau' }}</p>
                        </div>
                        <Link :href="`/kegiatan/${document.activity_id}/dokumen/${document.id}/unduh`" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">Unduh</Link>
                    </article>
                </div>
                <p v-else class="py-5 text-small text-ink-muted">Belum ada dokumen untuk kegiatan penugasan Anda.</p>
            </div>
        </Panel>
    </PanitiaPage>
</template>
