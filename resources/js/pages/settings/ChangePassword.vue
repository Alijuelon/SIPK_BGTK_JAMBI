<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { KeyRound, Lock, Save, ShieldCheck } from '@lucide/vue';
import FormField from '@/components/FormField.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Ganti Kata Sandi',
                href: '/ganti-kata-sandi',
            },
        ],
    },
});

const props = defineProps<{
    passwordRules: string;
    forced: boolean;
}>();

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.put('/ganti-kata-sandi', {
        preserveScroll: true,
        onFinish: () => form.reset('current_password', 'password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="Ganti Kata Sandi" />

    <div class="space-y-3">
        <Heading
            variant="small"
            title="Ganti kata sandi"
            :description="
                props.forced
                    ? 'Demi keamanan akun, Anda wajib mengganti kata sandi awal sebelum melanjutkan.'
                    : 'Gunakan kata sandi yang panjang dan acak agar akun Anda tetap aman.'
            "
        />

        <form class="space-y-3" @submit.prevent="submit">
            <FormField label="Kata sandi saat ini" for-id="current_password" required>
                <PasswordInput
                    id="current_password"
                    v-model="form.current_password"
                    name="current_password"
                    autocomplete="current-password"
                    placeholder="Kata sandi saat ini"
                    :icon="Lock"
                />
                <InputError :message="form.errors.current_password" />
            </FormField>

            <FormField label="Kata sandi baru" for-id="password" required>
                <PasswordInput
                    id="password"
                    v-model="form.password"
                    name="password"
                    autocomplete="new-password"
                    placeholder="Kata sandi baru"
                    :passwordrules="props.passwordRules"
                    :icon="KeyRound"
                />
                <InputError :message="form.errors.password" />
            </FormField>

            <FormField label="Konfirmasi kata sandi baru" for-id="password_confirmation" required>
                <PasswordInput
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    name="password_confirmation"
                    autocomplete="new-password"
                    placeholder="Ulangi kata sandi baru"
                    :icon="ShieldCheck"
                />
                <InputError :message="form.errors.password_confirmation" />
            </FormField>

            <Button type="submit" :disabled="form.processing">
                <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                Simpan kata sandi
            </Button>
        </form>
    </div>
</template>
