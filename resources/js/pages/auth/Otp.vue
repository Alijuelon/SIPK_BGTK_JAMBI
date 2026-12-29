<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { KeyRound, Mail, ShieldCheck } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';

type Props = {
    destination: string;
    attemptsLeft: number;
    verified?: boolean;
    channel?: string;
    status?: string | null;
    sendError?: string | null;
    debugCode?: string | null;
};
const props = defineProps<Props>();

const digits = ref<string[]>(Array(6).fill(''));
const inputs = ref<HTMLInputElement[]>([]);
const seconds = ref(60);
let timer: ReturnType<typeof setInterval>;

const verification = useForm({ code: '' });
const resending = ref(false);

const code = computed(() => digits.value.join(''));

const paste = (event: ClipboardEvent) => {
    const value = event.clipboardData?.getData('text').replace(/\D/g, '').slice(0, 6) ?? '';
    digits.value = Array.from({ length: 6 }, (_, i) => value[i] ?? '');
    inputs.value[Math.min(value.length, 5)]?.focus();
};

const next = (i: number) => {
    digits.value[i] = digits.value[i].replace(/\D/g, '').slice(0, 1);
    if (digits.value[i] && i < 5) inputs.value[i + 1]?.focus();
};

const verify = () => {
    verification.code = code.value;
    verification.post('/verifikasi-otp', {
        onFinish: () => {
            verification.reset('code');
        },
    });
};

const resend = (channel: 'email') => {
    resending.value = true;
    router.post('/verifikasi-otp/kirim-ulang', { channel }, {
        preserveScroll: true,
        onFinish: () => {
            resending.value = false;
            seconds.value = 60;
        },
    });
};

onMounted(() => {
    timer = setInterval(() => {
        if (seconds.value > 0) seconds.value--;
    }, 1000);
});
onUnmounted(() => clearInterval(timer));

defineOptions({ layout: { title: 'Verifikasi OTP', description: 'Masukkan kode yang dikirim ke kontak Anda' } });
</script>

<template>
    <Head title="Verifikasi OTP" />
    <div class="mx-auto w-full max-w-md py-2 sm:py-8">
        <Panel>
            <div class="card-surface p-6 sm:p-8">
                <div class="mb-3 text-center">
                    <span class="mx-auto mb-3 inline-flex size-10 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text" aria-hidden="true">
                        <KeyRound class="size-5" stroke-width="1.75" />
                    </span>
                    <h1 class="text-page-title text-ink">Verifikasi OTP</h1>
                    <p class="mt-1 text-body text-ink-secondary">Masukkan kode yang dikirim ke kontak Anda</p>
                </div>

                <div class="space-y-3">
                    <p class="text-center text-body text-ink-secondary">
                        Kode dikirim ke <strong class="break-all text-ink">{{ destination }}</strong>
                    </p>
                    <p v-if="status" class="rounded-inner border border-border bg-tag-green-bg p-3 text-center text-body text-tag-green-text">{{ status }}</p>
                    <p v-if="sendError" class="rounded-inner bg-tag-red-bg p-3 text-center text-body text-tag-red-text">{{ sendError }}</p>
                    <p v-if="debugCode" class="rounded-inner bg-tag-amber-bg p-3 text-center text-body text-tag-amber-text">
                        Kode OTP mode lokal: <strong>{{ debugCode }}</strong>
                    </p>

                    <form class="space-y-3" @submit.prevent="verify">
                        <div class="flex justify-center gap-2" @paste.prevent="paste">
                            <input
                                v-for="(_, i) in digits"
                                :key="i"
                                ref="inputs"
                                v-model="digits[i]"
                                inputmode="numeric"
                                maxlength="1"
                                aria-label="Digit OTP"
                                class="h-11 w-full min-w-0 max-w-11 flex-1 rounded-input border border-input-border bg-surface text-center text-card-title font-bold text-ink outline-none transition-[border-color,box-shadow] focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35"
                                @input="next(i)"
                            />
                        </div>
                        <InputError :message="verification.errors.code" />
                        <Button type="submit" class="w-full" :disabled="verification.processing || code.length !== 6">
                            <ShieldCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                            {{ verification.processing ? 'Memverifikasi...' : 'Verifikasi' }}
                        </Button>
                        <p class="text-center text-body text-ink-muted">
                            {{ seconds ? `Kirim ulang dalam 00:${String(seconds).padStart(2, '0')}` : 'Kode telah kedaluwarsa.' }}
                        </p>
                        <p v-if="attemptsLeft <= 0" class="text-center text-body text-danger">Terlalu banyak percobaan.</p>
                    </form>

                    <div class="flex flex-wrap justify-center gap-2">
                        <Button variant="secondary" :disabled="resending || seconds > 0" @click="resend('email')">
                            <Mail class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Kirim via email
                        </Button>
                    </div>
                </div>
            </div>
        </Panel>
    </div>
</template>
