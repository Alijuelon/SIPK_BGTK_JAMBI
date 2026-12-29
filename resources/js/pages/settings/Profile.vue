<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { IdCard, Landmark, Mail, Percent, Save, Send, UserRound } from '@lucide/vue';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DetailItem from '@/components/DetailItem.vue';
import FormField from '@/components/FormField.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Profil',
                href: edit(),
            },
        ],
    },
});

const props = defineProps<{ maskedIdentity?: { nik?: string | null; account?: string | null; tax_id?: string | null } }>();

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <Head title="Profil" />

    <div class="space-y-3">
        <Heading
            variant="small"
            title="Profil"
            description="Perbarui nama dan alamat email Anda"
        />

        <Form
            v-bind="ProfileController.update.form()"
            class="space-y-3"
            v-slot="{ errors, processing }"
        >
            <FormField label="Nama" for-id="name" required>
                <Input
                    id="name"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                    placeholder="Nama lengkap"
                    :icon="UserRound"
                />
                <InputError :message="errors.name" />
            </FormField>

            <FormField label="Alamat email" for-id="email" required>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    placeholder="Alamat email"
                    :icon="Mail"
                />
                <InputError :message="errors.email" />
            </FormField>

            <div v-if="page.props.mustVerifyEmail && !user.email_verified_at" class="space-y-2">
                <p class="text-body text-ink-secondary">
                    Alamat email Anda belum terverifikasi.
                    <Link
                        :href="send()"
                        as="button"
                        class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-primary underline underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current!"
                    >
                        <Send class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Kirim ulang email verifikasi.
                    </Link>
                </p>

                <div
                    v-if="page.props.status === 'verification-link-sent'"
                    class="rounded-input border border-tag-green-bg bg-tag-green-bg px-3 py-2 text-body font-medium text-tag-green-text"
                >
                    Tautan verifikasi baru telah dikirim ke alamat email Anda.
                </div>
            </div>

            <div class="flex items-center gap-3">
                <Button :disabled="processing" data-test="update-profile-button">
                    <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Simpan
                </Button>
            </div>
        </Form>

        <section class="panel-surface p-4">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <IdCard class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Identitas & Rekening Tersamar
            </h2>
            <p class="mt-1 text-small text-ink-secondary">
                Data sensitif hanya ditampilkan tersamar. Perubahan dilakukan melalui panitia atau pengaturan profil pendaftaran.
            </p>
            <dl class="mt-3 grid gap-2 sm:grid-cols-3">
                <DetailItem
                    label="NIK"
                    :value="props.maskedIdentity?.nik || 'Belum tersedia'"
                    :icon="IdCard"
                    class="soft-inner p-3"
                />
                <DetailItem
                    label="Rekening"
                    :value="props.maskedIdentity?.account || 'Belum tersedia'"
                    :icon="Landmark"
                    class="soft-inner p-3"
                />
                <DetailItem
                    label="NPWP"
                    :value="props.maskedIdentity?.tax_id || 'Belum tersedia'"
                    :icon="Percent"
                    class="soft-inner p-3"
                />
            </dl>
        </section>
    </div>
</template>
