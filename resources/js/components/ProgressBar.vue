<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        value: number;
        max?: number;
        label?: string;
        caption?: string;
    }>(),
    { max: 100 },
);

const percent = computed(() => {
    if (!props.max || props.max <= 0) return 0;
    return Math.min(100, Math.max(0, Math.round((props.value / props.max) * 100)));
});
</script>

<template>
    <div class="space-y-1.5">
        <div v-if="label || caption" class="flex items-center justify-between gap-3 text-small">
            <span class="font-semibold text-ink">{{ label }}</span>
            <span class="tabular-nums text-ink-secondary">{{ caption ?? `${percent}%` }}</span>
        </div>
        <div
            class="h-2 w-full overflow-hidden rounded-pill bg-chart-inactive/60"
            role="progressbar"
            :aria-valuenow="percent"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-label="label ?? 'Progres'"
        >
            <div
                class="h-full rounded-pill bg-linear-to-r from-chart-active/55 to-chart-active transition-[width] duration-500 ease-out"
                :style="{ width: `${percent}%` }"
            />
        </div>
    </div>
</template>
