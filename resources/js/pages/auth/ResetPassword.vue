<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { KeyRound, Lock, Mail, Save } from '@lucide/vue';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import Panel from '@/components/Panel.vue';
import { update } from '@/routes/password';
defineOptions({ layout: { title: 'Atur ulang kata sandi', description: 'Buat kata sandi baru untuk akun Anda' } });
const props = defineProps<{ token: string; email: string; passwordRules: string }>();
const inputEmail = ref(props.email);
</script>
<template>
    <Head title="Atur Ulang Kata Sandi" />
    <div class="mx-auto w-full max-w-md py-2 sm:py-8">
        <Panel>
            <div class="card-surface p-6 sm:p-8">
                <div class="mb-3 text-center">
                    <span class="mx-auto mb-3 inline-flex size-10 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text" aria-hidden="true">
                        <KeyRound class="size-5" stroke-width="1.75" />
                    </span>
                    <h1 class="text-page-title text-ink">Atur ulang kata sandi</h1>
                    <p class="mt-1 text-body text-ink-secondary">Buat kata sandi baru untuk akun Anda</p>
                </div>
                <Form v-bind="update.form()" :transform="(data) => ({ ...data, token, email })" :reset-on-success="['password', 'password_confirmation']" v-slot="{ errors, processing }" class="space-y-3">
                    <div class="grid gap-2">
                        <Label for="email">Email</Label>
                        <Input id="email" name="email" type="email" v-model="inputEmail" readonly class="bg-surface-soft" :icon="Mail" />
                        <InputError :message="errors.email" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="password">Kata sandi baru</Label>
                        <PasswordInput id="password" name="password" required autocomplete="new-password" placeholder="Kata sandi baru" :passwordrules="passwordRules" :icon="Lock" />
                        <InputError :message="errors.password" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="password_confirmation">Konfirmasi kata sandi</Label>
                        <PasswordInput id="password_confirmation" name="password_confirmation" required autocomplete="new-password" placeholder="Ulangi kata sandi" :passwordrules="passwordRules" :icon="Lock" />
                        <InputError :message="errors.password_confirmation" />
                    </div>
                    <Button class="w-full" :disabled="processing"><Spinner v-if="processing" /><Save v-else class="size-4" stroke-width="1.75" aria-hidden="true" />Simpan kata sandi</Button>
                    <p v-if="errors.token" class="text-center text-body text-danger">Tautan kedaluwarsa atau tidak valid. Minta tautan baru.</p>
                </Form>
            </div>
        </Panel>
    </div>
</template>
