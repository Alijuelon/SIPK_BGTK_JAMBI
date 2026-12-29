<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';

withDefaults(defineProps<{ href: string; label?: string }>(), { label: 'Kembali' });
</script>

<template>
    <Link
        :href="href"
        class="inline-flex min-h-11 w-fit items-center gap-1.5 rounded-pill border border-border bg-surface px-4 text-small font-semibold text-ink transition hover:bg-surface-soft focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35 md:min-h-10"
    >
        <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
        {{ label }}
    </Link>
</template>
