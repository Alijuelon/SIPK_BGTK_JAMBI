<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Building2, CalendarDays, IdCard, Landmark, Mail, MapPin, Pencil, UserRound, WalletCards } from '@lucide/vue';
import { computed, ref } from 'vue';
import DummyFillButton from '@/components/DummyFillButton.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

type Profile = {
    recipient_type: string | null;
    recipient_tax_status: string | null;
    bank_name: string | null;
    account_holder: string | null;
    account_masked: string | null;
    npwp_masked: string | null;
    verification_status: string | null;
    verification_note: string | null;
    nip: string | null;
    birth_place: string | null;
    birth_date: string | null;
    gender: string | null;
    position: string | null;
    rank_grade: string | null;
    work_unit: string | null;
    office_address: string | null;
    email: string | null;
};

const props = defineProps<{
    profile: Profile | null;
    taxStatuses: { value: string; label: string }[];
    genders: string[];
}>();

const page = usePage();
const account = computed(() => page.props.auth.user);

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const taxStatusLabel = (value: string | null | undefined): string => {
    if (!value) return '-';

    return (
        props.taxStatuses.find((item) => item.value === value)?.label ?? value
    );
};

const formatBirthDate = (value: string | null): string => {
    if (!value) return '-';

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;

    return date.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
};

const emptyForm = () => ({
    nip: '',
    birth_place: '',
    birth_date: '',
    gender: '',
    position: '',
    rank_grade: '',
    work_unit: '',
    office_address: '',
    email: '',
    bank_name: '',
    account_number: '',
    account_holder: '',
    npwp: '',
    recipient_tax_status: '',
});

const open = ref(false);
const busy = ref(false);
const form = ref(emptyForm());

const openForm = () => {
    form.value = {
        nip: props.profile?.nip ?? '',
        birth_place: props.profile?.birth_place ?? '',
        birth_date: props.profile?.birth_date ?? '',
        gender: props.profile?.gender ?? '',
        position: props.profile?.position ?? '',
        rank_grade: props.profile?.rank_grade ?? '',
        work_unit: props.profile?.work_unit ?? '',
        office_address: props.profile?.office_address ?? '',
        email: props.profile?.email || account.value.email,
        bank_name: props.profile?.bank_name ?? '',
        account_number: '',
        account_holder: props.profile?.account_holder ?? '',
        npwp: '',
        recipient_tax_status: props.profile?.recipient_tax_status ?? '',
    };
    open.value = true;
};

const setOpen = (value: boolean) => {
    open.value = value;
    if (!value) form.value = emptyForm();
};

const save = () => {
    if (busy.value) return;
    busy.value = true;
    router.post('/fasilitator/pembayaran', form.value, {
        preserveScroll: true,
        onSuccess: () => setOpen(false),
        onFinish: () => (busy.value = false),
    });
};
</script>

<template>
    <Head title="Biodata & Data Penerima" />
    <div>
        <PageHeader
            title="Biodata & Data Penerima"
            description="Lengkapi biodata Anda beserta rekening dan NPWP agar Keuangan dapat memproses honorarium dan pajak."
            :icon="WalletCards"
        >
            <DummyFillButton scope="fasilitator" menu="pembayaran" label="Biodata" />
            <Button type="button" size="sm" @click="openForm">
                <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                {{ props.profile ? 'Ubah Data' : 'Lengkapi Data' }}
            </Button>
        </PageHeader>

        <Panel v-if="!props.profile">
            <div class="card-surface">
                <EmptyState
                    bare
                    :icon="WalletCards"
                    title="Belum ada data"
                    description="Lengkapi biodata Anda beserta nama bank, nomor rekening, dan NPWP."
                />
            </div>
        </Panel>

        <template v-else>
            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="Biodata Fasilitator"
                        subtitle="Data identitas Anda sebagai fasilitator kegiatan."
                        :icon="UserRound"
                    />
                    <dl class="grid gap-3 sm:grid-cols-2">
                        <div class="item-surface p-3">
                            <dt class="text-table-head text-ink-secondary">
                                Nama lengkap
                            </dt>
                            <dd class="mt-1 font-semibold text-ink">
                                {{ account.name }}
                            </dd>
                        </div>
                        <div class="item-surface p-3">
                            <dt class="text-table-head text-ink-secondary">
                                NIP
                            </dt>
                            <dd class="mt-1 font-mono font-semibold text-ink">
                                {{ props.profile.nip ?? '-' }}
                            </dd>
                        </div>
                        <div class="item-surface p-3">
                            <dt class="text-table-head text-ink-secondary">
                                Tempat/tanggal lahir
                            </dt>
                            <dd class="mt-1 font-semibold text-ink">
                                {{ props.profile.birth_place ?? '-' }},
                                {{ formatBirthDate(props.profile.birth_date) }}
                            </dd>
                        </div>
                        <div class="item-surface p-3">
                            <dt class="text-table-head text-ink-secondary">
                                Jenis kelamin
                            </dt>
                            <dd class="mt-1 font-semibold text-ink">
                                {{ props.profile.gender ?? '-' }}
                            </dd>
                        </div>
                        <div class="item-surface p-3">
                            <dt class="text-table-head text-ink-secondary">
                                Jabatan
                            </dt>
                            <dd class="mt-1 font-semibold text-ink">
                                {{ props.profile.position ?? '-' }}
                            </dd>
                        </div>
                        <div class="item-surface p-3">
                            <dt class="text-table-head text-ink-secondary">
                                Pangkat/gol
                            </dt>
                            <dd class="mt-1 font-semibold text-ink">
                                {{ props.profile.rank_grade ?? '-' }}
                            </dd>
                        </div>
                        <div class="item-surface p-3">
                            <dt class="text-table-head text-ink-secondary">
                                Unit kerja
                            </dt>
                            <dd class="mt-1 font-semibold text-ink">
                                {{ props.profile.work_unit ?? '-' }}
                            </dd>
                        </div>
                        <div class="item-surface p-3">
                            <dt class="text-table-head text-ink-secondary">
                                Alamat email
                            </dt>
                            <dd class="mt-1 font-semibold text-ink">
                                {{ props.profile.email ?? '-' }}
                            </dd>
                        </div>
                        <div class="item-surface p-3 sm:col-span-2">
                            <dt class="text-table-head text-ink-secondary">
                                Alamat kantor
                            </dt>
                            <dd class="mt-1 font-semibold text-ink">
                                {{ props.profile.office_address ?? '-' }}
                            </dd>
                        </div>
                    </dl>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="Rekening & Pajak"
                        subtitle="Nomor rekening dan NPWP disimpan terenkripsi; yang ditampilkan hanya versi tersamar."
                        :icon="Landmark"
                    />
                    <div class="space-y-3">
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <p class="text-card-title text-ink">
                                Status verifikasi
                            </p>
                            <StatusPill
                                :status="
                                    props.profile.verification_status ??
                                    'unverified'
                                "
                                :label="
                                    props.profile.verification_status ===
                                    'valid'
                                        ? 'Terverifikasi'
                                        : props.profile.verification_status ===
                                            'ditolak'
                                          ? 'Ditolak'
                                          : 'Menunggu Verifikasi'
                                "
                            />
                        </div>
                        <p
                            v-if="props.profile.verification_note"
                            class="text-small text-tag-amber-text"
                        >
                            Catatan Keuangan:
                            {{ props.profile.verification_note }}
                        </p>
                        <dl class="grid gap-3 sm:grid-cols-2">
                            <div class="item-surface p-3">
                                <dt class="text-table-head text-ink-secondary">
                                    Bank
                                </dt>
                                <dd class="mt-1 font-semibold text-ink">
                                    {{ props.profile.bank_name ?? '-' }}
                                </dd>
                            </div>
                            <div class="item-surface p-3">
                                <dt class="text-table-head text-ink-secondary">
                                    Nomor rekening
                                </dt>
                                <dd
                                    class="mt-1 font-mono font-semibold text-ink"
                                >
                                    {{ props.profile.account_masked ?? '-' }}
                                </dd>
                            </div>
                            <div class="item-surface p-3">
                                <dt class="text-table-head text-ink-secondary">
                                    Pemilik rekening
                                </dt>
                                <dd class="mt-1 font-semibold text-ink">
                                    {{ props.profile.account_holder ?? '-' }}
                                </dd>
                            </div>
                            <div class="item-surface p-3">
                                <dt class="text-table-head text-ink-secondary">
                                    NPWP
                                </dt>
                                <dd
                                    class="mt-1 font-mono font-semibold text-ink"
                                >
                                    {{ props.profile.npwp_masked ?? '-' }}
                                </dd>
                            </div>
                            <div class="item-surface p-3">
                                <dt class="text-table-head text-ink-secondary">
                                    Status pajak
                                </dt>
                                <dd class="mt-1 font-semibold text-ink">
                                    {{
                                        taxStatusLabel(
                                            props.profile.recipient_tax_status,
                                        )
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </Panel>
        </template>

        <FormModal
            :open="open"
            :title="
                props.profile
                    ? 'Ubah Biodata & Data Penerima'
                    : 'Lengkapi Biodata & Data Penerima'
            "
            description="Isi biodata Anda serta data rekening dan NPWP. Data sensitif disimpan terenkripsi."
            form-id="payment-profile-form"
            size="lg"
            :processing="busy"
            submit-label="Simpan Data"
            @update:open="setOpen"
        >
            <form
                id="payment-profile-form"
                class="grid gap-3 sm:grid-cols-2"
                @submit.prevent="save"
            >
                <FormField label="NIP" for-id="payment-nip" required>
                    <Input
                        id="payment-nip"
                        v-model="form.nip"
                        required
                        placeholder="NIP"
                        :icon="IdCard"
                    />
                </FormField>
                <FormField
                    label="Tempat lahir"
                    for-id="payment-birth-place"
                    required
                >
                    <Input
                        id="payment-birth-place"
                        v-model="form.birth_place"
                        required
                        placeholder="Kota kelahiran"
                        :icon="MapPin"
                    />
                </FormField>
                <FormField
                    label="Tanggal lahir"
                    for-id="payment-birth-date"
                    required
                >
                    <Input
                        id="payment-birth-date"
                        v-model="form.birth_date"
                        type="date"
                        required
                        :icon="CalendarDays"
                    />
                </FormField>
                <FormField
                    label="Jenis kelamin"
                    for-id="payment-gender"
                    required
                >
                    <select
                        id="payment-gender"
                        v-model="form.gender"
                        :class="selectClass"
                        required
                    >
                        <option value="">- Pilih -</option>
                        <option
                            v-for="item in genders"
                            :key="item"
                            :value="item"
                        >
                            {{ item }}
                        </option>
                    </select>
                </FormField>
                <FormField label="Jabatan" for-id="payment-position" required>
                    <Input
                        id="payment-position"
                        v-model="form.position"
                        required
                        placeholder="Contoh: Guru"
                        :icon="UserRound"
                    />
                </FormField>
                <FormField label="Pangkat/gol" for-id="payment-rank" required>
                    <Input
                        id="payment-rank"
                        v-model="form.rank_grade"
                        required
                        placeholder="Contoh: IV/a"
                        :icon="IdCard"
                    />
                </FormField>
                <FormField
                    label="Unit kerja"
                    for-id="payment-work-unit"
                    required
                >
                    <Input
                        id="payment-work-unit"
                        v-model="form.work_unit"
                        required
                        placeholder="Nama unit kerja"
                        :icon="Building2"
                    />
                </FormField>
                <FormField label="Alamat email" for-id="payment-email" required>
                    <Input
                        id="payment-email"
                        v-model="form.email"
                        type="email"
                        required
                        placeholder="Alamat email"
                        :icon="Mail"
                    />
                </FormField>
                <FormField
                    label="Alamat kantor"
                    for-id="payment-office"
                    required
                    class="sm:col-span-2"
                >
                    <Textarea
                        id="payment-office"
                        v-model="form.office_address"
                        required
                        placeholder="Alamat kantor"
                    />
                </FormField>
                <FormField label="Nama bank" for-id="payment-bank" required>
                    <Input
                        id="payment-bank"
                        v-model="form.bank_name"
                        required
                        placeholder="Nama bank"
                        :icon="Landmark"
                    />
                </FormField>
                <FormField
                    label="Nomor rekening"
                    for-id="payment-account"
                    required
                >
                    <Input
                        id="payment-account"
                        v-model="form.account_number"
                        required
                        placeholder="Nomor rekening"
                        :icon="IdCard"
                    />
                </FormField>
                <FormField
                    label="Nama pemilik rekening"
                    for-id="payment-holder"
                    required
                >
                    <Input
                        id="payment-holder"
                        v-model="form.account_holder"
                        required
                        placeholder="Nama pemilik rekening"
                        :icon="UserRound"
                    />
                </FormField>
                <FormField label="NPWP (opsional)" for-id="payment-npwp">
                    <Input
                        id="payment-npwp"
                        v-model="form.npwp"
                        placeholder="NPWP (opsional)"
                        :icon="IdCard"
                    />
                </FormField>
                <FormField
                    label="Status pajak (opsional)"
                    for-id="payment-tax"
                    class="sm:col-span-2"
                >
                    <select
                        id="payment-tax"
                        v-model="form.recipient_tax_status"
                        :class="selectClass"
                    >
                        <option value="">- Tidak ada -</option>
                        <option
                            v-for="item in taxStatuses"
                            :key="item.value"
                            :value="item.value"
                        >
                            {{ item.label }}
                        </option>
                        <option
                            v-if="
                                form.recipient_tax_status &&
                                !taxStatuses.some(
                                    (item) =>
                                        item.value ===
                                        form.recipient_tax_status,
                                )
                            "
                            :value="form.recipient_tax_status"
                        >
                            {{ form.recipient_tax_status }}
                        </option>
                    </select>
                </FormField>
            </form>
        </FormModal>
    </div>
</template>
