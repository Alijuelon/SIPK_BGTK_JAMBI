<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { KeyRound, Mail, Send } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import Panel from '@/components/Panel.vue';
import { login } from '@/routes';
import { email } from '@/routes/password';
defineOptions({ layout: { title: 'Lupa kata sandi', description: 'Masukkan email untuk menerima tautan pengaturan ulang' } });
defineProps<{ status?: string }>();
</script>
<template>
    <Head title="Lupa Kata Sandi" />
    <div class="mx-auto w-full max-w-md py-2 sm:py-8">
        <Panel>
            <div class="card-surface p-6 sm:p-8">
                <div class="mb-3 text-center">
                    <span class="mx-auto mb-3 inline-flex size-10 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text" aria-hidden="true">
                        <KeyRound class="size-5" stroke-width="1.75" />
                    </span>
                    <h1 class="text-page-title text-ink">Lupa kata sandi</h1>
                    <p class="mt-1 text-body text-ink-secondary">Masukkan email untuk menerima tautan pengaturan ulang</p>
                </div>
                <div v-if="status" class="mb-3 rounded-inner bg-tag-green-bg p-3 text-center text-body font-medium text-tag-green-text">{{ status }}</div>
                <Form v-bind="email.form()" v-slot="{ errors, processing }" class="space-y-3">
                    <div class="grid gap-2">
                        <Label for="email">Email</Label>
                        <Input id="email" type="email" name="email" required autocomplete="email" v-focus placeholder="nama@email.com" :icon="Mail" />
                        <InputError :message="errors.email" />
                    </div>
                    <Button class="w-full" :disabled="processing"><Spinner v-if="processing" /><Send v-else class="size-4" stroke-width="1.75" aria-hidden="true" />Kirim tautan pengaturan ulang</Button>
                    <p v-if="errors.email" class="text-center text-body text-danger">Email tidak terdaftar atau permintaan tidak dapat diproses.</p>
                </Form>
                <p class="mt-5 text-center text-body text-ink-secondary">Kembali ke <TextLink :href="login()">Masuk</TextLink></p>
            </div>
        </Panel>
    </div>
</template>
