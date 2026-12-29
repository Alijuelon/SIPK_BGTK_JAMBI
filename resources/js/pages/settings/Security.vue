<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { KeyRound, Lock, Save, ShieldCheck } from '@lucide/vue';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import FormField from '@/components/FormField.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { edit } from '@/routes/security';
import type { Props as ManagePasskeysProps } from '@/components/ManagePasskeys.vue';
import ManagePasskeys from '@/components/ManagePasskeys.vue';
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';

// oxfmt-ignore
type Props = {
    passwordRules: string;
} & ManagePasskeysProps &
    ManageTwoFactorProps;

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Keamanan Akun',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Keamanan Akun" />

    <div class="space-y-3">
        <Heading
            variant="small"
            title="Ubah kata sandi"
            description="Gunakan kata sandi yang panjang dan acak agar akun Anda tetap aman"
        />

        <Form
            v-bind="SecurityController.update.form()"
            :options="{
                preserveScroll: true,
            }"
            reset-on-success
            :reset-on-error="[
                'password',
                'password_confirmation',
                'current_password',
            ]"
            class="space-y-3"
            v-slot="{ errors, processing }"
        >
            <FormField label="Kata sandi saat ini" for-id="current_password" required>
                <PasswordInput
                    id="current_password"
                    name="current_password"
                    autocomplete="current-password"
                    placeholder="Kata sandi saat ini"
                    :icon="Lock"
                />
                <InputError :message="errors.current_password" />
            </FormField>

            <FormField label="Kata sandi baru" for-id="password" required>
                <PasswordInput
                    id="password"
                    name="password"
                    autocomplete="new-password"
                    placeholder="Kata sandi baru"
                    :passwordrules="props.passwordRules"
                    :icon="KeyRound"
                />
                <InputError :message="errors.password" />
            </FormField>

            <FormField label="Konfirmasi kata sandi" for-id="password_confirmation" required>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    autocomplete="new-password"
                    placeholder="Konfirmasi kata sandi"
                    :passwordrules="props.passwordRules"
                    :icon="ShieldCheck"
                />
                <InputError :message="errors.password_confirmation" />
            </FormField>

            <div class="flex items-center gap-3">
                <Button
                    :disabled="processing"
                    data-test="update-password-button"
                >
                    <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Simpan
                </Button>
            </div>
        </Form>
    </div>

    <ManageTwoFactor
        :canManageTwoFactor="canManageTwoFactor"
        :requiresConfirmation="requiresConfirmation"
        :twoFactorEnabled="twoFactorEnabled"
    />

    <ManagePasskeys
        :canManagePasskeys="canManagePasskeys"
        :passkeys="passkeys"
    />
</template>
