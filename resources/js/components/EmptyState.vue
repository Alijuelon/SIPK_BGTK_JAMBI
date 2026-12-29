<script setup lang="ts">
import { Inbox } from '@lucide/vue';
import type { Component } from 'vue';
import Panel from '@/components/Panel.vue';

withDefaults(
    defineProps<{
        title: string;
        description?: string;
        icon?: Component;
        bare?: boolean;
    }>(),
    { bare: false },
);
</script>

<template>
    <component :is="bare ? 'div' : Panel">
        <div :class="bare ? 'empty-state flex flex-col items-center justify-center gap-2 text-center' : 'empty-state card-surface flex flex-col items-center justify-center gap-2 text-center'">
            <span
                class="empty-state-icon inline-flex shrink-0 items-center justify-center rounded-pill bg-surface-soft text-ink-muted"
            >
                <component :is="icon ?? Inbox" class="size-5" stroke-width="1.75" />
            </span>
            <p class="text-body font-semibold text-ink">{{ title }}</p>
            <p v-if="description" class="max-w-sm text-body text-ink-muted">
                {{ description }}
            </p>
            <div v-if="$slots.default" class="mt-3">
                <slot />
            </div>
        </div>
    </component>
</template>
