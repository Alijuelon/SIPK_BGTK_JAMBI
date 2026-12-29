<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, CalendarRange, ChartColumn, CircleCheck, Clock, FileText, Hash, Landmark, Link2, MapPin, Paperclip, Percent, Plus, Target, Trash2, Type, UserCog, UserRound, Users, UsersRound } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputError from '@/components/InputError.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { dateTimeKey } from '@/lib/date';

type Option = { value: string; label: string };
type TargetRow = { level: string; region: string; gtk_type: string };
type RequirementRow = { name: string; required: boolean; notes: string };
type CommitteeRow = {
    user_id: string;
    position: string;
    nomor_st: string;
    tgl_st: string;
    file_st_url: string;
};
type ActivityPayload = {
    id: number;
    code: string | null;
    fiscal_year: number | null;
    mak_code: string | null;
    sinde_reference: string | null;
    registration_mode: string | null;
    title: string;
    type: string;
    mode: string;
    description: string;
    location: string;
    work_team?: string | null;
    group_link?: string | null;
    starts_at: string | null;
    ends_at: string | null;
    rtl_due_date: string | null;
    registration_opens_at: string | null;
    registration_closes_at: string | null;
    claim_opens_at?: string | null;
    claim_closes_at?: string | null;
    quota: number;
    minimum_attendance: number;
    passing_score: number;
    targets: TargetRow[];
    requirements: RequirementRow[];
    committee: CommitteeRow[];
};

const props = defineProps<{
    activity: ActivityPayload | null;
    options: {
        levels: string[];
        level_options: Option[];
        regions: string[];
        gtk_types: string[];
        types: string[];
        modes: string[];
        registration_modes: Option[];
        panitia: Option[];
        positions: Option[];
    };
}>();

const isEdit = Boolean(props.activity);
const formOpen = ref(true);
const nativeSelectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10';

const form = reactive({
    code: props.activity?.code ?? '',
    fiscal_year: props.activity?.fiscal_year ?? new Date().getFullYear(),
    mak_code: props.activity?.mak_code ?? '',
    sinde_reference: props.activity?.sinde_reference ?? '',
    registration_mode: props.activity?.registration_mode ?? 'public',
    title: props.activity?.title ?? '',
    type: props.activity?.type ?? props.options.types[0] ?? 'Pelatihan',
    mode: props.activity?.mode ?? props.options.modes[0] ?? 'Luring',
    description: props.activity?.description ?? '',
    location: props.activity?.location ?? '',
    work_team: props.activity?.work_team ?? '',
    group_link: props.activity?.group_link ?? '',
    starts_at: props.activity?.starts_at ?? '',
    ends_at: props.activity?.ends_at ?? '',
    rtl_due_date: props.activity?.rtl_due_date ?? '',
    registration_opens_at: props.activity?.registration_opens_at ?? '',
    registration_closes_at: props.activity?.registration_closes_at ?? '',
    claim_opens_at: dateTimeKey(props.activity?.claim_opens_at).replace(' ', 'T'),
    claim_closes_at: dateTimeKey(props.activity?.claim_closes_at).replace(' ', 'T'),
    quota: props.activity?.quota ?? 30,
    minimum_attendance: props.activity?.minimum_attendance ?? 80,
    passing_score: props.activity?.passing_score ?? 70,
});

const targets = ref<TargetRow[]>(
    props.activity?.targets?.length
        ? props.activity.targets.map((item) => ({ ...item }))
        : [
              {
                  level: props.options.levels[0] ?? '',
                  region: props.options.regions[0] ?? '',
                  gtk_type: props.options.gtk_types[0] ?? '',
              },
          ],
);

const requirements = ref<RequirementRow[]>(
    props.activity?.requirements?.length
        ? props.activity.requirements.map((item) => ({ ...item }))
        : [{ name: 'Surat Tugas', required: true, notes: '' }],
);

const committee = ref<CommitteeRow[]>(
    props.activity?.committee?.length
        ? props.activity.committee.map((item) => ({
              ...item,
              nomor_st: item.nomor_st ?? '',
              tgl_st: item.tgl_st ?? '',
              file_st_url: item.file_st_url ?? '',
          }))
        : [{ user_id: '', position: 'pj', nomor_st: '', tgl_st: '', file_st_url: '' }],
);

const errors = ref<Record<string, string>>({});
const processing = ref(false);
const draftKey = `admin-bgtk:activity-form:${props.activity?.id ?? 'new'}`;
const initialValues = JSON.parse(JSON.stringify({
    form,
    targets: targets.value,
    requirements: requirements.value,
    committee: committee.value,
}));
const undoValues = ref<ReturnType<typeof snapshotForm> | null>(null);

function snapshotForm() {
    return JSON.parse(JSON.stringify({
        form,
        targets: targets.value,
        requirements: requirements.value,
        committee: committee.value,
    }));
}

function restoreForm(values: ReturnType<typeof snapshotForm>) {
    Object.assign(form, values.form);
    targets.value = values.targets;
    requirements.value = values.requirements;
    committee.value = values.committee;
}

try {
    const draft = localStorage.getItem(draftKey);
    if (draft) restoreForm(JSON.parse(draft));
} catch {
    try {
        localStorage.removeItem(draftKey);
    } catch {
        // Storage may be unavailable; continue with the initial form values.
    }
}

watch([form, targets, requirements, committee], () => {
    try {
        localStorage.setItem(draftKey, JSON.stringify(snapshotForm()));
    } catch {
        // Storage may be unavailable or full; the form remains usable in memory.
    }
}, { deep: true });

const clearForm = () => {
    undoValues.value = snapshotForm();
    Object.keys(form).forEach((key) => {
        (form as Record<string, unknown>)[key] = '';
    });
    targets.value = [{ level: '', region: '', gtk_type: '' }];
    requirements.value = [{ name: '', required: false, notes: '' }];
    committee.value = [{ user_id: '', position: '', nomor_st: '', tgl_st: '', file_st_url: '' }];
};

const undoClear = () => {
    if (!undoValues.value) return;
    restoreForm(undoValues.value);
    undoValues.value = null;
};

const fillSimulationData = () => {
    const hasInput = JSON.stringify(snapshotForm()) !== JSON.stringify(initialValues);

    if (hasInput && !window.confirm('Ganti isian saat ini dengan data simulasi?')) return;

    const today = new Date();
    const date = (days: number) => {
        const value = new Date(today);
        value.setDate(value.getDate() + days);
        return `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, '0')}-${String(value.getDate()).padStart(2, '0')}`;
    };
    const positions = props.options.positions.map((item) => item.value);
    const availableMembers = props.options.panitia.slice(0, positions.length);

    Object.assign(form, {
        code: '',
        fiscal_year: today.getFullYear(),
        mak_code: 'SIMULASI-001',
        sinde_reference: 'SIMULASI',
        registration_mode: 'public',
        title: 'Simulasi Pelatihan Pengembangan Kompetensi GTK',
        type: props.options.types[0] ?? 'Pelatihan',
        mode: props.options.modes[0] ?? 'Luring',
        description: 'Kegiatan contoh untuk simulasi alur pengelolaan kegiatan.',
        location: 'Aula BGTK',
        work_team: 'Tim Simulasi',
        group_link: '',
        starts_at: date(21),
        ends_at: date(25),
        rtl_due_date: date(55),
        registration_opens_at: date(0),
        registration_closes_at: date(14),
        claim_opens_at: '',
        claim_closes_at: '',
        quota: 30,
        minimum_attendance: 80,
        passing_score: 70,
    });
    targets.value = [{
        level: props.options.levels[0] ?? '',
        region: props.options.regions[0] ?? '',
        gtk_type: props.options.gtk_types[0] ?? '',
    }];
    requirements.value = (STANDARD_REQUIREMENTS[form.mode] ?? []).map((item) => ({ ...item }));
    committee.value = availableMembers.length
        ? availableMembers.map((member, index) => ({
              user_id: member.value,
              position: positions[index],
              nomor_st: `ST-SIMULASI-${index + 1}`,
              tgl_st: date(0),
              file_st_url: '',
          }))
        : [{ user_id: '', position: positions[0] ?? 'pj', nomor_st: '', tgl_st: '', file_st_url: '' }];
};

const hasDuplicateCommittee = () => {
    const ids = committee.value.map((member) => member.user_id).filter(Boolean);
    return new Set(ids).size !== ids.length;
};

const addTarget = () => {
    targets.value.push({
        level: props.options.levels[0] ?? '',
        region: props.options.regions[0] ?? '',
        gtk_type: props.options.gtk_types[0] ?? '',
    });
};

const removeTarget = (index: number) => {
    if (targets.value.length > 1) targets.value.splice(index, 1);
};

const addRequirement = () => {
    requirements.value.push({ name: '', required: true, notes: '' });
};

const removeRequirement = (index: number) => {
    if (requirements.value.length > 1) requirements.value.splice(index, 1);
};

// Preset berkas wajib per moda; panitia tetap dapat menyusun ulang manual.
const STANDARD_REQUIREMENTS: Record<string, RequirementRow[]> = {
    Daring: [
        { name: 'Surat Tugas', required: true, notes: 'Surat tugas dari kepala sekolah/dinas.' },
        { name: 'Biodata Peserta', required: true, notes: 'Unduh template biodata di halaman pendaftaran.' },
        { name: 'Pakta Integritas', required: true, notes: 'Unduh template pakta integritas.' },
        { name: 'KTP', required: true, notes: '' },
    ],
    Luring: [
        { name: 'Surat Tugas', required: true, notes: 'Surat tugas dari kepala sekolah/dinas.' },
        { name: 'Biodata Peserta', required: true, notes: 'Unduh template biodata di halaman pendaftaran.' },
        { name: 'Pakta Integritas', required: true, notes: 'Unduh template pakta integritas.' },
        { name: 'KTP', required: true, notes: '' },
        { name: 'NPWP', required: false, notes: 'Bagi peserta yang memiliki NPWP.' },
        { name: 'Buku Rekening', required: true, notes: 'Halaman depan buku tabungan.' },
        { name: 'SPPD', required: true, notes: 'Surat perintah perjalanan dinas.' },
        { name: 'Bukti Transport', required: false, notes: 'Tiket/bukti biaya perjalanan.' },
    ],
    Hybrid: [
        { name: 'Surat Tugas', required: true, notes: 'Surat tugas dari kepala sekolah/dinas.' },
        { name: 'Biodata Peserta', required: true, notes: 'Unduh template biodata di halaman pendaftaran.' },
        { name: 'Pakta Integritas', required: true, notes: 'Unduh template pakta integritas.' },
        { name: 'KTP', required: true, notes: '' },
        { name: 'NPWP', required: false, notes: 'Bagi peserta yang memiliki NPWP.' },
        { name: 'Buku Rekening', required: true, notes: 'Halaman depan buku tabungan.' },
        { name: 'SPPD', required: true, notes: 'Surat perintah perjalanan dinas.' },
        { name: 'Bukti Transport', required: false, notes: 'Tiket/bukti biaya perjalanan.' },
    ],
};

const applyStandardRequirements = () => {
    const standard = STANDARD_REQUIREMENTS[form.mode];
    if (standard) {
        requirements.value = standard.map((item) => ({ ...item }));
    }
};

const addCommittee = () => {
    committee.value.push({
        user_id: '',
        position: 'anggota',
        nomor_st: '',
        tgl_st: '',
        file_st_url: '',
    });
};

const removeCommittee = (index: number) => {
    if (committee.value.length > 1) committee.value.splice(index, 1);
};

const errorFor = (key: string): string | undefined => errors.value[key];

const submit = () => {
    if (hasDuplicateCommittee() && !window.confirm('Ada panitia yang ditugaskan lebih dari sekali. Tetap simpan kegiatan?')) return;
    processing.value = true;
    errors.value = {};

    const payload = {
        ...form,
        fiscal_year: form.fiscal_year ? Number(form.fiscal_year) : null,
        mak_code: form.mak_code?.trim() ? form.mak_code.trim() : null,
        sinde_reference: form.sinde_reference?.trim() ? form.sinde_reference.trim() : null,
        work_team: form.work_team?.trim() ? form.work_team.trim() : null,
        group_link: form.group_link?.trim() ? form.group_link.trim() : null,
        claim_opens_at: form.claim_opens_at ? form.claim_opens_at.replace('T', ' ') : null,
        claim_closes_at: form.claim_closes_at ? form.claim_closes_at.replace('T', ' ') : null,
        quota: Number(form.quota),
        minimum_attendance: Number(form.minimum_attendance),
        passing_score: Number(form.passing_score),
        targets: targets.value,
        requirements: requirements.value,
        committee: committee.value.filter((item) => item.user_id !== ''),
    };

    const options = {
        preserveScroll: true,
        onError: (e: Record<string, string>) => {
            errors.value = e;
        },
        onSuccess: () => localStorage.removeItem(draftKey),
        onFinish: () => {
            processing.value = false;
        },
    };

    if (props.activity) {
        router.post(`/admin-bgtk/activities/${props.activity.id}`, { ...payload, _method: 'patch' }, options);
    } else {
        router.post('/admin-bgtk/activities', payload, options);
    }
};
</script>

<template>
    <Head :title="isEdit ? 'Ubah Kegiatan' : 'Tambah Kegiatan'" />
    <div class="space-y-3">
        <PageHeader
            :title="isEdit ? 'Ubah Kegiatan' : 'Tambah Kegiatan'"
            :icon="CalendarDays"
            description="Lengkapi jadwal, kuota, sasaran, syarat, dan susunan panitia. Kegiatan diajukan ke Kasubbag setelah semua bagian wajib terisi."
        >
            <Link
                href="/admin-bgtk/activities"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-pill border border-border bg-surface px-5 text-body font-semibold text-ink transition hover:bg-surface-soft"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>

        <FormModal
            :open="formOpen"
            :title="isEdit ? 'Ubah Kegiatan' : 'Tambah Kegiatan'"
            description="Lengkapi jadwal, kuota, sasaran, syarat, dan susunan panitia."
            form-id="activity-form"
            size="xl"
            :processing="processing"
            :submit-label="isEdit ? 'Simpan Perubahan' : 'Simpan Draf'"
            @update:open="(open) => { formOpen = open; if (!open) router.visit('/admin-bgtk/activities'); }"
        >
        <form id="activity-form" class="space-y-3" @submit.prevent="submit">
            <Panel>
                <div class="card-surface">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                        <CardHeader title="Informasi Kegiatan" :icon="FileText" />
                        <Button v-if="!isEdit" type="button" variant="secondary" @click="fillSimulationData">
                            Isi data simulasi
                        </Button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField
                            label="Judul kegiatan"
                            for-id="title"
                            required
                            class="sm:col-span-2"
                            :error="errorFor('title')"
                        >
                            <Input id="title" v-model="form.title" :icon="Type" required />
                        </FormField>
                        <FormField
                            label="Tahun anggaran"
                            for-id="fiscal_year"
                            required
                            :error="errorFor('fiscal_year')"
                        >
                            <Input
                                id="fiscal_year"
                                v-model="form.fiscal_year"
                                type="number"
                                :icon="CalendarRange"
                                min="2000"
                                max="2100"
                                required
                            />
                        </FormField>
                        <FormField
                            label="Kode MAK"
                            for-id="mak_code"
                            required
                            :error="errorFor('mak_code')"
                        >
                            <Input
                                id="mak_code"
                                v-model="form.mak_code"
                                :icon="Landmark"
                                required
                                placeholder="Contoh: 013.01.01.1234"
                            />
                        </FormField>
                        <FormField
                            label="Referensi SINDE"
                            for-id="sinde_reference"
                            :error="errorFor('sinde_reference')"
                        >
                            <Input
                                id="sinde_reference"
                                v-model="form.sinde_reference"
                                :icon="Hash"
                                placeholder="Nomor/catatan SINDE"
                            />
                        </FormField>
                        <FormField
                            label="Tim kerja"
                            for-id="work_team"
                            :error="errorFor('work_team')"
                        >
                            <Input
                                id="work_team"
                                v-model="form.work_team"
                                :icon="UsersRound"
                                placeholder="Contoh: Tim Kerja GTK"
                            />
                        </FormField>
                        <FormField
                            label="Tautan grup koordinasi (opsional)"
                            for-id="group_link"
                            :error="errorFor('group_link')"
                        >
                            <Input
                                id="group_link"
                                v-model="form.group_link"
                                :icon="Link2"
                                placeholder="Tempel tautan grup di sini"
                            />
                        </FormField>
                        <FormField
                            label="Mode pendaftaran"
                            for-id="registration_mode"
                            :error="errorFor('registration_mode')"
                        >
                            <InputIcon :icon="CircleCheck">
                                <select
                                    id="registration_mode"
                                    v-model="form.registration_mode"
                                    :class="nativeSelectClass"
                                >
                                    <option
                                        v-for="item in options.registration_modes ?? []"
                                        :key="item.value"
                                        :value="item.value"
                                    >
                                        {{ item.label }}
                                    </option>
                                </select>
                            </InputIcon>
                        </FormField>
                        <FormField
                            label="Jenis"
                            for-id="type"
                            :error="errorFor('type')"
                        >
                            <Select v-model="form.type">
                                <SelectTrigger id="type" class="w-full">
                                    <SelectValue placeholder="Pilih jenis" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="item in options.types"
                                        :key="item"
                                        :value="item"
                                    >
                                        {{ item }}
                                    </SelectItem>
                                    <SelectItem
                                        v-if="!options.types.includes(form.type)"
                                        :value="form.type"
                                    >
                                        {{ form.type }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label="Mode"
                            for-id="mode"
                            :error="errorFor('mode')"
                        >
                            <Select v-model="form.mode">
                                <SelectTrigger id="mode" class="w-full">
                                    <SelectValue placeholder="Pilih mode" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        v-for="item in options.modes"
                                        :key="item"
                                        :value="item"
                                    >
                                        {{ item }}
                                    </SelectItem>
                                    <SelectItem
                                        v-if="!options.modes.includes(form.mode)"
                                        :value="form.mode"
                                    >
                                        {{ form.mode }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            label="Deskripsi"
                            for-id="description"
                            required
                            class="sm:col-span-2"
                            :error="errorFor('description')"
                        >
                            <Textarea
                                id="description"
                                v-model="form.description"
                                rows="3"
                                required
                            />
                        </FormField>
                        <FormField
                            label="Lokasi"
                            for-id="location"
                            required
                            class="sm:col-span-2"
                            :error="errorFor('location')"
                        >
                            <Input id="location" v-model="form.location" :icon="MapPin" required />
                        </FormField>
                    </div>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader title="Jadwal & Kuota" :icon="CalendarDays" />
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField
                            label="Pendaftaran dibuka"
                            for-id="registration_opens_at"
                            required
                            :error="errorFor('registration_opens_at')"
                        >
                            <Input
                                id="registration_opens_at"
                                v-model="form.registration_opens_at"
                                type="date"
                                :icon="CalendarDays"
                                required
                            />
                        </FormField>
                        <FormField
                            label="Pendaftaran ditutup"
                            for-id="registration_closes_at"
                            required
                            :error="errorFor('registration_closes_at')"
                        >
                            <Input
                                id="registration_closes_at"
                                v-model="form.registration_closes_at"
                                type="date"
                                :icon="CalendarDays"
                                required
                            />
                        </FormField>
                        <FormField
                            label="Tanggal mulai"
                            for-id="starts_at"
                            required
                            :error="errorFor('starts_at')"
                        >
                            <Input
                                id="starts_at"
                                v-model="form.starts_at"
                                type="date"
                                :icon="CalendarDays"
                                required
                            />
                        </FormField>
                        <FormField
                            label="Tanggal selesai"
                            for-id="ends_at"
                            required
                            :error="errorFor('ends_at')"
                        >
                            <Input
                                id="ends_at"
                                v-model="form.ends_at"
                                type="date"
                                :icon="CalendarDays"
                                required
                            />
                        </FormField>
                        <FormField
                            label="Tenggat laporan RTL (opsional)"
                            for-id="rtl_due_date"
                            :error="errorFor('rtl_due_date')"
                        >
                            <Input
                                id="rtl_due_date"
                                v-model="form.rtl_due_date"
                                type="date"
                                :icon="Target"
                            />
                        </FormField>
                        <FormField
                            label="Jendela klaim dibuka (opsional)"
                            for-id="claim_opens_at"
                            :error="errorFor('claim_opens_at')"
                        >
                            <Input
                                id="claim_opens_at"
                                v-model="form.claim_opens_at"
                                type="datetime-local"
                                :icon="Clock"
                            />
                        </FormField>
                        <FormField
                            label="Jendela klaim ditutup (opsional)"
                            for-id="claim_closes_at"
                            :error="errorFor('claim_closes_at')"
                        >
                            <Input
                                id="claim_closes_at"
                                v-model="form.claim_closes_at"
                                type="datetime-local"
                                :icon="Clock"
                            />
                        </FormField>
                        <FormField
                            label="Kuota peserta"
                            for-id="quota"
                            required
                            :error="errorFor('quota')"
                        >
                            <Input
                                id="quota"
                                v-model="form.quota"
                                type="number"
                                :icon="Users"
                                min="1"
                                required
                            />
                        </FormField>
                        <FormField
                            label="Minimal kehadiran (%)"
                            for-id="minimum_attendance"
                            required
                            :error="errorFor('minimum_attendance')"
                        >
                            <Input
                                id="minimum_attendance"
                                v-model="form.minimum_attendance"
                                type="number"
                                :icon="Percent"
                                min="0"
                                max="100"
                                required
                            />
                        </FormField>
                        <FormField
                            label="Nilai lulus"
                            for-id="passing_score"
                            required
                            :error="errorFor('passing_score')"
                        >
                            <Input
                                id="passing_score"
                                v-model="form.passing_score"
                                type="number"
                                :icon="ChartColumn"
                                min="0"
                                max="100"
                                required
                            />
                        </FormField>
                    </div>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="Sasaran Peserta"
                        :icon="Users"
                        subtitle="Kombinasi jenjang, wilayah, dan jenis GTK (minimal satu)."
                    >
                        <template #actions>
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="addTarget"
                            >
                                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Tambah Sasaran
                            </Button>
                        </template>
                    </CardHeader>
                    <div class="space-y-3">
                        <p v-if="hasDuplicateCommittee()" role="alert" class="rounded-inner border border-warning/40 bg-warning/10 p-3 text-body text-ink">
                            Peringatan: panitia yang sama dipilih lebih dari sekali. Saat menyimpan, Anda perlu mengonfirmasi penugasan ini.
                        </p>
                        <div
                            v-for="(target, index) in targets"
                            :key="`target-${index}`"
                            class="grid gap-3 rounded-inner border border-border p-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end"
                        >
                            <div class="grid gap-1.5">
                                <Label :for="`target-level-${index}`">Jenjang</Label>
                                <Select v-model="target.level">
                                    <SelectTrigger :id="`target-level-${index}`" class="w-full">
                                        <SelectValue placeholder="Pilih jenjang" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="item in options.level_options"
                                            :key="item.value"
                                            :value="item.value"
                                        >
                                            {{ item.label }}
                                        </SelectItem>
                                        <SelectItem
                                            v-if="target.level && !options.level_options.some((o) => o.value === target.level)"
                                            :value="target.level"
                                        >
                                            {{ target.level }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div class="grid gap-1.5">
                                <Label :for="`target-region-${index}`">Wilayah</Label>
                                <Select v-model="target.region">
                                    <SelectTrigger :id="`target-region-${index}`" class="w-full">
                                        <SelectValue placeholder="Pilih wilayah" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="item in options.regions"
                                            :key="item"
                                            :value="item"
                                        >
                                            {{ item }}
                                        </SelectItem>
                                        <SelectItem
                                            v-if="target.region && !options.regions.includes(target.region)"
                                            :value="target.region"
                                        >
                                            {{ target.region }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div class="grid gap-1.5">
                                <Label :for="`target-gtk-${index}`">Jenis GTK</Label>
                                <Select v-model="target.gtk_type">
                                    <SelectTrigger :id="`target-gtk-${index}`" class="w-full">
                                        <SelectValue placeholder="Pilih jenis GTK" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="item in options.gtk_types"
                                            :key="item"
                                            :value="item"
                                        >
                                            {{ item }}
                                        </SelectItem>
                                        <SelectItem
                                            v-if="target.gtk_type && !options.gtk_types.includes(target.gtk_type)"
                                            :value="target.gtk_type"
                                        >
                                            {{ target.gtk_type }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div class="flex items-end">
                                <Button
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    :disabled="targets.length <= 1"
                                    @click="removeTarget(index)"
                                >
                                    <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Hapus
                                </Button>
                            </div>
                        </div>
                    </div>
                    <InputError
                        class="mt-2"
                        :message="errorFor('targets') || Object.entries(errors).find(([k]) => k.startsWith('targets.'))?.[1]"
                    />
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="Syarat & Berkas Wajib"
                        :icon="Paperclip"
                        subtitle="Daftar dokumen yang harus diunggah peserta (minimal satu)."
                    >
                        <template #actions>
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="applyStandardRequirements"
                            >
                                <FileText class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Isi Standar Berkas
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="addRequirement"
                            >
                                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Tambah Syarat
                            </Button>
                        </template>
                    </CardHeader>
                    <div class="space-y-3">
                        <div
                            v-for="(requirement, index) in requirements"
                            :key="`requirement-${index}`"
                            class="grid gap-3 rounded-inner border border-border p-3 sm:grid-cols-[1.2fr_1fr_auto_auto] sm:items-end"
                        >
                            <div class="grid gap-1.5">
                                <Label :for="`requirement-name-${index}`">Nama dokumen</Label>
                                <Input
                                    :id="`requirement-name-${index}`"
                                    v-model="requirement.name"
                                    :icon="FileText"
                                    placeholder="Surat Tugas"
                                    required
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label :for="`requirement-notes-${index}`">Catatan</Label>
                                <Input
                                    :id="`requirement-notes-${index}`"
                                    v-model="requirement.notes"
                                    :icon="Type"
                                    placeholder="Opsional"
                                />
                            </div>
                            <div class="flex min-h-11 items-center gap-2 md:min-h-10">
                                <Checkbox
                                    :id="`requirement-required-${index}`"
                                    :model-value="requirement.required"
                                    @update:model-value="
                                        (value) =>
                                            (requirement.required = value === true)
                                    "
                                />
                                <Label :for="`requirement-required-${index}`">Wajib</Label>
                            </div>
                            <div>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    :disabled="requirements.length <= 1"
                                    @click="removeRequirement(index)"
                                >
                                    <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Hapus
                                </Button>
                            </div>
                        </div>
                    </div>
                    <InputError
                        class="mt-2"
                        :message="errorFor('requirements') || Object.entries(errors).find(([k]) => k.startsWith('requirements.'))?.[1]"
                    />
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="Susunan Panitia"
                        :icon="UsersRound"
                        subtitle="Hanya pengguna aktif ber-role Panitia. Posisi PJ, Ketua, Anggota, dan Keuangan wajib terisi sebelum diajukan."
                    >
                        <template #actions>
                            <Button
                                type="button"
                                variant="secondary"
                                size="sm"
                                @click="addCommittee"
                            >
                                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Tambah Panitia
                            </Button>
                        </template>
                    </CardHeader>
                    <div class="space-y-3">
                        <div
                            v-for="(member, index) in committee"
                            :key="`committee-${index}`"
                            class="rounded-inner border border-border p-3"
                        >
                            <div class="grid gap-3 sm:grid-cols-[1.4fr_1fr_auto] sm:items-end">
                                <div class="grid gap-1.5">
                                    <Label :for="`committee-user-${index}`">Panitia</Label>
                                    <InputIcon :icon="UserRound">
                                        <select
                                            :id="`committee-user-${index}`"
                                            v-model="member.user_id"
                                            :class="nativeSelectClass"
                                        >
                                            <option value="">- Pilih panitia -</option>
                                            <option
                                                v-for="person in options.panitia"
                                                :key="person.value"
                                                :value="person.value"
                                            >
                                                {{ person.label }}
                                            </option>
                                        </select>
                                    </InputIcon>
                                </div>
                                <div class="grid gap-1.5">
                                    <Label :for="`committee-position-${index}`">Posisi</Label>
                                    <InputIcon :icon="UserCog">
                                        <select
                                            :id="`committee-position-${index}`"
                                            v-model="member.position"
                                            :class="nativeSelectClass"
                                        >
                                            <option
                                                v-for="position in options.positions"
                                                :key="position.value"
                                                :value="position.value"
                                            >
                                                {{ position.label }}
                                            </option>
                                        </select>
                                    </InputIcon>
                                </div>
                                <div>
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        :disabled="committee.length <= 1"
                                        @click="removeCommittee(index)"
                                    >
                                        <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Hapus
                                    </Button>
                                </div>
                            </div>
                            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                <div class="grid gap-1.5">
                                    <Label :for="`committee-st-number-${index}`">No. Surat Tugas</Label>
                                    <Input
                                        :id="`committee-st-number-${index}`"
                                        v-model="member.nomor_st"
                                        placeholder="Nomor ST"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label :for="`committee-st-date-${index}`">Tanggal ST</Label>
                                    <Input
                                        :id="`committee-st-date-${index}`"
                                        v-model="member.tgl_st"
                                        type="date"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label :for="`committee-st-url-${index}`">Tautan Berkas ST</Label>
                                    <Input
                                        :id="`committee-st-url-${index}`"
                                        v-model="member.file_st_url"
                                        placeholder="Tautan berkas PDF"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                    <InputError
                        class="mt-2"
                        :message="errorFor('committee') || Object.entries(errors).find(([k]) => k.startsWith('committee.'))?.[1]"
                    />
                </div>
            </Panel>

            <div class="flex flex-wrap gap-2">
                <Button type="button" variant="secondary" @click="clearForm">Kosongkan semua isian</Button>
                <Button v-if="undoValues" type="button" variant="secondary" @click="undoClear">Urungkan pengosongan</Button>
                <Button type="button" variant="secondary" @click="restoreForm(initialValues)">Pulihkan data awal</Button>
            </div>

        </form>
        </FormModal>
    </div>
</template>

<style scoped>
:deep(:focus-visible) {
    outline: 2px solid var(--ds-primary);
    outline-offset: 2px;
}

:deep(button:not(:disabled):active) {
    transform: translateY(1px);
}

:deep(button:disabled) {
    cursor: not-allowed;
}
</style>
