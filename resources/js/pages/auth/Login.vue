<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Lock, LogIn, Mail } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Masuk ke akun',
        description: 'Masukkan email dan kata sandi Anda',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();
</script>

<template>
    <Head title="Masuk" />

    <div
        v-if="status"
        class="mb-4 rounded-inner bg-tag-green-bg p-3 text-center text-body font-medium text-tag-green-text"
    >
        {{ status }}
    </div>

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-3"
    >
        <div class="grid gap-3">
            <div class="grid gap-2">
                <Label for="email">Email</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    v-focus
                    autocomplete="email"
                    placeholder="nama@email.com"
                    :icon="Mail"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between gap-3">
                    <Label for="password">Kata sandi</Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="text-body"
                    >
                        Lupa kata sandi?
                    </TextLink>
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="Kata sandi"
                    :icon="Lock"
                />
                <InputError :message="errors.password" />
            </div>

            <Label for="remember" class="flex min-h-11 items-center gap-3">
                <Checkbox id="remember" name="remember" />
                <span>Ingat saya</span>
            </Label>

            <p
                v-if="errors.email || errors.password"
                class="rounded-inner bg-tag-red-bg p-3 text-body text-tag-red-text"
            >
                Email atau kata sandi salah. Jika terlalu banyak percobaan,
                tunggu sebentar lalu coba lagi.
            </p>

            <Button type="submit" class="w-full" :disabled="processing">
                <Spinner v-if="processing" />
                <LogIn v-else class="size-4" stroke-width="1.75" aria-hidden="true" />
                {{ processing ? 'Memproses...' : 'Masuk' }}
            </Button>
        </div>

        <div class="text-center text-body text-ink-secondary">
            Belum punya akun?
            <TextLink :href="register()">Daftar</TextLink>
        </div>
    </Form>
</template>
