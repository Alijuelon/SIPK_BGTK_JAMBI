<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CircleAlert, CircleCheck, Clock, KeyRound, QrCode, TriangleAlert, Users, X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import QRCode from 'qrcode';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import TagChip from '@/components/TagChip.vue';

const props = defineProps<{
    session: any;
    token: string;
    seconds: number;
    secondsRemaining?: number;
    presentCount?: number;
    isOpen?: boolean;
}>();

const currentToken = ref(props.token);
const remaining = ref(props.secondsRemaining ?? props.seconds);
const present = ref(props.presentCount ?? 0);
const open = ref(props.isOpen ?? true);
const qrUrl = ref('');
const error = ref('');
let timer: ReturnType<typeof setInterval> | null = null;
let poll: ReturnType<typeof setInterval> | null = null;

const qrValue = computed(() => {
    const origin = typeof window !== 'undefined' ? window.location.origin : '';

    return `${origin}/presensi/scan?sesi=${props.session.id}&token=${currentToken.value}`;
});

const renderQr = async () => {
    try {
        qrUrl.value = await QRCode.toDataURL(qrValue.value, { width: 320, margin: 1 });
    } catch {
        error.value = 'Gagal menampilkan QR.';
    }
};

const refresh = async () => {
    try {
        const response = await fetch(`/sesi/${props.session.id}/qr/token`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!response.ok) return;
        const data = await response.json();
        if (data.token && data.token !== currentToken.value) {
            currentToken.value = data.token;
            await renderQr();
        }
        remaining.value = data.seconds_remaining ?? 0;
        present.value = data.present_count ?? present.value;
        open.value = data.is_open ?? open.value;
    } catch {
        // abaikan gangguan jaringan sementara
    }
};

onMounted(async () => {
    await renderQr();
    timer = setInterval(() => {
        remaining.value = Math.max(0, remaining.value - 1);
    }, 1000);
    poll = setInterval(refresh, 5000);
});

onBeforeUnmount(() => {
    if (timer) clearInterval(timer);
    if (poll) clearInterval(poll);
});

const closeSession = () => router.get('/panitia');
</script>

<template>
    <Head title="QR Presensi" />
    <div class="mx-auto flex min-h-[60vh] max-w-lg flex-col items-center justify-center">
        <PageHeader :title="session.title" description="Tampilkan QR ini kepada peserta untuk presensi." :icon="QrCode">
            <Link href="/panitia" class="inline-flex items-center gap-1.5 text-small font-semibold text-primary">
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>
        <Panel class="w-full">
            <div class="card-surface flex flex-col items-center gap-3 text-center">
                <div class="flex flex-wrap items-center justify-center gap-2">
                    <TagChip :tone="open ? 'green' : 'amber'">
                        <CircleCheck v-if="open" class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        <CircleAlert v-else class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        {{ open ? 'Presensi Dibuka' : 'Di Luar Jendela Waktu' }}
                    </TagChip>
                    <TagChip tone="blue">
                        <Users class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Hadir: {{ present }}
                    </TagChip>
                </div>
                <div
                    class="flex size-64 items-center justify-center rounded-inner border border-input-border bg-white p-3 sm:size-80"
                >
                    <img v-if="qrUrl" :src="qrUrl" alt="QR Presensi" class="size-full object-contain" />
                    <span v-else class="break-all text-small text-ink-muted">{{ currentToken }}</span>
                </div>
                <p v-if="error" class="inline-flex items-center gap-1.5 text-small text-danger">
                    <TriangleAlert class="size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
                    {{ error }}
                </p>
                <p class="inline-flex items-center gap-1.5 text-body text-ink-secondary">
                    <Clock class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Token berganti setiap {{ seconds }} detik · sisa {{ remaining }} detik
                </p>
                <p class="inline-flex items-center gap-1.5 break-all text-tag text-ink-muted">
                    <KeyRound class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                    {{ currentToken }}
                </p>
                <button type="button" class="inline-flex items-center gap-1.5 text-small font-semibold text-primary" @click="closeSession">
                    <X class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Tutup layar
                </button>
            </div>
        </Panel>
    </div>
</template>
