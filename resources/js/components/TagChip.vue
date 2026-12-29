<script setup lang="ts">
import { X } from '@lucide/vue';
import { computed } from 'vue';
import { cn } from '@/lib/utils';

export type TagTone = 'blue' | 'teal' | 'amber' | 'rose' | 'green' | 'slate' | 'red';

const toneClasses: Record<TagTone, string> = {
    blue: 'bg-tag-blue-bg text-tag-blue-text',
    teal: 'bg-tag-teal-bg text-tag-teal-text',
    amber: 'bg-tag-amber-bg text-tag-amber-text',
    rose: 'bg-tag-rose-bg text-tag-rose-text',
    green: 'bg-tag-green-bg text-tag-green-text',
    slate: 'bg-tag-slate-bg text-tag-slate-text',
    red: 'bg-tag-red-bg text-tag-red-text',
};

const props = withDefaults(
    defineProps<{
        tone?: TagTone;
        removable?: boolean;
        removeLabel?: string;
        class?: string;
    }>(),
    {
        tone: 'slate',
        removable: false,
        removeLabel: 'Hapus',
    },
);

defineEmits<{
    (e: 'remove'): void;
}>();

const effectiveTone = computed<TagTone>(() => (props.removable ? 'slate' : props.tone));
const toneClass = computed(() => toneClasses[effectiveTone.value]);
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-pill px-2.5 py-1 text-tag whitespace-nowrap"
        :class="cn(toneClass, props.class)"
    >
        <slot />
        <button
            v-if="removable"
            type="button"
            class="-m-1 inline-flex size-6 shrink-0 items-center justify-center rounded-pill text-tag-slate-text transition-colors hover:bg-tag-slate-text/10"
            :aria-label="removeLabel"
            @click.stop="$emit('remove')"
        >
            <X class="size-3" stroke-width="2" />
        </button>
    </span>
</template>
