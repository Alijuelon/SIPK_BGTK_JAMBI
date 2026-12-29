<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { CalendarDays, CircleCheck, FileText, Hash, QrCode, Search, ShieldCheck, ShieldX, TriangleAlert, UserRound } from '@lucide/vue';
import { ref } from 'vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

defineOptions({
    layout: {
        title: 'Cek Sertifikat',
        description: 'Verifikasi keaslian sertifikat pelatihan BGTK',
    },
});

type Certificate = {
    id?: number;
    number?: string;
    name: string;
    activity: string;
    date: string;
    status: string;
    raw_status?: string;
    doc_type_label?: string;
    revoke_reason?: string | null;
};

const props = defineProps<{ code?: string; certificate?: Certificate | null }>();
const code = ref(props.code ?? '');
</script>

<template>
    <Head title="Cek Sertifikat" />

    <div class="space-y-3">
        <Form method="post" action="/cek-sertifikat" class="flex flex-col gap-3 sm:flex-row" v-slot="{ processing }">
            <label for="certificate-code" class="sr-only">Kode atau nomor sertifikat</label>
            <div class="relative min-w-0 flex-1">
                <Input
                    id="certificate-code"
                    v-model="code"
                    name="code"
                    required
                    :icon="Search"
                    placeholder="Masukkan nomor sertifikat atau token QR"
                />
            </div>
            <Button
                type="submit"
                class="w-full sm:w-auto"
                :disabled="processing || !code.trim()"
            >
                <QrCode class="size-4" />{{ processing ? 'Memindai...' : 'Verifikasi' }}
            </Button>
        </Form>

        <div v-if="props.code || certificate" class="soft-inner p-4">
            <template v-if="certificate">
                <div class="flex items-start gap-3">
                    <ShieldCheck v-if="certificate.status === 'Valid'" class="size-7 shrink-0 text-success" />
                    <ShieldX v-else class="size-7 shrink-0 text-danger" />
                    <div class="w-full min-w-0">
                        <p class="text-card-title text-ink">Sertifikat {{ certificate.status }}</p>
                        <dl class="mt-3 divide-y divide-border text-body">
                            <div class="flex items-start justify-between gap-3 py-2.5">
                                <dt class="inline-flex items-center gap-1.5 text-ink-secondary">
                                    <FileText class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Jenis Dokumen
                                </dt>
                                <dd class="min-w-0 text-right font-semibold text-ink">{{ certificate.doc_type_label ?? 'Sertifikat Pelatihan' }}</dd>
                            </div>
                            <div class="flex items-start justify-between gap-3 py-2.5">
                                <dt class="inline-flex items-center gap-1.5 text-ink-secondary">
                                    <Hash class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Nomor
                                </dt>
                                <dd class="min-w-0 text-right font-semibold text-ink">{{ certificate.number }}</dd>
                            </div>
                            <div class="flex items-start justify-between gap-3 py-2.5">
                                <dt class="inline-flex items-center gap-1.5 text-ink-secondary">
                                    <UserRound class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Nama
                                </dt>
                                <dd class="min-w-0 text-right font-semibold text-ink">{{ certificate.name }}</dd>
                            </div>
                            <div class="flex items-start justify-between gap-3 py-2.5">
                                <dt class="inline-flex items-center gap-1.5 text-ink-secondary">
                                    <CalendarDays class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Kegiatan
                                </dt>
                                <dd class="min-w-0 text-right font-semibold text-ink">{{ certificate.activity }}</dd>
                            </div>
                            <div class="flex items-start justify-between gap-3 py-2.5">
                                <dt class="inline-flex items-center gap-1.5 text-ink-secondary">
                                    <CalendarDays class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Tanggal
                                </dt>
                                <dd class="min-w-0 text-right font-semibold text-ink">{{ certificate.date }}</dd>
                            </div>
                            <div class="flex items-start justify-between gap-3 py-2.5">
                                <dt class="inline-flex items-center gap-1.5 text-ink-secondary">
                                    <CircleCheck class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    Status
                                </dt>
                                <dd class="text-right">
                                    <StatusPill
                                        :label="certificate.status"
                                        :tone="certificate.status === 'Valid' ? 'green' : 'red'"
                                    />
                                </dd>
                            </div>
                        </dl>
                        <div
                            v-if="certificate.raw_status === 'revoked' && certificate.revoke_reason"
                            class="mt-3 flex items-start gap-2 rounded-inner bg-tag-red-bg p-3 text-small text-tag-red-text"
                        >
                            <TriangleAlert class="mt-0.5 size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
                            <span>Alasan pencabutan: {{ certificate.revoke_reason }}</span>
                        </div>
                    </div>
                </div>
            </template>
            <div v-else class="py-2 text-center">
                <ShieldX class="mx-auto size-8 text-ink-muted" />
                <p class="mt-3 font-bold text-ink">Sertifikat tidak ditemukan</p>
                <p class="mt-2 text-body text-ink-secondary">
                    Periksa kembali nomor atau token QR sertifikat yang dimasukkan.
                </p>
            </div>
        </div>
    </div>
</template>
