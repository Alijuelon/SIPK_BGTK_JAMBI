<script setup lang="ts">
defineProps<{ steps: string[]; current: number }>();
</script>

<template>
    <ol class="flex flex-col gap-3 sm:flex-row sm:items-start sm:gap-0">
        <li
            v-for="(step, index) in steps"
            :key="step"
            class="flex flex-1 items-center gap-3 text-body"
            :class="index <= current ? 'text-primary' : 'text-ink-muted'"
        >
            <span
                class="flex size-8 shrink-0 items-center justify-center rounded-pill border-2 font-semibold"
                :class="
                    index <= current
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-chart-inactive'
                "
            >
                {{ index + 1 }}
            </span>
            <span class="font-medium">{{ step }}</span>
            <span
                v-if="index < steps.length - 1"
                class="hidden h-px flex-1 bg-chart-inactive sm:mx-3 sm:block"
            />
        </li>
    </ol>
</template>
