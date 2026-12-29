<script setup lang="ts">
import type { Component, HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

/** Baris detail label-nilai dengan ikon pendamping. Nilai bisa lewat prop atau slot. */
const props = defineProps<{
    label: string;
    value?: string | number | null;
    icon?: Component;
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <div :class="cn('flex items-start gap-2.5', props.class)">
        <span
            v-if="props.icon"
            class="mt-0.5 inline-flex size-7 shrink-0 items-center justify-center rounded-pill bg-surface-soft text-ink-muted"
            aria-hidden="true"
        >
            <component :is="props.icon" class="size-3.5" stroke-width="1.75" />
        </span>
        <div class="min-w-0">
            <dt class="text-small text-ink-muted">{{ props.label }}</dt>
            <dd class="mt-0.5 text-body font-medium break-words text-ink">
                <slot>{{ props.value ?? '-' }}</slot>
            </dd>
        </div>
    </div>
</template>
