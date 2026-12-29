<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, Camera, CameraOff, History, Layers3, QrCode, ScanLine, Send, TriangleAlert } from '@lucide/vue';
import jsQR from 'jsqr';
import { computed, onBeforeUnmount, ref } from 'vue';
import FormField from '@/components/FormField.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dateTimeKey } from '@/lib/date';

const props = defineProps<{ sessions: any[] }>();

const sessionId = ref<number | string>(props.sessions[0]?.id ?? '');
const token = ref('');
const error = ref('');
const scanning = ref(false);
const busy = ref(false);
let stream: MediaStream | null = null;
let raf: number | null = null;

const video = ref<HTMLVideoElement | null>(null);
const canvas = ref<HTMLCanvasElement | null>(null);

const selectedSession = computed(() => props.sessions.find((s) => String(s.id) === String(sessionId.value)));

const submit = () => {
    if (!sessionId.value || !token.value.trim()) {
        error.value = 'Pilih sesi dan masukkan kode QR.';
        return;
    }
    error.value = '';
    busy.value = true;
    router.post(
        `/sesi/${sessionId.value}/presensi`,
        { token: token.value.trim() },
        {
            preserveScroll: true,
            onFinish: () => (busy.value = false),
            onSuccess: () => {
                token.value = '';
                stopCamera();
            },
        },
    );
};

const handleScan = (text: string) => {
    let scannedToken = text.trim();
    try {
        const parsed = new URL(scannedToken);
        const t = parsed.searchParams.get('token');
        const s = parsed.searchParams.get('sesi');
        if (t) scannedToken = t;
        if (s) sessionId.value = s;
    } catch {
        // token mentah (bukan URL)
    }
    token.value = scannedToken;
    stopCamera();
    submit();
};

const tick = () => {
    if (!scanning.value || !video.value || !canvas.value) return;
    if (video.value.readyState === video.value.HAVE_ENOUGH_DATA) {
        const width = video.value.videoWidth;
        const height = video.value.videoHeight;
        canvas.value.width = width;
        canvas.value.height = height;
        const ctx = canvas.value.getContext('2d');
        if (ctx && width > 0 && height > 0) {
            ctx.drawImage(video.value, 0, 0, width, height);
            const image = ctx.getImageData(0, 0, width, height);
            const code = jsQR(image.data, image.width, image.height);
            if (code?.data) {
                handleScan(code.data);
                return;
            }
        }
    }
    raf = requestAnimationFrame(tick);
};

const stopCamera = () => {
    scanning.value = false;
    if (raf) cancelAnimationFrame(raf);
    raf = null;
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
};

const startCamera = async () => {
    error.value = '';
    if (!navigator.mediaDevices?.getUserMedia) {
        error.value = 'Kamera tidak tersedia di perangkat ini. Gunakan input kode QR manual.';
        return;
    }
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        if (video.value) {
            video.value.srcObject = stream;
            await video.value.play();
        }
        scanning.value = true;
        tick();
    } catch {
        error.value = 'Izin kamera ditolak atau kamera tidak tersedia. Gunakan input kode QR manual.';
        stopCamera();
    }
};

onBeforeUnmount(stopCamera);
</script>

<template>
    <Head title="Scan Presensi" />
    <div>
        <PageHeader
            title="Scan Presensi"
            description="Pindai QR dari layar fasilitator atau masukkan kode secara manual."
            :icon="ScanLine"
        >
            <Link
                href="/kegiatan-saya"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
            <a href="/presensi/riwayat" class="inline-flex items-center gap-1.5 text-small font-semibold text-primary">
                <History class="size-4" stroke-width="1.75" aria-hidden="true" /> Riwayat Presensi
            </a>
        </PageHeader>

        <Panel class="mx-auto max-w-lg">
            <div class="card-surface space-y-4">
                <div v-if="scanning" class="overflow-hidden rounded-inner border border-input-border bg-black">
                    <video ref="video" class="h-64 w-full object-cover" playsinline muted />
                </div>
                <canvas ref="canvas" class="hidden" />

                <div class="flex flex-wrap gap-2">
                    <Button v-if="!scanning" type="button" variant="secondary" @click="startCamera">
                        <Camera class="size-4" stroke-width="1.75" aria-hidden="true" /> Buka Kamera
                    </Button>
                    <Button v-else type="button" variant="secondary" @click="stopCamera">
                        <CameraOff class="size-4" stroke-width="1.75" aria-hidden="true" /> Tutup Kamera
                    </Button>
                </div>

                <p v-if="error" class="flex items-start gap-2 rounded-input border border-danger/30 bg-tag-red-bg px-3 py-2 text-small text-danger">
                    <TriangleAlert class="mt-0.5 size-4 shrink-0" stroke-width="1.75" aria-hidden="true" />
                    <span>{{ error }}</span>
                </p>

                <form class="grid gap-3" @submit.prevent="submit">
                    <FormField label="Sesi" for-id="session-id" required>
                        <InputIcon :icon="CalendarDays">
                            <select
                                id="session-id"
                                v-model="sessionId"
                                class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink"
                            >
                                <option v-if="!sessions.length" value="">Belum ada sesi</option>
                                <option v-for="s in sessions" :key="s.id" :value="s.id">
                                    {{ s.title }} · {{ dateTimeKey(s.starts_at) }}
                                </option>
                            </select>
                        </InputIcon>
                        <p v-if="selectedSession" class="mt-1 inline-flex items-center gap-1.5 text-small text-ink-secondary">
                            <Layers3 class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            {{ selectedSession.activity_class?.name ?? 'Kelas' }}
                        </p>
                    </FormField>
                    <FormField label="Kode QR" for-id="presence-token" required>
                        <Input id="presence-token" v-model="token" :icon="QrCode" required autocomplete="off" placeholder="Tempel atau pindai kode QR" />
                    </FormField>
                    <div class="flex justify-end">
                        <Button type="submit" :disabled="busy">
                            <Send class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Kirim presensi
                        </Button>
                    </div>
                </form>
            </div>
        </Panel>
    </div>
</template>
