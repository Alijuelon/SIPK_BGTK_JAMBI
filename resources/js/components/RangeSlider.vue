<script setup lang="ts">
import { computed } from 'vue';
import { Slider } from '@/components/ui/slider';

const props = withDefaults(
    defineProps<{
        modelValue?: number[];
        min?: number;
        max?: number;
        step?: number;
        label?: string;
        hint?: string;
        error?: string;
        disabled?: boolean;
        formatValue?: (value: number) => string;
    }>(),
    {
        min: 0,
        max: 100,
        step: 1,
        disabled: false,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: number[]): void;
}>();

const values = computed<number[]>(() =>
    props.modelValue && props.modelValue.length > 0
        ? props.modelValue
        : [props.min, props.max],
);

const format = (value: number) =>
    props.formatValue ? props.formatValue(value) : String(value);

const startLabel = computed(() => format(values.value[0] ?? props.min));
const endLabel = computed(
    () => format(values.value[values.value.length - 1] ?? props.max),
);

const onUpdate = (value: number[] | undefined) => {
    if (!value) return;
    emit('update:modelValue', value);
};
</script>

<template>
    <div class="space-y-1.5">
        <label v-if="label" class="block text-body font-semibold text-ink">
            {{ label }}
        </label>
        <Slider
            :model-value="values"
            :min="min"
            :max="max"
            :step="step"
            :disabled="disabled"
            :aria-invalid="error ? 'true' : undefined"
            :aria-label="label"
            @update:model-value="onUpdate"
        />
        <div class="flex items-center justify-between text-small font-medium text-ink-secondary">
            <span class="tabular-nums">{{ startLabel }}</span>
            <span class="tabular-nums">{{ endLabel }}</span>
        </div>
        <p v-if="error" class="text-small font-medium text-danger" role="alert">
            {{ error }}
        </p>
        <p v-else-if="hint" class="text-small text-ink-muted">{{ hint }}</p>
    </div>
</template>
