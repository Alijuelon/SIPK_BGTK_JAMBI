<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    positions: { key: string; label: string; href: string }[];
    current: string;
}>();
</script>

<template>
    <nav v-if="positions.length > 1" class="mb-3 flex flex-wrap gap-2" aria-label="Posisi panitia">
        <Link
            v-for="p in positions"
            :key="p.key"
            :href="p.href"
            class="inline-flex min-h-11 items-center rounded-pill border px-4 text-small font-semibold transition md:min-h-9"
            :class="
                p.key === current
                    ? 'border-primary bg-primary text-primary-foreground'
                    : 'border-border bg-surface text-ink hover:bg-surface-soft'
            "
        >
            {{ p.label }}
        </Link>
    </nav>
</template>
