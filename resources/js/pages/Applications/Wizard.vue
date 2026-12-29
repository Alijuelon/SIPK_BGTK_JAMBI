<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { ArrowLeft, Banknote, Download, IdCard, MapPin, Paperclip, Percent, PhoneCall, Save, School, Send, Trash2, Upload, UserRound } from '@lucide/vue';
import FormField from '@/components/FormField.vue';
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type KtpPrefill = { name: string; nik: string; error: string | null };
type KtpProps = { uploaded: boolean; download_url: string; prefill: KtpPrefill | null };
type DocumentItem = {
    id: number;
    type: string;
    status: string;
    review_note: string | null;
    size: number;
    download_url: string;
};
type Requirement = { name: string; required: boolean; notes: string };

const p = defineProps<{
    activity: { id: number; title: string };
    application: { id: number; status: string; revision_note?: string | null; profile?: Record<string, unknown> | null };
    profileMasked: { nik: string | null; account: string | null; tax_id: string | null };
    masterPrefill?: Record<string, string>;
    options: {
        levels: { value: string; label: string }[];
        regions: string[];
        asn_statuses: string[];
        grades: string[];
    };
    ktp: KtpProps;
    documents: DocumentItem[];
    requirements: Requirement[];
}>();

const selectClass =
    'h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 disabled:cursor-not-allowed disabled:opacity-60 md:h-10';

const fields = ['name', 'nik', 'asn_status', 'grade', 'school', 'level', 'region', 'account', 'tax_id', 'class_choice', 'departure_point', 'emergency_contact'] as const;
type Field = (typeof fields)[number];

const emptyForm = (): Record<Field, string> => ({
    name: '',
    nik: '',
    asn_status: '',
    grade: '',
    school: '',
    level: '',
    region: '',
    account: '',
    tax_id: '',
    class_choice: '',
    departure_point: '',
    emergency_contact: '',
});

const form = ref<Record<Field, string>>(emptyForm());
const prefill = p.ktp.prefill;

if (prefill) {
    if (prefill.name) form.value.name = prefill.name;
    if (prefill.nik) form.value.nik = prefill.nik;
}

const errors = ref<Partial<Record<Field, string>>>({});
const saving = ref(false);
const submitting = ref(false);
const editable = ['draft', 'needs_revision'].includes(p.application.status ?? 'draft');

// Prefill dari profil master GTK bila draf belum pernah diisi.
const master = p.masterPrefill ?? {};

if (editable && !p.application.profile) {
    for (const field of fields) {
        if (!form.value[field] && master[field]) {
            form.value[field] = String(master[field]);
        }
    }
}

const save = () => {
    saving.value = true;
    router.post(`/pendaftaran/${p.application.id}/simpan`, form.value, {
        preserveScroll: true,
        onError: (e) => {
            errors.value = e as Partial<Record<Field, string>>;
        },
        onFinish: () => {
            saving.value = false;
        },
    });
};

const submit = () => {
    submitting.value = true;
    router.post(
        `/pendaftaran/${p.application.id}/ajukan`,
        {},
        {
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
};

const file = ref<File | null>(null);
const uploadForm = useForm<{ ktp: File | null }>({ ktp: null });

const pickFile = (event: Event) => {
    const target = event.target as HTMLInputElement;
    file.value = target.files?.[0] ?? null;
};

const upload = () => {
    if (!file.value) return;
    uploadForm.ktp = file.value;
    uploadForm.post(`/pendaftaran/${p.application.id}/ktp`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            file.value = null;
        },
    });
};

const docFiles = ref<Record<string, File | null>>({});
const docBusy = ref<string | null>(null);
const docError = ref<string | null>(null);

const pickDoc = (name: string, event: Event) => {
    const target = event.target as HTMLInputElement;
    docFiles.value[name] = target.files?.[0] ?? null;
};

const uploadDoc = (name: string) => {
    const selected = docFiles.value[name];
    if (!selected) return;
    docBusy.value = name;
    docError.value = null;
    router.post(
        `/pendaftaran/${p.application.id}/dokumen`,
        { type: name, file: selected },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                docFiles.value[name] = null;
            },
            onError: (e) => {
                docError.value = Object.values(e)[0] ?? 'Gagal mengunggah dokumen.';
            },
            onFinish: () => {
                docBusy.value = null;
            },
        },
    );
};

const removeDoc = (documentId: number) => {
    docBusy.value = `delete-${documentId}`;
    router.delete(`/pendaftaran/${p.application.id}/dokumen/${documentId}`, {
        preserveScroll: true,
        onFinish: () => {
            docBusy.value = null;
        },
    });
};

const documentsFor = (type: string) => p.documents.filter((doc) => doc.type === type);
const statusLabel = (status: string): string => {
    const labels: Record<string, string> = {
        uploaded: 'Terunggah',
        valid: 'Valid',
        needs_revision: 'Perlu Revisi',
        rejected: 'Ditolak',
        draft: 'Draf',
        submitted: 'Diajukan',
        selected: 'Calon Peserta (Ditetapkan)',
        confirmed: 'Konfirmasi Hadir',
        active_participant: 'Peserta Aktif',
        withdrawn: 'Mundur',
        replaced: 'Diganti',
        waitlisted: 'Cadangan',
        rejected_final: 'Ditolak',
    };

    return labels[status] ?? status ?? 'Draf';
};

defineOptions({ layout: { title: 'Pendaftaran', description: 'Lengkapi data diri, KTP, dan dokumen persyaratan' } });
</script>

<template>
    <Head title="Pendaftaran" />
    <div class="space-y-3">
        <PageHeader :title="`Pendaftaran ${p.activity.title}`" :description="`Status pendaftaran: ${statusLabel(p.application.status)}`" :icon="IdCard">
            <Link
                href="/kegiatan-saya"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>

        <p
            v-if="p.application.status === 'needs_revision' && p.application.revision_note"
            class="rounded-input border border-warning/30 bg-tag-amber-bg p-3 text-body text-tag-amber-text"
        >
            Catatan revisi: {{ p.application.revision_note }}
        </p>

        <Panel><div class="card-surface">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <IdCard class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Foto KTP
            </h2>
            <p class="mt-1 text-body text-ink-secondary">Format JPG/PNG, maksimal 2 MB. Nama dan NIK akan dipindai otomatis bila layanan OCR tersedia.</p>

            <p v-if="p.ktp.prefill?.error" class="mt-3 rounded-input border border-warning/30 bg-tag-amber-bg p-3 text-body text-tag-amber-text">
                {{ p.ktp.prefill.error }}
            </p>

            <p v-if="p.ktp.uploaded" class="mt-3 text-body text-ink">
                Foto KTP tersimpan.
                <a :href="p.ktp.download_url" class="inline-flex items-center gap-1.5 font-semibold text-primary hover:underline">
                    <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Unduh foto KTP
                </a>
            </p>

            <form v-if="editable" class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="upload">
                <FormField label="Berkas KTP" for-id="ktp" class="min-w-[220px] flex-1">
                    <Input id="ktp" type="file" accept="image/jpeg,image/png" @change="pickFile" />
                    <InputError :message="uploadForm.errors.ktp" />
                </FormField>
                <Button type="submit" :disabled="!file || uploadForm.processing">
                    <Upload class="size-4" stroke-width="1.75" aria-hidden="true" />
                    {{ uploadForm.processing ? 'Mengunggah...' : 'Unggah & Pindai' }}
                </Button>
            </form>
        </div></Panel>

        <Panel><div class="card-surface">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <Paperclip class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Berkas Persyaratan
            </h2>
            <p class="mt-1 text-body text-ink-secondary">Format PDF/JPG/PNG, maksimal 5 MB per berkas.</p>
            <p v-if="docError" class="mt-2 rounded-input border border-danger/30 bg-tag-red-bg p-2 text-small text-danger">{{ docError }}</p>

            <div v-if="p.requirements.length" class="mt-4 space-y-3">
                <div v-for="req in p.requirements" :key="req.name" class="item-surface p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-ink">{{ req.name }}</span>
                        <span
                            class="rounded-pill px-2.5 py-1 text-tag"
                            :class="req.required ? 'bg-tag-red-bg text-tag-red-text' : 'bg-tag-slate-bg text-tag-slate-text'"
                        >
                            {{ req.required ? 'Wajib' : 'Opsional' }}
                        </span>
                        <span v-if="req.notes" class="text-small text-ink-muted">{{ req.notes }}</span>
                    </div>

                    <div v-if="documentsFor(req.name).length" class="mt-2 space-y-2">
                        <div
                            v-for="doc in documentsFor(req.name)"
                            :key="doc.id"
                            class="flex flex-wrap items-center justify-between gap-2 rounded-input bg-surface-soft px-3 py-2 text-small"
                        >
                            <div class="min-w-0">
                                <span class="font-semibold text-ink">{{ statusLabel(doc.status) }}</span>
                                <span v-if="doc.review_note" class="ml-1 text-ink-muted">· {{ doc.review_note }}</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <a :href="doc.download_url" class="inline-flex items-center gap-1.5 font-semibold text-primary hover:underline">
                                    <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Unduh
                                </a>
                                <button
                                    v-if="editable"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 font-semibold text-danger hover:underline disabled:opacity-40"
                                    :disabled="docBusy === `delete-${doc.id}`"
                                    @click="removeDoc(doc.id)"
                                >
                                    <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </div>

                    <form v-if="editable" class="mt-3 flex flex-wrap items-end gap-2" @submit.prevent="uploadDoc(req.name)">
                        <input
                            type="file"
                            accept="application/pdf,image/jpeg,image/png"
                            class="h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink file:mr-2 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1 file:text-small file:font-semibold file:text-primary sm:w-auto sm:flex-1"
                            @change="pickDoc(req.name, $event)"
                        />
                        <Button type="submit" variant="secondary" :disabled="!docFiles[req.name] || docBusy === req.name">
                            <Upload class="size-4" stroke-width="1.75" aria-hidden="true" />
                            {{ docBusy === req.name ? 'Mengunggah...' : 'Unggah Dokumen' }}
                        </Button>
                    </form>
                </div>
            </div>
            <p v-else class="mt-3 text-body text-ink-muted">Kegiatan ini tidak meminta berkas persyaratan tambahan.</p>
        </div></Panel>

        <Panel><div class="card-surface">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <Download class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Template Berkas
            </h2>
            <p class="mt-1 text-body text-ink-secondary">
                Unduh template resmi yang sudah terisi data Anda, cetak dan tanda tangani, lalu unggah melalui berkas persyaratan di atas.
            </p>
            <div class="mt-3 flex flex-wrap gap-4">
                <a
                    :href="`/pendaftaran/${p.application.id}/template/biodata`"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
                >
                    <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Biodata Peserta
                </a>
                <a
                    :href="`/pendaftaran/${p.application.id}/template/pakta_integritas`"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
                >
                    <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Pakta Integritas
                </a>
                <a
                    :href="`/pendaftaran/${p.application.id}/template/sppd`"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
                >
                    <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                    SPPD
                </a>
            </div>
        </div></Panel>

        <Panel><div class="card-surface">
            <h2 class="flex items-center gap-2 text-card-title text-ink">
                <UserRound class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Data diri
            </h2>
            <p v-if="p.profileMasked.nik" class="mt-1 flex items-center gap-1.5 text-body text-ink-secondary">
                <IdCard class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                <span>NIK tersimpan: {{ p.profileMasked.nik }}</span>
            </p>

            <form class="mt-4 grid gap-3 sm:grid-cols-2" @submit.prevent="save">
                <FormField label="Nama lengkap" for-id="name" :error="errors.name">
                    <Input id="name" v-model="form.name" :disabled="!editable" :icon="UserRound" />
                </FormField>
                <FormField label="NIK (16 digit)" for-id="nik" :error="errors.nik">
                    <Input id="nik" v-model="form.nik" inputmode="numeric" maxlength="16" :disabled="!editable" :icon="IdCard" />
                </FormField>
                <FormField label="Status ASN" for-id="asn_status" :error="errors.asn_status">
                    <select id="asn_status" v-model="form.asn_status" :class="selectClass" :disabled="!editable">
                        <option value="">— Pilih status ASN —</option>
                        <option v-for="item in p.options.asn_statuses" :key="item" :value="item">{{ item }}</option>
                    </select>
                </FormField>
                <FormField label="Pangkat/Golongan" for-id="grade" :error="errors.grade">
                    <select id="grade" v-model="form.grade" :class="selectClass" :disabled="!editable">
                        <option value="">— Pilih pangkat/golongan —</option>
                        <option v-for="item in p.options.grades" :key="item" :value="item">{{ item }}</option>
                    </select>
                </FormField>
                <FormField label="Sekolah" for-id="school" :error="errors.school">
                    <Input id="school" v-model="form.school" :disabled="!editable" :icon="School" />
                </FormField>
                <FormField label="Jenjang" for-id="level" :error="errors.level">
                    <select id="level" v-model="form.level" :class="selectClass" :disabled="!editable">
                        <option value="">— Pilih jenjang —</option>
                        <option v-for="item in p.options.levels" :key="item.value" :value="item.value">{{ item.label }}</option>
                    </select>
                </FormField>
                <FormField label="Wilayah" for-id="region" :error="errors.region">
                    <select id="region" v-model="form.region" :class="selectClass" :disabled="!editable">
                        <option value="">— Pilih wilayah —</option>
                        <option v-for="item in p.options.regions" :key="item" :value="item">{{ item }}</option>
                    </select>
                </FormField>
                <FormField label="Nomor rekening" for-id="account" :error="errors.account">
                    <Input id="account" v-model="form.account" :placeholder="p.profileMasked.account ?? ''" :disabled="!editable" :icon="Banknote" />
                </FormField>
                <FormField label="NPWP" for-id="tax_id" :error="errors.tax_id">
                    <Input id="tax_id" v-model="form.tax_id" :placeholder="p.profileMasked.tax_id ?? ''" :disabled="!editable" :icon="Percent" />
                </FormField>
                <FormField label="Pilihan kelas/rombongan" for-id="class_choice" :error="errors.class_choice">
                    <Input id="class_choice" v-model="form.class_choice" placeholder="Contoh: Rombongan B / Kelas 2" :disabled="!editable" :icon="School" />
                </FormField>
                <FormField label="Titik keberangkatan" for-id="departure_point" :error="errors.departure_point">
                    <Input id="departure_point" v-model="form.departure_point" placeholder="Contoh: Kantor BGTK Jambi" :disabled="!editable" :icon="MapPin" />
                </FormField>
                <FormField label="Kontak darurat" for-id="emergency_contact" :error="errors.emergency_contact" class="sm:col-span-2">
                    <Input id="emergency_contact" v-model="form.emergency_contact" placeholder="Nama dan nomor yang bisa dihubungi" :disabled="!editable" :icon="PhoneCall" />
                </FormField>

                <div v-if="editable" class="flex flex-wrap gap-3 sm:col-span-2">
                    <Button type="submit" :disabled="saving">
                        <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                        {{ saving ? 'Menyimpan...' : 'Simpan Draf' }}
                    </Button>
                    <Button type="button" variant="secondary" :disabled="submitting" @click="submit">
                        <Send class="size-4" stroke-width="1.75" aria-hidden="true" />
                        {{ submitting ? 'Mengajukan...' : 'Tinjau dan Ajukan' }}
                    </Button>
                </div>
            </form>
        </div></Panel>
    </div>
</template>
