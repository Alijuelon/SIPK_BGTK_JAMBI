<script setup lang="ts">
type Props = {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
    as?: 'h1' | 'h2';
};

withDefaults(defineProps<Props>(), {
    variant: 'default',
    as: 'h2',
});
</script>

<template>
    <header :class="variant === 'small' ? '' : 'mb-8 space-y-0.5'">
        <component
            :is="as"
            :class="
                variant === 'small'
                    ? 'mb-0.5 text-body font-medium'
                    : 'text-card-title font-semibold tracking-tight'
            "
        >
            {{ title }}
        </component>
        <p v-if="description" class="text-body text-ink-muted">
            {{ description }}
        </p>
    </header>
</template>
