<script setup lang="ts">
defineProps<{ label?: string; accept?: string }>();
const emit = defineEmits<{ change: [files: FileList | null] }>();
</script>

<template>
    <label
        class="block cursor-pointer rounded-inner border-2 border-dashed border-chart-inactive bg-surface/60 p-6 text-center transition-colors hover:bg-surface"
    >
        <span class="block text-body font-semibold text-ink">{{ label ?? 'Unggah berkas' }}</span>
        <span class="mt-1 block text-small text-ink-muted">PDF, JPG, atau PNG</span>
        <input
            class="sr-only"
            type="file"
            :accept="accept"
            @change="emit('change', ($event.target as HTMLInputElement).files)"
        />
    </label>
</template>
