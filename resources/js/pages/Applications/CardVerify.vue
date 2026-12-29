<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CheckCircle2 } from '@lucide/vue';

const props = defineProps<{
    application: {
        participant_name: string | null;
        status: string;
        status_label: string;
        submitted_at: string | null;
    };
    activity: {
        id: number;
        title: string;
        location: string;
        starts_at: string;
        ends_at: string;
    };
}>();

defineOptions({ layout: { title: 'Verifikasi Kartu Peserta' } });
</script>

<template>
    <Head title="Verifikasi Kartu Peserta" />

    <div class="mx-auto max-w-xl">
        <div class="panel-surface p-5">
            <p class="flex items-center gap-2 text-card-title text-ink">
                <CheckCircle2 class="size-5 text-tag-green-text" stroke-width="1.75" aria-hidden="true" />
                Kartu Peserta Terdaftar
            </p>

            <dl class="mt-4 grid gap-3 text-body">
                <div>
                    <dt class="text-small text-ink-muted">Nama peserta</dt>
                    <dd class="font-semibold text-ink">{{ props.application.participant_name ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-small text-ink-muted">Kegiatan</dt>
                    <dd class="text-ink">{{ props.activity.title }}</dd>
                </div>
                <div>
                    <dt class="text-small text-ink-muted">Pelaksanaan</dt>
                    <dd class="text-ink">{{ props.activity.starts_at }} s.d. {{ props.activity.ends_at }} · {{ props.activity.location }}</dd>
                </div>
                <div>
                    <dt class="text-small text-ink-muted">Status pendaftaran</dt>
                    <dd class="text-ink">{{ props.application.status_label }}</dd>
                </div>
                <div v-if="props.application.submitted_at">
                    <dt class="text-small text-ink-muted">Diajukan pada</dt>
                    <dd class="text-ink">{{ props.application.submitted_at }}</dd>
                </div>
            </dl>

            <p class="mt-4 text-small text-ink-muted">
                Data ini berasal dari sistem informasi BGTK Jambi. Kode pada kartu QR sah selama status masih terdaftar pada kegiatan di atas.
            </p>
        </div>
    </div>
</template>
