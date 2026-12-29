<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    ChartColumn,
    Check,
    CircleCheck,
    ClipboardCheck,
    ClipboardList,
    ListChecks,
    MessageSquareText,
    PenLine,
    QrCode,
    Save,
    SquarePen,
    UserRound,
    X,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useActivityBack } from '@/lib/back';

const activityBack = useActivityBack();

const props = withDefaults(
    defineProps<{
        session: any;
        records: any[];
        participants?: any[];
        canValidate?: boolean;
        canCorrect?: boolean;
    }>(),
    { records: () => [], participants: () => [], canValidate: false, canCorrect: false },
);

const reasons = ref<Record<number, string>>({});
const selected = ref<number[]>([]);
const bulkReason = ref('');
const manualUserId = ref('');
const manualStatus = ref<'present' | 'rejected'>('present');
const manualReason = ref('');

const sessionId = computed(() => props.session?.id);
const pendingCount = computed(() => props.records.filter((r) => ['pending', 'unvalidated'].includes(String(r.validation_status ?? 'pending'))).length);

const toggle = (id: number) => {
    selected.value = selected.value.includes(id) ? selected.value.filter((x) => x !== id) : [...selected.value, id];
};

const review = (id: number, status: string, method = 'validation') => {
    if (!sessionId.value) return;
    const reason = reasons.value[id]?.trim();
    router.patch(`/sesi/${sessionId.value}/presensi/${id}`, { status, reason, method }, { preserveScroll: true });
};

const bulk = (validation_status: 'validated' | 'rejected') => {
    if (!sessionId.value || !selected.value.length) return;
    router.patch(`/sesi/${sessionId.value}/presensi/bulk`, {
        record_ids: selected.value,
        validation_status,
        reason: bulkReason.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = [];
            bulkReason.value = '';
        },
    });
};

const correctManual = () => {
    if (!sessionId.value || !manualUserId.value || !manualReason.value.trim()) return;
    router.post(`/sesi/${sessionId.value}/presensi/manual`, {
        user_id: manualUserId.value,
        status: manualStatus.value,
        reason: manualReason.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            manualUserId.value = '';
            manualReason.value = '';
        },
    });
};
</script>

<template>
    <Head title="Validasi presensi" />
    <div class="space-y-3">
        <PageHeader
            :back-href="activityBack(session?.activity_id, 'presensi')"
            title="Validasi presensi"
            :description="session?.title ? String(session.title) : undefined"
            :icon="ClipboardCheck"
        >
            <a :href="session?.id ? `/sesi/${session.id}/presensi/rekap` : '#'" class="inline-flex items-center gap-1.5 text-small font-semibold text-primary">
                <ClipboardList class="size-4" stroke-width="1.75" aria-hidden="true" />
                Rekap sesi
            </a>
            <a :href="session?.activity_id ? `/kegiatan/${session.activity_id}/presensi/rekap` : '#'" class="inline-flex items-center gap-1.5 text-small font-semibold text-primary">
                <ChartColumn class="size-4" stroke-width="1.75" aria-hidden="true" />
                Rekap kegiatan
            </a>
        </PageHeader>

        <Panel>
            <div class="card-surface">
                <CardHeader :title="`Daftar presensi (${records.length})`" :subtitle="`${pendingCount} menunggu validasi`" :icon="ListChecks" />
                <EmptyState
                    v-if="!records.length"
                    bare
                    title="Belum ada data presensi"
                    description="Presensi peserta akan tampil di sini setelah mereka melakukan scan QR."
                    :icon="QrCode"
                />
                <template v-else>
                    <div v-if="canValidate" class="mb-3 flex flex-wrap items-end gap-2 rounded-inner border border-border bg-surface-soft p-3">
                        <div class="min-w-[200px] flex-1">
                            <FormField label="Alasan validasi massal" for-id="bulk-reason">
                                <Input id="bulk-reason" v-model="bulkReason" :icon="MessageSquareText" placeholder="Contoh: verifikasi daftar hadir" />
                            </FormField>
                        </div>
                        <Button type="button" size="sm" :disabled="!selected.length" @click="bulk('validated')">
                            <Check class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Validasi terpilih ({{ selected.length }})
                        </Button>
                        <Button type="button" variant="destructive" size="sm" :disabled="!selected.length" @click="bulk('rejected')">
                            <X class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Tolak terpilih
                        </Button>
                    </div>

                    <div class="space-y-3">
                        <div
                            v-for="r in records"
                            :key="r.id"
                            class="item-surface space-y-2 p-4"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <label class="flex min-w-0 flex-wrap items-center gap-2">
                                    <input v-if="canValidate" type="checkbox" :checked="selected.includes(r.id)" class="size-4" @change="toggle(r.id)" />
                                    <span class="inline-flex items-center gap-1.5 font-semibold text-ink">
                                        <UserRound class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        {{ r.user?.name || r.user_id }}
                                    </span>
                                    <StatusPill :status="r.status" />
                                    <StatusPill :status="r.validation_status || 'pending'" />
                                </label>
                            </div>
                            <div v-if="canValidate" class="flex flex-wrap items-end gap-2">
                                <div class="min-w-[200px] flex-1">
                                    <Input v-model="reasons[r.id]" :icon="PenLine" :placeholder="`Alasan untuk ${r.user?.name || 'peserta'}`" />
                                </div>
                                <Button type="button" size="sm" @click="review(r.id, 'present')">
                                    <Check class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Valid
                                </Button>
                                <Button type="button" variant="destructive" size="sm" @click="review(r.id, 'rejected')">
                                    <X class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Tolak
                                </Button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </Panel>

        <Panel v-if="canCorrect && participants.length">
            <div class="card-surface">
                <CardHeader title="Koreksi manual" subtitle="Tambahkan atau ubah presensi peserta dengan alasan wajib." :icon="SquarePen" />
                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="correctManual">
                    <FormField label="Peserta" for-id="manual-user" required>
                        <InputIcon :icon="UserRound">
                            <select id="manual-user" v-model="manualUserId" required class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink">
                                <option value="" disabled>Pilih peserta</option>
                                <option v-for="p in participants" :key="p.id" :value="p.id">{{ p.name }} · {{ p.email }}</option>
                            </select>
                        </InputIcon>
                    </FormField>
                    <FormField label="Status" for-id="manual-status" required>
                        <InputIcon :icon="CircleCheck">
                            <select id="manual-status" v-model="manualStatus" class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink">
                                <option value="present">Hadir</option>
                                <option value="rejected">Tidak hadir / ditolak</option>
                            </select>
                        </InputIcon>
                    </FormField>
                    <FormField label="Alasan koreksi" for-id="manual-reason" class="sm:col-span-2" required>
                        <Textarea id="manual-reason" v-model="manualReason" required placeholder="Contoh: peserta hadir fisik sesuai daftar hadir" />
                    </FormField>
                    <div class="sm:col-span-2">
                        <Button type="submit">
                            <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Simpan koreksi
                        </Button>
                    </div>
                </form>
            </div>
        </Panel>
    </div>
</template>
