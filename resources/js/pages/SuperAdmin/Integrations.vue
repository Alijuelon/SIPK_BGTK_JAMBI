<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Plug } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';

type Integration = {
    provider: string;
    connected: boolean;
};

const props = defineProps<{ providers: string[]; integrations: Integration[] }>();

const labels: Record<string, string> = {
    dapodik: 'Dapodik',
    ocr: 'OCR KTP',
    bsre: 'BSrE (TTE)',
    whatsapp: 'WhatsApp Gateway',
    email: 'Email',
    sinde: 'SINDE (Persuratan)',
    srikandi: 'SRIKANDI (Arsip Naskah Dinas)',
};
</script>

<template>
    <Head title="Integrasi" />
    <div class="space-y-3">
        <PageHeader
            title="Integrasi Eksternal"
            description="Status keterhubungan layanan eksternal yang dikelola melalui konfigurasi server."
            :icon="Plug"
        />

        <div class="grid gap-3 lg:grid-cols-2">
            <Panel v-for="item in props.integrations" :key="item.provider">
                <div class="card-surface">
                    <CardHeader
                        :title="labels[item.provider] ?? item.provider"
                        :subtitle="item.connected ? 'Layanan eksternal aktif dan siap digunakan.' : 'Layanan belum tersambung.'"
                        :icon="Plug"
                    >
                        <template #actions>
                            <StatusPill
                                :label="item.connected ? 'Tersambung' : 'Tidak tersambung'"
                                :tone="item.connected ? 'green' : 'slate'"
                            />
                        </template>
                    </CardHeader>
                </div>
            </Panel>
        </div>
    </div>
</template>
