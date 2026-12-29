<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Check, Lock, ShieldCheck } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import Panel from '@/components/Panel.vue';
import { store } from '@/routes/password/confirm';
defineOptions({ layout: { title: 'Konfirmasi kata sandi', description: 'Konfirmasi kata sandi sebelum melanjutkan ke area aman' } });
</script>
<template>
    <Head title="Konfirmasi Kata Sandi" />
    <div class="mx-auto w-full max-w-md py-2 sm:py-8">
        <Panel>
            <div class="card-surface p-6 sm:p-8">
                <div class="mb-3 text-center">
                    <span class="mx-auto mb-3 inline-flex size-10 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text" aria-hidden="true">
                        <ShieldCheck class="size-5" stroke-width="1.75" />
                    </span>
                    <h1 class="text-page-title text-ink">Konfirmasi kata sandi</h1>
                    <p class="mt-1 text-body text-ink-secondary">Konfirmasi kata sandi sebelum melanjutkan ke area aman</p>
                </div>
                <Form v-bind="store.form()" reset-on-success v-slot="{ errors, processing }" class="space-y-3">
                    <div class="grid gap-2">
                        <Label for="password">Kata sandi</Label>
                        <PasswordInput id="password" name="password" required autocomplete="current-password" autofocus placeholder="Kata sandi saat ini" :icon="Lock" />
                        <InputError :message="errors.password" />
                    </div>
                    <p v-if="errors.password" class="text-body text-danger">Kata sandi salah atau sesi konfirmasi telah kedaluwarsa.</p>
                    <Button class="w-full" :disabled="processing"><Spinner v-if="processing" /><Check v-else class="size-4" stroke-width="1.75" aria-hidden="true" />Konfirmasi</Button>
                </Form>
            </div>
        </Panel>
    </div>
</template>
