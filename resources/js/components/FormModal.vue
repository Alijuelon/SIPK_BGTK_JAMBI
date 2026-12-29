<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

const props = withDefaults(
    defineProps<{
        open?: boolean;
        title: string;
        description?: string;
        formId?: string;
        submitLabel?: string;
        processingLabel?: string;
        cancelLabel?: string;
        processing?: boolean;
        submitDisabled?: boolean;
        destructive?: boolean;
        size?: 'md' | 'lg' | 'xl';
    }>(),
    {
        open: false,
        submitLabel: 'Simpan',
        processingLabel: 'Menyimpan...',
        cancelLabel: 'Batal',
        processing: false,
        submitDisabled: false,
        destructive: false,
        size: 'md',
    },
);

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const sizeClass = {
    md: 'max-w-lg',
    lg: 'max-w-2xl',
    xl: 'max-w-4xl',
};

const onUpdateOpen = (value: boolean) => {
    if (!value && props.processing) return;
    emit('update:open', value);
};

const cancel = () => {
    if (props.processing) return;
    emit('update:open', false);
};
</script>

<template>
    <Modal
        :open="props.open"
        :title="props.title"
        :description="props.description"
        :class="sizeClass[props.size]"
        overlay-class="form-modal-overlay"
        @update:open="onUpdateOpen"
    >
        <slot />
        <template #footer>
            <Button
                type="button"
                variant="secondary"
                :disabled="props.processing"
                @click="cancel"
            >
                {{ props.cancelLabel }}
            </Button>
            <Button
                v-if="props.formId"
                type="submit"
                :form="props.formId"
                :variant="props.destructive ? 'destructive' : 'default'"
                :disabled="props.processing || props.submitDisabled"
            >
                <Spinner v-if="props.processing" />
                {{
                    props.processing
                        ? props.processingLabel
                        : props.submitLabel
                }}
            </Button>
            <slot name="footer" />
        </template>
    </Modal>
</template>
