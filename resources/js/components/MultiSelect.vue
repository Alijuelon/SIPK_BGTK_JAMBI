<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import TagChip from '@/components/TagChip.vue';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export type MultiSelectOption = { label: string; value: string };

const props = withDefaults(
    defineProps<{
        modelValue?: string[];
        options: MultiSelectOption[];
        placeholder?: string;
        label?: string;
        error?: string;
        hint?: string;
        disabled?: boolean;
    }>(),
    {
        modelValue: () => [],
        placeholder: 'Pilih opsi',
        disabled: false,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: string[]): void;
}>();

const selected = computed(() =>
    props.options.filter((option) => props.modelValue.includes(option.value)),
);

const toggle = (value: string) => {
    if (props.disabled) return;
    const next = props.modelValue.includes(value)
        ? props.modelValue.filter((item) => item !== value)
        : [...props.modelValue, value];
    emit('update:modelValue', next);
};

const remove = (value: string) => {
    emit(
        'update:modelValue',
        props.modelValue.filter((item) => item !== value),
    );
};
</script>

<template>
    <div class="space-y-1.5">
        <label v-if="label" class="block text-body font-semibold text-ink">
            {{ label }}
        </label>
        <div
            class="flex min-h-11 w-full flex-wrap items-center gap-1.5 rounded-input border border-input-border bg-surface px-2 py-1.5 transition-[border-color,box-shadow] focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/35 md:min-h-10"
            :class="[
                error ? 'border-danger' : '',
                disabled ? 'bg-surface-soft opacity-60' : '',
            ]"
        >
            <TagChip
                v-for="option in selected"
                :key="option.value"
                removable
                :remove-label="`Hapus ${option.label}`"
                @remove="remove(option.value)"
            >
                {{ option.label }}
            </TagChip>

            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <button
                        type="button"
                        class="ml-auto inline-flex min-h-11 min-w-11 items-center justify-center gap-1 rounded-input px-2 text-body text-ink-muted transition-colors hover:bg-surface-soft hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35 disabled:pointer-events-none md:min-h-8 md:min-w-8"
                        :aria-label="label ?? 'Pilih opsi'"
                        :disabled="disabled"
                    >
                        <span v-if="selected.length === 0" class="px-1">{{
                            placeholder
                        }}</span>
                        <ChevronDown class="size-4" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="w-56">
                    <DropdownMenuCheckboxItem
                        v-for="option in options"
                        :key="option.value"
                        :model-value="modelValue.includes(option.value)"
                        @update:model-value="toggle(option.value)"
                    >
                        {{ option.label }}
                    </DropdownMenuCheckboxItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
        <p v-if="error" class="text-small font-medium text-danger" role="alert">
            {{ error }}
        </p>
        <p v-else-if="hint" class="text-small text-ink-muted">{{ hint }}</p>
    </div>
</template>
