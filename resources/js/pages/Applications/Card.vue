<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarDays, MapPin, Printer, QrCode, UserRound } from '@lucide/vue';
import CertificateQr from '@/components/CertificateQr.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    application: {
        id: number;
        registration_code: string | null;
        status: string;
        status_label: string;
        participant_name: string | null;
        nuptk: string | null;
        nip: string | null;
        position: string | null;
        class_name: string | null;
        verify_url: string | null;
    };
    activity: {
        id: number;
        title: string;
        type: string;
        mode: string;
        location: string;
        starts_at: string;
        ends_at: string;
        group_link: string | null;
    };
}>();

defineOptions({ layout: { title: 'Kartu Peserta', description: 'Bukti penetapan peserta kegiatan' } });

const print = () => window.print();
</script>

<template>
    <Head title="Kartu Peserta" />

    <div class="mx-auto max-w-2xl space-y-3 print:space-y-0">
        <div class="flex flex-wrap items-center justify-between gap-2 print:hidden">
            <p class="text-body text-ink-secondary">Tunjukkan kartu ini saat keberangkatan. Verifikasi keabsahan melalui QR di bawah.</p>
            <Button type="button" variant="secondary" @click="print">
                <Printer class="size-4" stroke-width="1.75" aria-hidden="true" />
                Cetak Kartu
            </Button>
        </div>

        <div class="panel-surface overflow-hidden print:shadow-none">
            <div class="border-b border-border bg-surface-soft px-5 py-4">
                <p class="text-tag font-semibold uppercase tracking-wide text-ink-muted">Kartu Peserta</p>
                <h1 class="mt-1 text-card-title text-ink">{{ props.activity.title }}</h1>
                <p class="mt-1 text-small text-ink-secondary">{{ props.activity.type }} · Moda {{ props.activity.mode }}</p>
            </div>

            <div class="grid gap-4 px-5 py-4 sm:grid-cols-[1fr_auto]">
                <dl class="grid gap-2 text-body">
                    <div class="flex items-start gap-2">
                        <UserRound class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        <div>
                            <dt class="text-small text-ink-muted">Nama peserta</dt>
                            <dd class="font-semibold text-ink">{{ props.application.participant_name ?? '-' }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-2">
                        <UserRound class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        <div>
                            <dt class="text-small text-ink-muted">NIP / NUPTK</dt>
                            <dd class="text-ink">{{ props.application.nip ?? '-' }} / {{ props.application.nuptk ?? '-' }}</dd>
                        </div>
                    </div>
                    <div v-if="props.application.position" class="flex items-start gap-2">
                        <UserRound class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        <div>
                            <dt class="text-small text-ink-muted">Jabatan</dt>
                            <dd class="text-ink">{{ props.application.position }}</dd>
                        </div>
                    </div>
                    <div v-if="props.application.class_name" class="flex items-start gap-2">
                        <UserRound class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        <div>
                            <dt class="text-small text-ink-muted">Kelas/Rombongan</dt>
                            <dd class="text-ink">{{ props.application.class_name }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-2">
                        <CalendarDays class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        <div>
                            <dt class="text-small text-ink-muted">Pelaksanaan</dt>
                            <dd class="text-ink">{{ props.activity.starts_at }} s.d. {{ props.activity.ends_at }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-2">
                        <MapPin class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        <div>
                            <dt class="text-small text-ink-muted">Lokasi</dt>
                            <dd class="text-ink">{{ props.activity.location }}</dd>
                        </div>
                    </div>
                    <div v-if="props.activity.group_link" class="flex items-start gap-2">
                        <MapPin class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        <div>
                            <dt class="text-small text-ink-muted">Tautan grup koordinasi</dt>
                            <dd><a :href="props.activity.group_link" class="font-semibold text-primary hover:underline" target="_blank" rel="noopener">Buka tautan grup</a></dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-2">
                        <QrCode class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        <div>
                            <dt class="text-small text-ink-muted">Status</dt>
                            <dd class="text-ink">{{ props.application.status_label }}</dd>
                        </div>
                    </div>
                </dl>

                <div class="flex flex-col items-center gap-2 text-center">
                    <CertificateQr v-if="props.application.verify_url" :value="props.application.verify_url" :size="140" />
                    <p v-if="props.application.registration_code" class="break-all text-small text-ink-secondary">
                        Kode: {{ props.application.registration_code }}
                    </p>
                    <p v-else class="text-small text-ink-muted">Kode registrasi dibuat saat pengajuan.</p>
                </div>
            </div>

            <div class="border-t border-border px-5 py-3 text-small text-ink-muted">
                Kartu ini menjadi bukti penetapan peserta. Keabsahan dapat diverifikasi melalui tautan QR di atas.
            </div>
        </div>
    </div>
</template>
