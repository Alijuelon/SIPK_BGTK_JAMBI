<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { ArrowRight, KeyRound, ShieldCheck } from '@lucide/vue';
import { computed, ref, watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Kode pemulihan',
            description:
                'Masukkan salah satu kode pemulihan untuk melanjutkan.',
            buttonText: 'gunakan kode autentikasi',
        };
    }

    return {
        title: 'Kode autentikasi',
        description:
            'Masukkan kode 6 digit dari aplikasi autentikator.',
        buttonText: 'gunakan kode pemulihan',
    };
});

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};
</script>

<template>
    <Head title="Verifikasi 2FA" />

    <div class="mx-auto w-full max-w-md py-2 sm:py-8">
        <Panel>
            <div class="card-surface p-6 sm:p-8">
                <div class="mb-3 text-center">
                    <span class="mx-auto mb-3 inline-flex size-10 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text" aria-hidden="true">
                        <ShieldCheck class="size-5" stroke-width="1.75" />
                    </span>
                    <h1 class="text-page-title text-ink">{{ authConfigContent.title }}</h1>
                    <p class="mt-1 text-body text-ink-secondary">{{ authConfigContent.description }}</p>
                </div>

                <div class="space-y-3">
                    <template v-if="!showRecoveryInput">
                        <Form
                            v-bind="store.form()"
                            class="space-y-3"
                            reset-on-error
                            @error="code = ''"
                            #default="{ errors, processing, clearErrors }"
                        >
                            <input type="hidden" name="code" :value="code" />
                            <div
                                class="flex flex-col items-center justify-center space-y-3 text-center"
                            >
                                <div class="flex w-full items-center justify-center">
                                    <InputOTP
                                        id="otp"
                                        v-model="code"
                                        :maxlength="6"
                                        :disabled="processing"
                                        autofocus
                                    >
                                        <InputOTPGroup>
                                            <InputOTPSlot
                                                v-for="index in 6"
                                                :key="index"
                                                :index="index - 1"
                                            />
                                        </InputOTPGroup>
                                    </InputOTP>
                                </div>
                                <InputError :message="errors.code" />
                            </div>
                            <Button type="submit" class="w-full" :disabled="processing">
                                Lanjutkan
                                <ArrowRight class="size-4" stroke-width="1.75" aria-hidden="true" />
                            </Button>
                            <div class="text-center text-body text-ink-secondary">
                                <span>atau </span>
                                <button
                                    type="button"
                                    class="font-semibold text-primary underline decoration-primary/35 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-primary"
                                    @click="() => toggleRecoveryMode(clearErrors)"
                                >
                                    {{ authConfigContent.buttonText }}
                                </button>
                            </div>
                        </Form>
                    </template>

                    <template v-else>
                        <Form
                            v-bind="store.form()"
                            class="space-y-3"
                            reset-on-error
                            #default="{ errors, processing, clearErrors }"
                        >
                            <Input
                                name="recovery_code"
                                type="text"
                                placeholder="Masukkan kode pemulihan"
                                v-focus
                                required
                                :icon="KeyRound"
                            />
                            <InputError :message="errors.recovery_code" />
                            <Button type="submit" class="w-full" :disabled="processing">
                                Lanjutkan
                                <ArrowRight class="size-4" stroke-width="1.75" aria-hidden="true" />
                            </Button>

                            <div class="text-center text-body text-ink-secondary">
                                <span>atau </span>
                                <button
                                    type="button"
                                    class="font-semibold text-primary underline decoration-primary/35 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-primary"
                                    @click="() => toggleRecoveryMode(clearErrors)"
                                >
                                    {{ authConfigContent.buttonText }}
                                </button>
                            </div>
                        </Form>
                    </template>
                </div>
            </div>
        </Panel>
    </div>
</template>
