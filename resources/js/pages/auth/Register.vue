<script setup lang="ts">
import { computed, ref } from 'vue';
import { Form, Head } from '@inertiajs/vue3';
import { Lock, Mail, Phone, ShieldCheck, UserCheck, UserPlus, UserRound } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import Panel from '@/components/Panel.vue';
import { store } from '@/routes/register';
import { login as loginRoute } from '@/routes';
defineProps<{ passwordRules:string }>(); const phone=ref(''); const privacy=ref(false); const password=ref(''); const showPolicy=ref(false); const phoneError=computed(()=>phone.value && !/^08[0-9]{8,13}$/.test(phone.value) ? 'Gunakan format Indonesia, contoh 081234567890.' : ''); const privacyError=computed(()=>!privacy.value ? 'Persetujuan privasi wajib dicentang.' : ''); const valid=computed(()=>!phoneError.value && privacy.value); const requirements=computed(()=>[{label:'Minimal 8 karakter',ok:password.value.length>=8},{label:'Mengandung huruf besar',ok:/[A-Z]/.test(password.value)},{label:'Mengandung angka',ok:/[0-9]/.test(password.value)}]);
defineOptions({ layout:{ title:'Daftar akun', description:'Buat akun SIPK BGTK untuk mengikuti program' } });
</script>
<template>
    <Head title="Daftar" />
    <div class="mx-auto w-full max-w-lg py-2 sm:py-8">
        <Panel>
            <div class="card-surface p-6 sm:p-8">
                <div class="mb-3 text-center">
                    <span class="mx-auto mb-3 inline-flex size-10 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text" aria-hidden="true">
                        <UserPlus class="size-5" stroke-width="1.75" />
                    </span>
                    <h1 class="text-page-title text-ink">Daftar akun</h1>
                    <p class="mt-1 text-body text-ink-secondary">Buat akun SIPK BGTK untuk mengikuti program</p>
                </div>
                <Form v-bind="store.form()" :reset-on-success="['password','password_confirmation']" v-slot="{ errors, processing }" class="flex flex-col gap-3" @submit="(event:Event)=>{if(!valid)event.preventDefault()}">
                    <div class="grid gap-3">
                        <div class="grid gap-2">
                            <Label for="name">Nama lengkap</Label>
                            <Input id="name" name="name" required autocomplete="name" placeholder="Nama lengkap" v-focus :icon="UserRound" />
                            <InputError :message="errors.name" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="email">Email</Label>
                            <Input id="email" name="email" type="email" required autocomplete="email" placeholder="nama@email.com" :icon="Mail" />
                            <InputError :message="errors.email" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="phone">Nomor HP</Label>
                            <Input id="phone" name="phone" v-model="phone" type="tel" required autocomplete="tel" placeholder="081234567890" :icon="Phone" />
                            <p v-if="phoneError" class="text-body text-danger">{{ phoneError }}</p>
                            <InputError :message="errors.phone" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="password">Kata sandi</Label>
                            <PasswordInput id="password" name="password" v-model="password" required autocomplete="new-password" placeholder="Kata sandi" :passwordrules="passwordRules" :icon="Lock" />
                            <div class="grid gap-1 text-small text-ink-muted">
                                <span v-for="item in requirements" :key="item.label" :class="item.ok ? 'text-success' : ''">{{ item.ok ? '✓' : '○' }} {{ item.label }}</span>
                            </div>
                            <InputError :message="errors.password" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="password_confirmation">Konfirmasi kata sandi</Label>
                            <PasswordInput id="password_confirmation" name="password_confirmation" required autocomplete="new-password" placeholder="Ulangi kata sandi" :passwordrules="passwordRules" :icon="Lock" />
                            <InputError :message="errors.password_confirmation" />
                        </div>
                        <label class="flex min-h-11 items-center gap-3 text-body text-ink">
                            <input v-model="privacy" name="privacy_accepted" type="checkbox" class="mt-0.5 size-4 shrink-0 rounded-input accent-primary" />
                            <span>Saya menyetujui <button type="button" class="inline-flex min-h-11 items-center font-semibold text-primary underline underline-offset-2" @click="showPolicy=true">kebijakan privasi</button>.</span>
                        </label>
                        <p v-if="privacyError && !privacy" class="-mt-2 text-body text-danger">{{ privacyError }}</p>
                        <InputError :message="errors.privacy_accepted" />
                        <Button type="submit" class="w-full" :disabled="processing || !valid">
                            <Spinner v-if="processing" /><UserCheck v-else class="size-4" stroke-width="1.75" aria-hidden="true" />{{ processing ? 'Mendaftarkan...' : 'Daftar' }}
                        </Button>
                    </div>
                    <div class="text-center text-body text-ink-secondary">Sudah punya akun? <TextLink :href="loginRoute()">Masuk</TextLink></div>
                </Form>
            </div>
        </Panel>
    </div>

    <div v-if="showPolicy" class="modal-overlay fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Kebijakan privasi" @click.self="showPolicy=false">
        <Panel class="w-full max-w-md">
            <div class="card-surface p-6">
                <h2 class="flex items-center gap-2 text-card-title text-ink"><ShieldCheck class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />Kebijakan privasi</h2>
                <p class="mt-3 text-body leading-6 text-ink-secondary">Data digunakan untuk pendaftaran dan pelaksanaan program SIPK BGTK.</p>
                <Button variant="secondary" class="mt-5" @click="showPolicy=false">Tutup</Button>
            </div>
        </Panel>
    </div>
</template>
