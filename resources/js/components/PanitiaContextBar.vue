<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

type PanitiaContext = {
    position: string;
    positionLabel: string;
    section: string;
    sectionTitle: string;
    positions: { key: string; label: string; href: string }[];
    activities: { id: number; title: string; starts_at?: string | null }[];
    selectedActivityId: number | null;
};

const page = usePage();
const context = computed<PanitiaContext | null>(() => {
    const value = (page.props as Record<string, unknown>).panitiaContext;
    return value && typeof value === 'object' ? (value as PanitiaContext) : null;
});
const currentPath = computed(() => page.url.split('?')[0]);
const showTabs = computed(() => (context.value?.positions.length ?? 0) > 1);
const showPicker = computed(() => (context.value?.activities.length ?? 0) > 1);

const changeActivity = (event: Event) => {
    const value = (event.target as HTMLSelectElement).value;
    if (!value || Number(value) === context.value?.selectedActivityId) return;
    router.get(currentPath.value, { kegiatan: value }, { preserveScroll: true, replace: true });
};
</script>

<template>
    <nav
        v-if="context && (showTabs || showPicker)"
        class="mb-3 flex flex-wrap items-center justify-between gap-2"
        aria-label="Konteks panitia"
    >
        <nav v-if="showTabs" class="flex flex-wrap gap-2" aria-label="Posisi panitia">
            <Link
                v-for="p in context.positions"
                :key="p.key"
                :href="p.href"
                class="inline-flex min-h-11 items-center rounded-pill border px-4 text-small font-semibold transition md:min-h-9"
                :class="
                    p.key === context.position
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-border bg-surface text-ink hover:bg-surface-soft'
                "
            >
                {{ p.label }}
            </Link>
        </nav>
        <label
            v-if="showPicker"
            class="flex min-w-0 items-center gap-2 text-small font-semibold text-ink-secondary"
        >
            <span class="shrink-0">Kegiatan</span>
            <select
                :value="String(context.selectedActivityId ?? '')"
                class="h-11 min-w-0 max-w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10"
                @change="changeActivity"
            >
                <option v-for="a in context.activities" :key="a.id" :value="String(a.id)">
                    {{ a.title }}
                </option>
            </select>
        </label>
    </nav>
</template>
