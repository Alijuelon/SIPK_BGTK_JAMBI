<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { IdCard, Landmark, Save, UserRound } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/FormField.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type SchoolOption = { value: number; label: string };
type TaxOption = { value: string; label: string };

const props = defineProps<{
    profile: {
        nuptk: string | null;
        nip: string | null;
        employment_status: string | null;
        rank_grade: string | null;
        position: string | null;
        subject: string | null;
        school_id: number | null;
        school_name: string | null;
        nik: string | null;
    };
    finance: {
        recipient_tax_status: string | null;
        bank_name: string | null;
        account: string | null;
        npwp: string | null;
        verification_status: string | null;
    };
    phone: string | null;
    options: {
        employment_statuses: string[];
        grades: string[];
        tax_statuses: TaxOption[];
        schools: SchoolOption[];
    };
}>();

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const employmentStatus = ref(props.profile.employment_status ?? '');
const rankGrade = ref(props.profile.rank_grade ?? '');
const schoolId = ref(props.profile.school_id?.toString() ?? '');
const taxStatus = ref(props.finance.recipient_tax_status ?? '');

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Profil Master GTK', href: '/settings/master-profile' }],
    },
});
</script>

<template>
    <Head title="Profil Master GTK" />

    <div class="space-y-3">
        <Heading
            variant="small"
            title="Profil Master GTK"
            description="Lengkapi data GTK dan keuangan sekali saja; formulir pendaftaran akan mengisinya otomatis"
        />

        <Form action="/settings/master-profile" method="patch" class="space-y-3" v-slot="{ errors, processing, recentlySuccessful }">
            <section class="panel-surface p-4">
                <h2 class="flex items-center gap-2 text-card-title text-ink">
                    <UserRound class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Data GTK
                </h2>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <FormField label="NIK (16 digit)" for-id="master-nik" :error="errors.nik">
                        <Input
                            id="master-nik"
                            name="nik"
                            :default-value="props.profile.nik ?? ''"
                            inputmode="numeric"
                            maxlength="16"
                            placeholder="16 digit NIK"
                            :icon="IdCard"
                        />
                        <InputError :message="errors.nik" />
                    </FormField>
                    <FormField label="NUPTK" for-id="master-nuptk" :error="errors.nuptk">
                        <Input
                            id="master-nuptk"
                            name="nuptk"
                            :default-value="props.profile.nuptk ?? ''"
                            inputmode="numeric"
                            maxlength="32"
                            placeholder="Nomor unik pegawai"
                        />
                        <InputError :message="errors.nuptk" />
                    </FormField>
                    <FormField label="NIP" for-id="master-nip" :error="errors.nip">
                        <Input
                            id="master-nip"
                            name="nip"
                            :default-value="props.profile.nip ?? ''"
                            inputmode="numeric"
                            maxlength="32"
                            placeholder="Nomor induk pegawai (bila ada)"
                        />
                        <InputError :message="errors.nip" />
                    </FormField>
                    <FormField label="WhatsApp terdaftar" for-id="master-phone">
                        <Input id="master-phone" :model-value="props.phone ?? 'Belum ada'" disabled />
                        <p class="mt-1 text-small text-ink-muted">Nomor ini terikat OTP dan diubah melalui panitia.</p>
                    </FormField>
                    <FormField label="Status kepegawaian" for-id="master-employment" :error="errors.employment_status">
                        <select id="master-employment" name="employment_status" :class="selectClass" v-model="employmentStatus">
                            <option value="">— Pilih status —</option>
                            <option v-for="item in props.options.employment_statuses" :key="item" :value="item">{{ item }}</option>
                        </select>
                        <InputError :message="errors.employment_status" />
                    </FormField>
                    <FormField label="Pangkat/Golongan" for-id="master-grade" :error="errors.rank_grade">
                        <select id="master-grade" name="rank_grade" :class="selectClass" v-model="rankGrade">
                            <option value="">— Pilih golongan —</option>
                            <option v-for="item in props.options.grades" :key="item" :value="item">{{ item }}</option>
                        </select>
                        <InputError :message="errors.rank_grade" />
                    </FormField>
                    <FormField label="Jabatan" for-id="master-position" :error="errors.position">
                        <Input
                            id="master-position"
                            name="position"
                            :default-value="props.profile.position ?? ''"
                            placeholder="Contoh: Guru Kelas"
                        />
                        <InputError :message="errors.position" />
                    </FormField>
                    <FormField label="Mata pelajaran / bidang" for-id="master-subject" :error="errors.subject">
                        <Input
                            id="master-subject"
                            name="subject"
                            :default-value="props.profile.subject ?? ''"
                            placeholder="Contoh: Matematika"
                        />
                        <InputError :message="errors.subject" />
                    </FormField>
                    <FormField label="Satuan pendidikan" for-id="master-school" :error="errors.school_id" class="sm:col-span-2">
                        <select id="master-school" name="school_id" :class="selectClass" v-model="schoolId">
                            <option value="">— Pilih sekolah —</option>
                            <option v-for="item in props.options.schools" :key="item.value" :value="item.value">{{ item.label }}</option>
                        </select>
                        <p v-if="props.profile.school_id && !props.options.schools.some((s) => s.value === props.profile.school_id)" class="mt-1 text-small text-ink-muted">
                            Sekolah saat ini: {{ props.profile.school_name }} (tidak ada di daftar aktif).
                        </p>
                        <InputError :message="errors.school_id" />
                    </FormField>
                </div>
            </section>

            <section class="panel-surface p-4">
                <h2 class="flex items-center gap-2 text-card-title text-ink">
                    <Landmark class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Data Keuangan
                </h2>
                <p class="mt-1 text-small text-ink-secondary">
                    Perubahan data keuangan menyetel ulang verifikasi panitia keuangan ke status belum terverifikasi.
                </p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <FormField label="Nama bank" for-id="master-bank" :error="errors.bank_name">
                        <Input
                            id="master-bank"
                            name="bank_name"
                            :default-value="props.finance.bank_name ?? ''"
                            placeholder="Contoh: Bank Jabar Banten"
                            :icon="Landmark"
                        />
                        <InputError :message="errors.bank_name" />
                    </FormField>
                    <FormField label="Nomor rekening" for-id="master-account" :error="errors.account">
                        <Input
                            id="master-account"
                            name="account"
                            :default-value="props.finance.account ?? ''"
                            placeholder="Nomor rekening"
                        />
                        <InputError :message="errors.account" />
                    </FormField>
                    <FormField label="NPWP" for-id="master-npwp" :error="errors.npwp">
                        <Input
                            id="master-npwp"
                            name="npwp"
                            :default-value="props.finance.npwp ?? ''"
                            placeholder="Nomor NPWP (bila ada)"
                        />
                        <InputError :message="errors.npwp" />
                    </FormField>
                    <FormField label="Status pajak" for-id="master-tax-status" :error="errors.recipient_tax_status">
                        <select id="master-tax-status" name="recipient_tax_status" :class="selectClass" v-model="taxStatus">
                            <option value="">— Pilih status pajak —</option>
                            <option v-for="item in props.options.tax_statuses" :key="item.value" :value="item.value">{{ item.label }}</option>
                        </select>
                        <InputError :message="errors.recipient_tax_status" />
                    </FormField>
                </div>
            </section>

            <div class="flex items-center gap-3">
                <Button :disabled="processing" data-test="save-master-profile">
                    <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Simpan Profil Master
                </Button>
                <p v-if="recentlySuccessful" class="text-small text-tag-green-text">Profil master tersimpan.</p>
            </div>
        </Form>
    </div>
</template>
