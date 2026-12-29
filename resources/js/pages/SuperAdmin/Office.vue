<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Building2, Save } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    office: Record<string, string>;
    labels: Record<string, string>;
}>();

const groups = [
    { title: 'Balai', subtitle: 'Tampil pada kop surat dan dokumen keuangan.', fields: ['province', 'city', 'address', 'unit_code'] },
    { title: 'Kepala Balai', subtitle: 'Penanda tangan surat resmi dan sertifikat.', fields: ['head_name', 'head_nip'] },
    {
        title: 'Pejabat Keuangan',
        subtitle: 'Penanda tangan SPD, kuitansi, nominatif, SPP, dan SPM.',
        fields: ['ppk_name', 'ppk_nip', 'ppspm_name', 'ppspm_nip', 'treasurer_name', 'treasurer_nip'],
    },
];
const required = ['province', 'city'];

const form = useForm<Record<string, string>>({ ...props.office });
const save = () => form.post('/super-admin/identitas-balai', { preserveScroll: true });
</script>

<template>
    <Head title="Identitas Balai" />
    <div class="space-y-3">
        <PageHeader
            title="Identitas Balai"
            description="Data balai dan pejabat yang tercetak pada surat dan dokumen keuangan."
            :icon="Building2"
        />
        <form class="space-y-3" @submit.prevent="save">
            <Panel v-for="group in groups" :key="group.title">
                <div class="card-surface">
                    <CardHeader :title="group.title" :subtitle="group.subtitle" />
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField
                            v-for="field in group.fields"
                            :key="field"
                            :label="labels[field]"
                            :for-id="`office-${field}`"
                            :error="form.errors[field]"
                            :required="required.includes(field)"
                        >
                            <Input
                                :id="`office-${field}`"
                                v-model="form[field]"
                                :required="required.includes(field)"
                                :inputmode="field.endsWith('_nip') ? 'numeric' : undefined"
                            />
                        </FormField>
                    </div>
                </div>
            </Panel>
            <p class="text-small text-ink-secondary">
                Nama yang kosong dicetak sebagai garis untuk ditulis tangan. Surat yang sudah ditandatangani tidak berubah.
            </p>
            <Button type="submit" :disabled="form.processing">
                <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                Simpan
            </Button>
        </form>
    </div>
</template>
