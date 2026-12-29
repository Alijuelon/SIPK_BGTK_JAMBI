<script setup lang="ts">
import { MoreHorizontal } from '@lucide/vue';
import type { Component } from 'vue';

withDefaults(
    defineProps<{
        title?: string;
        subtitle?: string;
        more?: boolean;
        moreLabel?: string;
        as?: 'h1' | 'h2' | 'h3';
        icon?: Component;
    }>(),
    {
        more: false,
        moreLabel: 'Opsi lainnya',
        as: 'h2',
    },
);

defineEmits<{
    (e: 'more'): void;
}>();
</script>

<template>
    <div class="card-header mb-[var(--ds-card-header-mb,1rem)] flex items-start justify-between gap-3">
        <div class="min-w-0">
            <component :is="as" v-if="title" class="flex items-center gap-2 text-card-title text-ink">
                <component
                    :is="icon"
                    v-if="icon"
                    class="size-4 shrink-0 text-ink-muted"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                <span>{{ title }}</span>
            </component>
            <p v-if="subtitle" class="mt-1 text-body text-ink-muted">
                {{ subtitle }}
            </p>
            <slot />
        </div>
        <div class="flex shrink-0 items-center gap-2">
            <slot name="actions" />
            <button
                v-if="more"
                type="button"
                class="btn-icon"
                :aria-label="moreLabel"
                @click="$emit('more')"
            >
                <MoreHorizontal class="size-4" stroke-width="1.75" />
            </button>
        </div>
    </div>
</template>
