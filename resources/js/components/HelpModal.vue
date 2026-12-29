<script setup lang="ts">
import Modal from '@/components/Modal.vue';
import { Button } from '@/components/ui/button';

const props = withDefaults(defineProps<{ open?: boolean }>(), { open: false });
const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();
</script>

<template>
    <Modal
        :open="props.open"
        title="Bantuan"
        description="Gunakan pencarian atau pilih menu di sidebar untuk memulai."
        @update:open="emit('update:open', $event)"
    >
        <div class="space-y-3">
            <div class="soft-inner p-4">
                <p class="text-body font-semibold text-ink">Pintasan</p>
                <p class="mt-1 text-body text-ink-secondary">
                    Tekan <kbd class="rounded-input border border-border bg-surface px-1.5 py-0.5 text-small font-semibold text-ink">Ctrl</kbd>
                    +
                    <kbd class="rounded-input border border-border bg-surface px-1.5 py-0.5 text-small font-semibold text-ink">K</kbd>
                    untuk membuka pencarian program.
                </p>
            </div>
            <div class="soft-inner p-4">
                <p class="text-body font-semibold text-ink">Butuh bantuan lain?</p>
                <p class="mt-1 text-body text-ink-secondary">
                    Hubungi admin BGTK setempat melalui menu kontak yang tersedia di halaman publik.
                </p>
            </div>
        </div>
        <template #footer>
            <Button type="button" @click="emit('update:open', false)">Tutup</Button>
        </template>
    </Modal>
</template>
