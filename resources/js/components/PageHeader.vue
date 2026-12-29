<script setup lang="ts">
import type { Component } from 'vue';
import BackButton from '@/components/BackButton.vue';

withDefaults(
    defineProps<{
        title: string;
        description?: string;
        icon?: Component;
        backHref?: string;
        backLabel?: string;
        compact?: boolean;
    }>(),
    { compact: false },
);
</script>

<template>
    <header class="mb-3 flex flex-col gap-3 px-[var(--ds-panel-inset)] sm:flex-row sm:items-center sm:justify-between">
        <div class="flex min-w-0 items-start gap-3">
            <span
                v-if="icon && !compact"
                class="mt-0.5 inline-flex size-10 shrink-0 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text"
                aria-hidden="true"
            >
                <component :is="icon" class="size-5" stroke-width="1.75" />
            </span>
            <div class="min-w-0">
                <BackButton v-if="backHref" :href="backHref" :label="backLabel" class="mb-2" />
                <h1 :class="compact ? 'text-card-title text-ink' : 'text-page-title text-ink'">{{ title }}</h1>
                <p
                    v-if="description"
                    :class="compact ? 'mt-0.5 text-small text-ink-secondary' : 'mt-1 text-body text-ink-secondary'"
                >
                    {{ description }}
                </p>
            </div>
        </div>
        <div class="flex shrink-0 flex-wrap items-center justify-end gap-2">
            <slot />
        </div>
    </header>
</template>
