<script setup lang="ts">
import { Button, buttonVariants } from '@/components/ui/button';
import Modal from '@/components/Modal.vue';

const props = withDefaults(
    defineProps<{
        open?: boolean;
        src?: string | null;
        downloadHref?: string | null;
        title?: string;
        description?: string;
    }>(),
    {
        open: false,
        src: null,
        downloadHref: null,
        title: 'Pratinjau Dokumen',
        description: 'Pratinjau PDF ditampilkan di dalam pop-up.',
    },
);

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();
</script>

<template>
    <Modal
        :open="props.open"
        :title="props.title"
        :description="props.description"
        class="max-w-5xl"
        @update:open="emit('update:open', $event)"
    >
        <div
            v-if="props.src"
            class="overflow-hidden rounded-inner border border-border bg-surface-soft"
        >
            <iframe
                :src="props.src"
                :title="props.title"
                class="h-[70vh] w-full"
                loading="lazy"
            ></iframe>
        </div>
        <template #footer>
            <a
                v-if="props.downloadHref"
                :href="props.downloadHref"
                :class="buttonVariants({ size: 'sm' })"
            >
                Unduh PDF
            </a>
            <a
                v-if="props.src"
                :href="props.src"
                target="_blank"
                rel="noopener"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                Buka di tab baru
            </a>
            <Button type="button" variant="secondary" size="sm" @click="emit('update:open', false)">
                Tutup
            </Button>
        </template>
    </Modal>
</template>
