<script setup lang="ts">
defineProps<{
    title?: string;
}>();
</script>

<template>
    <div class="soft-inner p-4">
        <p v-if="title" class="mb-2 text-body font-semibold text-ink">
            {{ title }}
        </p>
        <slot />
    </div>
</template>
