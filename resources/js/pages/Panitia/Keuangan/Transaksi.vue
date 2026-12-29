<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { WalletCards } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
} from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatRupiah } from '@/lib/status';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

const linkSecondary = [buttonVariants({ variant: 'secondary', size: 'sm' }), 'text-primary'];

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'claims_count', label: 'Klaim & anggaran' },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const rupiah = (value: unknown): string => formatRupiah(Number(value ?? 0));
</script>

<template>
    <PanitiaPage
        title="Panitia — Keuangan · Transaksi"
        description="Pengeluaran, pembayaran, dan perjalanan dinas."
        :icon="WalletCards"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Ringkasan Transaksi"
                    subtitle="Perjalanan dinas &amp; klaim transport peserta tercatat pada klaim dan daftar nominatif kegiatan."
                />
                <DataTable
                    :columns="columns"
                    :rows="props.activities"
                    search-placeholder="Cari kegiatan..."
                    empty-title="Belum ada kegiatan keuangan"
                    empty-description="Kegiatan dengan penugasan posisi Keuangan akan tampil di sini."
                >
                    <template #cell-title="{ row }">
                        <span class="text-body font-semibold text-ink">{{ row.title }}</span>
                    </template>
                    <template #cell-claims_count="{ row }">
                        <div class="text-small text-ink-secondary">
                            <p>
                                Klaim: {{ row.claims_count ?? 0 }} · Menunggu proses:
                                {{ row.pending_claims_count ?? 0 }}
                            </p>
                            <p class="mt-0.5">
                                Komitmen: {{ rupiah(row.budget_committed) }} · Realisasi:
                                {{ rupiah(row.budget_realized) }}
                            </p>
                        </div>
                    </template>
                    <template #cell-aksi="{ row }">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <Link :href="`/kegiatan/${row.id}/keuangan#klaim`" :class="linkSecondary">
                                Klaim &amp; Pembayaran
                            </Link>
                            <Link :href="`/kegiatan/${row.id}/keuangan/nominatif`" :class="linkSecondary">
                                Nominatif &amp; Bukti Bayar
                            </Link>
                            <Link href="/nominatif" :class="linkSecondary">Daftar Nominatif</Link>
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>