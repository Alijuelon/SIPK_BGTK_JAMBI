<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    BadgeCheck,
    Banknote,
    Check,
    CircleCheck,
    Download,
    FileSpreadsheet,
    FileText,
    Landmark,
    ListChecks,
    Paperclip,
    Percent,
    Plus,
    ShieldCheck,
    TriangleAlert,
    Upload,
    UserRound,
    Users,
    WalletCards,
    X,
} from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { formatRupiah, formatStatusLabel } from '@/lib/status';
import { useActivityBack } from '@/lib/back';
import { confirmAction } from '@/lib/confirm';

const activityBack = useActivityBack();

type Item = {
    id: number;
    user_id: string;
    application_id: number | null;
    recipient_type: string;
    name: string | null;
    gross_amount: string | number;
    tax_amount: string | number;
    net_amount: string | number;
    status: string;
};

const props = defineProps<{
    activity: any;
    list: any | null;
    items: Item[];
    /** Hal yang membuat dokumen belum sah atau tidak sesuai data terbaru. */
    documentNotices?: string[];
    estimate: any;
    taxRules: any[];
    canManage?: boolean;
    isReadOnly?: boolean;
    /** Bagian ruang kerja panitia; kosong berarti halaman lengkap. */
    view?: 'nominatif' | 'pencairan';
    embedded?: boolean;
}>();

const showDrafting = computed(() => props.view !== 'pencairan');
const showPayment = computed(() => props.view !== 'nominatif');
const heading = computed(() => {
    if (!props.embedded) return `Daftar Nominatif — ${props.activity.title}`;
    return props.view === 'pencairan' ? 'Pencairan & Arsip' : 'Nominatif & Kuitansi';
});

const documentFormats = computed(() => {
    if (props.view === 'nominatif') return ['nominatif', 'kuitansi', 'spd', 'daftar_hadir'];
    if (props.view === 'pencairan') return ['spp', 'spm'];
    return ['spd', 'kuitansi', 'daftar_hadir', 'nominatif', 'spp', 'spm'];
});

const status = computed<string>(() => props.list?.status ?? 'draft');
const generate = async () => {
    if (
        props.list &&
        !(await confirmAction({
            title: 'Buat ulang daftar nominatif?',
            description: 'Data draft sebelumnya akan diganti.',
            confirmLabel: 'Buat ulang',
            variant: 'destructive',
        }))
    )
        return;
    router.post(`/kegiatan/${props.activity.id}/keuangan/nominatif`, {}, { preserveScroll: true });
};
const transition = (target: string) => router.patch(
    `/kegiatan/${props.activity.id}/keuangan/nominatif/${props.list.id}`,
    { status: target },
    { preserveScroll: true },
);

const paymentReference = ref('');
const transferDate = ref('');
const paymentFile = ref<File | null>(null);
const proofBusy = ref(false);
const pickPaymentFile = (event: Event) => {
    paymentFile.value = (event.target as HTMLInputElement).files?.[0] ?? null;
};
const uploadPaymentProof = () => {
    if (!props.list || proofBusy.value) return;
    const form = new FormData();
    if (paymentReference.value) form.append('payment_reference', paymentReference.value);
    if (paymentFile.value) form.append('payment_proof', paymentFile.value);
    form.append('transfer_date', transferDate.value);
    proofBusy.value = true;
    router.post(`/kegiatan/${props.activity.id}/keuangan/nominatif/${props.list.id}/bukti-bayar`, form, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            paymentReference.value = '';
            transferDate.value = '';
            paymentFile.value = null;
        },
        onFinish: () => (proofBusy.value = false),
    });
};
</script>

<template>
    <Head v-if="!embedded" :title="`Nominatif — ${activity.title}`" />
    <div>
        <PageHeader
            :compact="embedded"
            :back-href="embedded ? undefined : activityBack(activity.id, 'nominatif')"
            :title="heading"
            :description="`Tahun anggaran ${activity.fiscal_year ?? '-'} · Kode MAK ${activity.mak_code ?? '-'} · Ref SINDE ${activity.sinde_reference ?? '-'}`"
            :icon="FileSpreadsheet"
        >
            <StatusPill :status="status" />
            <Button v-if="canManage && showDrafting && (!list || ['draft', 'returned'].includes(status))" type="button" size="sm" @click="generate">
                <Plus class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                {{ list ? 'Buat Ulang Nominatif' : 'Buat Nominatif' }}
            </Button>
            <a
                v-if="list && showPayment"
                :href="`/kegiatan/${activity.id}/keuangan/nominatif/export-sakti`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <Download class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                Ekspor SAKTI
            </a>
            <Link
                v-if="!embedded"
                :href="`/kegiatan/${activity.id}/keuangan`"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <Landmark class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                Keuangan
            </Link>
        </PageHeader>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard label="Total Bruto" :value="formatRupiah(list?.total_gross ?? 0)" :icon="Banknote" />
            <StatCard label="Total Pajak" :value="formatRupiah(list?.total_tax ?? 0)" :icon="Percent" />
            <StatCard label="Total Netto" :value="formatRupiah(list?.total_net ?? 0)" :icon="WalletCards" />
            <StatCard label="Jumlah Baris" :value="items.length" :icon="ListChecks" />
        </section>

        <Panel v-if="isReadOnly" class="mt-3">
            <div class="card-surface border border-warning/40 bg-tag-amber-bg">
                <p class="flex items-center gap-1.5 text-body font-semibold text-ink">
                    <ShieldCheck class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                    Mode baca saja
                </p>
                <p class="mt-1 text-small text-ink-secondary">Posisi Admin BGTK, PJ, dan Ketua hanya dapat memantau daftar nominatif dan mengunduh dokumen. Pembuatan dan perubahan tahap dilakukan oleh Panitia Keuangan.</p>
            </div>
        </Panel>

        <Panel v-if="documentNotices?.length" class="mt-3">
            <div class="card-surface border border-warning/40 bg-tag-amber-bg" role="status">
                <p class="flex items-center gap-1.5 text-body font-semibold text-ink">
                    <TriangleAlert class="size-4" stroke-width="1.75" aria-hidden="true" />
                    Periksa sebelum mencetak dokumen
                </p>
                <ul class="mt-1 list-disc space-y-1 pl-5 text-small text-ink-secondary">
                    <li v-for="notice in documentNotices" :key="notice">{{ notice }}</li>
                </ul>
            </div>
        </Panel>

        <Panel v-if="list" class="mt-4">
            <div class="card-surface">
                <CardHeader
                    title="Alur Persetujuan & Dokumen"
                    subtitle="Verifikasi → pembayaran oleh Panitia Keuangan."
                    :icon="ShieldCheck"
                />
                <div class="flex flex-wrap items-center gap-2">
                    <Button v-if="canManage && showDrafting && ['draft', 'returned'].includes(status)" type="button" size="sm" @click="transition('verified')">
                        <BadgeCheck class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Verifikasi Keuangan
                    </Button>
                    <Button v-if="canManage && showPayment && status === 'verified'" type="button" size="sm" @click="transition('paid')">
                        <BadgeCheck class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Tandai Dibayar
                    </Button>
                    <Button
                        v-if="canManage && status === 'verified'"
                        type="button"
                        size="sm"
                        variant="destructive"
                        @click="transition('returned')"
                    >
                        <X class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Kembalikan
                    </Button>
                </div>

                <div class="mt-4 flex flex-wrap gap-2">
                    <a
                        v-for="format in documentFormats"
                        :key="format"
                        :href="`/kegiatan/${activity.id}/keuangan/nominatif/${list.id}/dokumen/${format}`"
                        target="_blank"
                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                    >
                        <FileText class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        {{
                            format === 'spd'
                                ? 'SPD & Lembar II'
                                : format === 'kuitansi'
                                  ? 'Kuitansi & Rincian'
                                  : format === 'daftar_hadir'
                                    ? 'Daftar Hadir'
                                    : format === 'nominatif'
                                      ? 'Daftar Nominatif'
                                      : format === 'spp'
                                        ? 'SPP'
                                        : 'SPM'
                        }}
                    </a>
                    <a
                        v-if="showPayment"
                        :href="`/kegiatan/${activity.id}/keuangan/spj/bundel`"
                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                    >
                        <Paperclip class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Bundel SPJ (ZIP)
                    </a>
                </div>

                <div v-if="showPayment" class="mt-4 rounded-input border border-border p-3">
                    <p class="text-small font-semibold text-ink">Bukti Pembayaran (Transfer / SP2D)</p>
                    <p class="mt-1 text-small text-ink-muted">
                        <span v-if="list.transfer_date">Tanggal transfer: {{ list.transfer_date }} · </span>
                        <span v-if="list.payment_reference">Referensi: {{ list.payment_reference }} · </span>
                        <span v-if="list.payment_proof_name">Berkas: {{ list.payment_proof_name }}</span>
                        <span v-if="!list.payment_reference && !list.payment_proof_name">Belum ada bukti pembayaran.</span>
                    </p>
                    <div v-if="canManage && status !== 'paid'" class="mt-3 flex flex-wrap items-end gap-2">
                            <input
                                v-model="paymentReference"
                                type="text"
                                aria-label="Referensi transfer atau SP2D"
                                placeholder="Referensi transfer / SP2D"
                                class="h-10 w-60 rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary"
                            />
                        <label class="grid gap-1 text-small text-ink-secondary">
                            Tanggal transfer
                            <input
                                v-model="transferDate"
                                type="date"
                                required
                                class="h-10 rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary"
                            />
                        </label>
                        <input
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            class="h-10 rounded-input border border-input-border bg-surface px-3 py-1.5 text-small text-ink"
                            @change="pickPaymentFile"
                        />
                        <Button
                            type="button"
                            size="sm"
                            :disabled="proofBusy || !transferDate || (!paymentReference && !paymentFile)"
                            @click="uploadPaymentProof"
                        >
                            <Upload class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Simpan Bukti
                        </Button>
                    </div>
                </div>

                <div v-if="list.warnings?.length" class="mt-3 rounded-input bg-tag-amber-bg p-3 text-small text-tag-amber-text">
                    <p v-for="(w, i) in list.warnings" :key="i" class="flex items-start gap-1.5">
                        <TriangleAlert class="mt-0.5 size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                        <span>{{ w }}</span>
                    </p>
                </div>
            </div>
        </Panel>

        <Panel v-if="!list && !showDrafting" class="mt-4">
            <div class="card-surface">
                <EmptyState
                    bare
                    title="Belum ada yang dapat dicairkan"
                    description="Buat dan verifikasi daftar nominatif di tab Nominatif & Kuitansi terlebih dahulu."
                    :icon="Banknote"
                />
            </div>
        </Panel>

        <Panel v-if="showDrafting" class="mt-4">
            <div class="card-surface">
                <CardHeader title="Rincian Nominatif" :icon="FileSpreadsheet" />
                <EmptyState
                    v-if="!items.length"
                    bare
                    title="Belum ada daftar nominatif"
                    description="Klik Buat Nominatif untuk menghitung komponen peserta berdasarkan tarif aktif."
                    :icon="FileSpreadsheet"
                />
                <div v-else class="overflow-x-auto rounded-inner border border-border">
                    <table class="w-full min-w-[760px] border-collapse text-left">
                        <thead>
                            <tr class="border-b border-border text-table-head text-ink-secondary">
                                <th class="px-3 py-3" scope="col">
                                    <span class="inline-flex items-center gap-1.5">
                                        <UserRound class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        Nama
                                    </span>
                                </th>
                                <th class="px-3 py-3" scope="col">
                                    <span class="inline-flex items-center gap-1.5">
                                        <Users class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        Jenis
                                    </span>
                                </th>
                                <th class="px-3 py-3 text-right" scope="col">
                                    <span class="inline-flex items-center justify-end gap-1.5">
                                        <Banknote class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        Bruto
                                    </span>
                                </th>
                                <th class="px-3 py-3 text-right" scope="col">
                                    <span class="inline-flex items-center justify-end gap-1.5">
                                        <Percent class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        Pajak
                                    </span>
                                </th>
                                <th class="px-3 py-3 text-right" scope="col">
                                    <span class="inline-flex items-center justify-end gap-1.5">
                                        <WalletCards class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        Netto
                                    </span>
                                </th>
                                <th class="px-3 py-3" scope="col">
                                    <span class="inline-flex items-center gap-1.5">
                                        <CircleCheck class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        Status
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in items" :key="item.id" class="border-b border-border last:border-0">
                                <td class="px-3 py-3 text-body text-ink">{{ item.name ?? item.user_id }}</td>
                                <td class="px-3 py-3 text-body text-ink-secondary">{{ formatStatusLabel(item.recipient_type) }}</td>
                                <td class="px-3 py-3 text-right text-body tabular-nums text-ink">{{ formatRupiah(item.gross_amount) }}</td>
                                <td class="px-3 py-3 text-right text-body tabular-nums text-ink">{{ formatRupiah(item.tax_amount) }}</td>
                                <td class="px-3 py-3 text-right text-body font-semibold tabular-nums text-ink">{{ formatRupiah(item.net_amount) }}</td>
                                <td class="px-3 py-3"><StatusPill :status="item.status" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-small text-ink-muted">
                    Estimasi komponen: uang harian, transport, akomodasi, dan honor fasilitator dihitung dari tarif aktif. Pajak mengikuti aturan status penerima; default 2% bila aturan tidak tersedia.
                </p>
            </div>
        </Panel>
    </div>
</template>
