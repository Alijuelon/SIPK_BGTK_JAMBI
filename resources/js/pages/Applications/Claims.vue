<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { ArrowLeft, Banknote, Download, History, MapPin, Paperclip, Pencil, Plus, Trash2, WalletCards } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatRupiah } from '@/lib/status';

type ClaimRoute = { from: string; to: string; amount: number | string };

const props = defineProps<{
    activity: any;
    claims?: any[];
    claimWindow?: { opens_at?: string | null; closes_at?: string | null; is_open?: boolean };
}>();

const claims = computed(() => props.claims ?? []);
const windowOpen = computed(() => props.claimWindow?.is_open ?? true);

const amount = ref(0);
const note = ref('');
const routes = ref<ClaimRoute[]>([{ from: '', to: '', amount: '' }]);
const files = ref<File[]>([]);
const editingId = ref<number | null>(null);
const formOpen = ref(false);
const busy = ref(false);
const openCreate = () => {
    resetForm();
    formOpen.value = true;
};
const setFormOpen = (open: boolean) => {
    formOpen.value = open;
    if (!open) resetForm();
};

const addRoute = () => routes.value.push({ from: '', to: '', amount: '' });
const removeRoute = (index: number) => {
    if (routes.value.length > 1) routes.value.splice(index, 1);
};

const onFiles = (event: Event) => {
    const input = event.target as HTMLInputElement;
    files.value = input.files ? Array.from(input.files) : [];
};

const resetForm = () => {
    editingId.value = null;
    amount.value = 0;
    note.value = '';
    routes.value = [{ from: '', to: '', amount: '' }];
    files.value = [];
};

const editClaim = (claim: any) => {
    editingId.value = claim.id;
    amount.value = Number(claim.amount ?? 0);
    note.value = claim.note ?? '';
    const parsed = typeof claim.routes === 'string' ? safeParse(claim.routes) : claim.routes;
    routes.value = Array.isArray(parsed) && parsed.length
        ? parsed.map((r: any) => ({ from: r.from ?? '', to: r.to ?? '', amount: r.amount ?? '' }))
        : [{ from: '', to: '', amount: '' }];
    files.value = [];
    formOpen.value = true;
};

function safeParse(value: string): any[] {
    try {
        return JSON.parse(value);
    } catch {
        return [];
    }
}

const submit = () => {
    busy.value = true;
    const data = new FormData();
    data.append('amount', String(amount.value));
    data.append('note', note.value);
    routes.value.forEach((route, index) => {
        data.append(`routes[${index}][from]`, route.from);
        data.append(`routes[${index}][to]`, route.to);
        if (route.amount !== '' && route.amount !== null) {
            data.append(`routes[${index}][amount]`, String(route.amount));
        }
    });
    files.value.forEach((file, index) => data.append(`receipts[${index}]`, file));

    const url = editingId.value
        ? `/kegiatan/${props.activity.id}/keuangan/klaim/${editingId.value}/revisi`
        : `/kegiatan/${props.activity.id}/keuangan/klaim`;

    router.post(url, data, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            resetForm();
            formOpen.value = false;
        },
        onFinish: () => {
            busy.value = false;
        },
    });
};
</script>

<template>
    <Head title="Klaim perjalanan" />
    <div class="space-y-3">
        <PageHeader title="Klaim Perjalanan" :description="activity.title" :icon="WalletCards">
            <Link
                href="/kegiatan-saya"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
            <Button v-if="windowOpen" type="button" size="sm" @click="openCreate">
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Ajukan Klaim
            </Button>
        </PageHeader>

        <Panel v-if="!windowOpen" class="mx-auto max-w-xl">
            <div class="card-surface">
                <p class="text-body text-tag-amber-text">
                    Jendela pengajuan klaim sedang ditutup.
                    <span v-if="claimWindow?.opens_at"> Dibuka: {{ claimWindow.opens_at }}.</span>
                    <span v-if="claimWindow?.closes_at"> Ditutup: {{ claimWindow.closes_at }}.</span>
                </p>
            </div>
        </Panel>

        <div class="mx-auto max-w-xl space-y-3">
            <EmptyState
                v-if="!claims.length"
                :icon="WalletCards"
                title="Belum ada klaim yang diajukan untuk kegiatan ini."
            />
            <Panel v-for="claim in claims" :key="claim.id">
                <div class="card-surface">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <p class="flex items-center gap-1.5 text-body font-semibold text-ink">
                                <Banknote class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Klaim #{{ claim.id }} · {{ formatRupiah(claim.amount) }}
                            </p>
                            <p class="text-small text-ink-secondary">
                                Bruto {{ formatRupiah(claim.gross_amount) }} · Pajak {{ formatRupiah(claim.tax_amount) }} · Neto
                                {{ formatRupiah(claim.net_amount) }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <StatusPill :status="claim.status" />
                            <Button
                                v-if="['draft', 'returned'].includes(claim.status) && windowOpen"
                                type="button"
                                size="sm"
                                variant="secondary"
                                @click="editClaim(claim)"
                            >
                                <Pencil class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Revisi
                            </Button>
                        </div>
                    </div>

                    <p v-if="claim.revision_note" class="mt-2 rounded-input border border-warning/30 bg-tag-amber-bg px-3 py-2 text-small text-tag-amber-text">
                        Catatan pengembalian: {{ claim.revision_note }}
                    </p>
                    <p v-if="claim.note" class="mt-2 text-small text-ink-secondary">Catatan: {{ claim.note }}</p>

                    <div v-if="claim.receipt_rows?.length" class="mt-3 space-y-1.5">
                        <p class="inline-flex items-center gap-1.5 text-table-head text-ink-secondary">
                            <Paperclip class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Bukti & rute
                        </p>
                        <div
                            v-for="(row, index) in claim.receipt_rows"
                            :key="row.id"
                            class="item-surface flex flex-wrap items-center justify-between gap-2 p-3 text-small"
                        >
                            <span class="text-ink">
                                <span v-if="row.route_from || row.route_to">{{ row.route_from }} → {{ row.route_to }} · </span>
                                {{ formatRupiah(row.amount) }}
                                <span v-if="row.verification_status && row.verification_status !== 'pending'" class="ml-2 inline-flex items-center gap-1">
                                    <StatusPill
                                        :status="row.verification_status"
                                        :label="row.verification_status === 'valid' ? 'Valid' : row.verification_status === 'kurang_bukti' ? 'Kurang Bukti' : 'Ditolak'"
                                    />
                                </span>
                                <span v-if="row.verification_note" class="block text-ink-muted">Catatan: {{ row.verification_note }}</span>
                            </span>
                            <a :href="`/kegiatan/${activity.id}/keuangan/klaim/${claim.id}/bukti/${index}`" class="inline-flex items-center gap-1.5 font-semibold text-primary hover:underline">
                                <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Unduh bukti
                            </a>
                        </div>
                    </div>

                    <ul v-if="claim.histories?.length" class="mt-3 space-y-1 text-small text-ink-secondary">
                        <li v-for="h in claim.histories" :key="h.id" class="flex items-start gap-1.5">
                            <History class="mt-0.5 size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            <span>
                                {{ h.from_status }} → <span class="font-semibold text-ink">{{ h.to_status }}</span>
                                <span v-if="h.note"> · {{ h.note }}</span>
                            </span>
                        </li>
                    </ul>
                </div>
            </Panel>
        </div>
        <FormModal
            :open="formOpen"
            :title="editingId ? 'Revisi Klaim' : 'Ajukan Klaim Baru'"
            description="Isi jumlah klaim, rute perjalanan, catatan, dan unggah bukti pendukung."
            form-id="claim-form"
            size="lg"
            :processing="busy"
            :submit-label="editingId ? 'Simpan Revisi' : 'Ajukan Klaim'"
            @update:open="setFormOpen"
        >
            <form id="claim-form" class="grid gap-3" @submit.prevent="submit">
                <FormField label="Jumlah klaim (Rp)" for-id="claim-amount" required>
                    <Input id="claim-amount" v-model="amount" type="number" min="1" required placeholder="Jumlah (Rp)" :icon="Banknote" />
                </FormField>

                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <p class="inline-flex items-center gap-1.5 text-small font-semibold text-ink">
                            <MapPin class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                            Rute perjalanan
                        </p>
                        <Button type="button" variant="secondary" size="sm" @click="addRoute">
                            <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Tambah rute
                        </Button>
                    </div>
                    <div v-for="(route, index) in routes" :key="index" class="grid gap-2 sm:grid-cols-[1fr_1fr_140px_auto]">
                        <Input v-model="route.from" required :placeholder="`Asal rute ${index + 1}`" :icon="MapPin" />
                        <Input v-model="route.to" required :placeholder="`Tujuan rute ${index + 1}`" :icon="MapPin" />
                        <Input v-model="route.amount" type="number" min="0" placeholder="Nominal bukti" :icon="Banknote" />
                        <Button type="button" variant="secondary" size="sm" @click="removeRoute(index)">
                            <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Hapus
                        </Button>
                    </div>
                    <p class="text-small text-ink-secondary">
                        Bila nominal rute diisi, totalnya harus mencukupi jumlah klaim.
                    </p>
                </div>

                <FormField label="Catatan perjalanan" for-id="claim-note">
                    <Textarea id="claim-note" v-model="note" placeholder="Catatan perjalanan" />
                </FormField>
                <FormField
                    label="Unggah multi-bukti (PDF/JPG/PNG, maks 5 berkas)"
                    for-id="claim-files"
                    hint="Beberapa berkas dapat dipilih sekaligus."
                >
                    <input
                        id="claim-files"
                        type="file"
                        multiple
                        accept=".pdf,.jpg,.jpeg,.png"
                        class="block h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink file:mr-2 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1 file:text-small file:font-semibold file:text-primary"
                        @change="onFiles"
                    />
                </FormField>

            </form>
        </FormModal>

    </div>
</template>
