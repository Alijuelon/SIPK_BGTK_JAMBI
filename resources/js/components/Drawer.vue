<script setup lang="ts">
import { X } from '@lucide/vue';
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { computed } from 'vue';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        open?: boolean;
        title?: string;
        description?: string;
        side?: 'right' | 'left' | 'bottom';
        class?: string;
    }>(),
    {
        open: false,
        side: 'right',
    },
);

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const positionClass = computed(() => {
    switch (props.side) {
        case 'left':
            return 'inset-y-3 left-3 w-[calc(100%-1.5rem)] max-w-md';
        case 'bottom':
            return 'inset-x-3 bottom-3 max-h-[85vh]';
        default:
            return 'inset-y-3 right-3 w-[calc(100%-1.5rem)] max-w-md';
    }
});
</script>

<template>
    <DialogRoot :open="props.open" @update:open="emit('update:open', $event)">
        <DialogPortal>
            <DialogOverlay
                class="modal-overlay data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 fixed inset-0 z-50"
            />
            <DialogContent
                data-slot="drawer"
                :class="
                    cn(
                        'data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 fixed z-50 flex flex-col focus:outline-none',
                        positionClass,
                        props.class,
                    )
                "
            >
                <div class="panel flex h-full min-h-0 flex-col">
                    <div class="card-surface flex min-h-0 flex-1 flex-col overflow-hidden">
                        <div class="mb-4 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <DialogTitle
                                    v-if="title"
                                    class="text-card-title text-ink"
                                >
                                    {{ title }}
                                </DialogTitle>
                                <DialogDescription
                                    v-if="description"
                                    class="mt-1 text-body text-ink-muted"
                                >
                                    {{ description }}
                                </DialogDescription>
                            </div>
                            <DialogClose as-child>
                                <button
                                    type="button"
                                    class="btn-icon shrink-0"
                                    aria-label="Tutup"
                                >
                                    <X class="size-4" stroke-width="1.75" />
                                </button>
                            </DialogClose>
                        </div>

                        <div class="min-h-0 flex-1 overflow-y-auto">
                            <slot />
                        </div>

                        <div
                            v-if="$slots.footer"
                            class="mt-4 flex flex-wrap justify-end gap-2 border-t border-border pt-4"
                        >
                            <slot name="footer" />
                        </div>
                    </div>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
