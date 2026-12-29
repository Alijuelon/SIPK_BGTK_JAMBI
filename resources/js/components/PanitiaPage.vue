<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, type Component } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import PanitiaPositionTabs from '@/components/PanitiaPositionTabs.vue';

defineProps<{
    title: string;
    description: string;
    icon: Component;
    position: string;
    positions: { key: string; label: string; href: string }[];
    compact?: boolean;
}>();

const page = usePage();
const hasSectionContext = computed(
    () => Boolean((page.props as Record<string, unknown>).panitiaContext),
);
const backHref = computed(() => {
    const params = new URLSearchParams(page.url.split('?')[1]?.split('#')[0] ?? '');

    return hasSectionContext.value && params.has('kegiatan') ? '/panitia/kegiatan' : undefined;
});
</script>

<template>
    <Head :title="title" />
    <div :class="compact && 'dashboard-compact'">
        <PageHeader :title="title" :description="description" :icon="icon" :back-href="backHref" back-label="Kembali ke daftar kegiatan">
            <slot name="actions" />
        </PageHeader>
        <PanitiaPositionTabs
            v-if="!hasSectionContext"
            :positions="positions"
            :current="position"
        />
        <slot />
    </div>
</template>
