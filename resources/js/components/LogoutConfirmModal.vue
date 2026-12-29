<script setup lang="ts">
import { Form, router } from '@inertiajs/vue3';
import { LogOut } from '@lucide/vue';
import Modal from '@/components/Modal.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';

const props = withDefaults(defineProps<{ open?: boolean }>(), { open: false });
const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const close = () => emit('update:open', false);
</script>

<template>
    <Modal
        :open="props.open"
        title="Keluar dari akun?"
        description="Pastikan pekerjaan Anda sudah tersimpan. Anda perlu masuk kembali untuk melanjutkan."
        @update:open="emit('update:open', $event)"
    >
        <div
            class="flex items-start gap-3 rounded-input border border-danger/30 bg-tag-red-bg p-3"
        >
            <LogOut
                class="mt-0.5 size-4 shrink-0 text-danger"
                stroke-width="1.75"
            />
            <p class="text-body text-ink-secondary">
                Sesi Anda akan diakhiri di perangkat ini.
            </p>
        </div>
        <template #footer>
            <Form
                v-bind="logout.form()"
                class="flex w-full flex-wrap justify-end gap-2"
                @success="router.flushAll()"
                v-slot="{ processing }"
            >
                <Button
                    type="button"
                    variant="secondary"
                    :disabled="processing"
                    @click="close"
                >
                    Batal
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    :disabled="processing"
                    data-test="confirm-logout-button"
                >
                    <Spinner v-if="processing" />
                    Keluar
                </Button>
            </Form>
        </template>
    </Modal>
</template>
