<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        class?: HTMLAttributes['class'];
        padded?: boolean;
    }>(),
    { padded: true },
);
</script>

<template>
    <section
        data-panel
        :class="cn('panel', !props.padded && 'panel-flush', props.class)"
    >
        <slot />
    </section>
</template>
