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
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        open?: boolean;
        title?: string;
        description?: string;
        class?: string;
        overlayClass?: string;
    }>(),
    { open: false },
);

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();
</script>

<template>
    <DialogRoot :open="props.open" @update:open="emit('update:open', $event)">
        <DialogPortal>
            <DialogOverlay
                :class="
                    cn(
                        'modal-overlay data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 fixed inset-0 z-50',
                        props.overlayClass,
                    )
                "
            />
            <DialogContent
                data-slot="modal"
                :class="
                    cn(
                        'data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 fixed top-1/2 left-1/2 z-50 w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 focus:outline-none',
                        props.class,
                    )
                "
            >
                <div class="panel">
                    <div class="card-surface max-h-[85vh] overflow-y-auto">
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
                                    class="mt-1 whitespace-pre-line text-body text-ink-muted"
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

                        <slot />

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
