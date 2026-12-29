<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { LogOut, Mail, Send } from '@lucide/vue';
import { ref } from 'vue';
import LogoutConfirmModal from '@/components/LogoutConfirmModal.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import Panel from '@/components/Panel.vue';
import { send } from '@/routes/verification';
defineOptions({ layout: { title: 'Verifikasi email', description: 'Konfirmasi alamat email untuk melanjutkan' } });
defineProps<{ status?: string }>();
const logoutOpen = ref(false);
</script>
<template>
    <Head title="Verifikasi Email" />
    <div class="mx-auto w-full max-w-md py-2 sm:py-8">
        <Panel>
            <div class="card-surface p-6 sm:p-8">
                <div class="mb-3 text-center">
                    <span class="mx-auto mb-3 inline-flex size-10 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text" aria-hidden="true">
                        <Mail class="size-5" stroke-width="1.75" />
                    </span>
                    <h1 class="text-page-title text-ink">Verifikasi email</h1>
                    <p class="mt-1 text-body text-ink-secondary">Konfirmasi alamat email untuk melanjutkan</p>
                </div>
                <div v-if="status === 'verification-link-sent'" class="mb-3 rounded-inner bg-tag-green-bg p-3 text-center text-body font-medium text-tag-green-text">Tautan verifikasi baru telah dikirim.</div>
                <div class="space-y-3 text-center">
                    <p class="text-body leading-6 text-ink-secondary">Periksa kotak masuk email Anda. Tautan verifikasi memiliki masa berlaku terbatas.</p>
                    <Form v-bind="send.form()" v-slot="{ processing, errors }">
                        <Button :disabled="processing" class="w-full">
                            <Spinner v-if="processing" /><Send v-else class="size-4" stroke-width="1.75" aria-hidden="true" />Kirim ulang email verifikasi
                        </Button>
                        <p v-if="errors.email" class="mt-3 text-body text-danger">Tautan gagal dikirim. Coba lagi.</p>
                    </Form>
                    <button
                        type="button"
                        class="mx-auto flex min-h-11 w-fit items-center justify-center gap-1.5 text-body text-primary underline decoration-primary/35 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-primary"
                        data-test="logout-button"
                        @click="logoutOpen = true"
                    >
                        <LogOut class="size-4" stroke-width="1.75" aria-hidden="true" />
                        Keluar
                    </button>
                </div>
            </div>
        </Panel>
    </div>
    <LogoutConfirmModal v-model:open="logoutOpen" />
</template>
