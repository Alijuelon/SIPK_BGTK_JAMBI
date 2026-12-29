<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = defineProps<{
    label?: string;
    forId?: string;
    hint?: string;
    error?: string;
    required?: boolean;
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <div :class="cn('space-y-1.5', props.class)">
        <label
            v-if="label"
            :for="forId"
            class="block text-body font-semibold text-ink"
        >
            {{ label }}
            <span v-if="required" class="text-danger" aria-hidden="true">*</span>
        </label>
        <slot />
        <p v-if="error" class="text-small font-medium text-danger" role="alert">
            {{ error }}
        </p>
        <p v-else-if="hint" class="text-small text-ink-muted">
            {{ hint }}
        </p>
    </div>
</template>
