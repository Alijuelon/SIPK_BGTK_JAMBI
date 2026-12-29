<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Banknote,
    ChevronRight,
    Clock,
    FileCheck2,
    FileText,
    Landmark,
    Layers3,
    ListChecks,
    Users,
    WalletCards,
} from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import StatCard from '@/components/StatCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatRupiah } from '@/lib/status';

const props = defineProps<{
    position: string;
    positionLabel: string;
    positions: { key: string; label: string; href: string }[];
    stats: Record<string, number>;
    actions: { key: string; label: string; count: number; href: string }[];
    queue: { key: string; label: string; count: number; href: string }[];
    menuGroups: {
        title: string;
        items: { label: string; description: string; href: string | null }[];
    }[];
    isReadOnly?: boolean;
    activities: any[];
    transportClaims: {
        claim_id: number;
        activity_id: number;
        activity_title: string;
        claimant_name: string | null;
        from: string;
        to: string;
        amount: number;
        status: string;
    }[];
}>();

</script>

<template>
    <PanitiaPage
        title="Panitia — Keuangan"
        description="Ringkasan anggaran dan status keuangan kegiatan."
        :icon="WalletCards"
        :position="props.position"
        :positions="props.positions"
        compact
    >
        <section class="mb-3 grid gap-3 lg:grid-cols-[1.2fr_0.8fr]">
            <Panel>
                <div class="card-surface">
                    <h2
                        class="text-card-title flex items-center gap-2 text-ink"
                    >
                        <ListChecks
                            class="size-4 shrink-0 text-ink-muted"
                            stroke-width="1.75"
                            aria-hidden="true"
                        />
                        Perlu tindakan saya
                    </h2>
                    <div v-if="props.queue?.length" class="mt-3 grid gap-2">
                        <Link
                            v-for="item in props.queue"
                            :key="item.key"
                            :href="item.href"
                            class="item-surface text-body flex items-center justify-between gap-2 p-3 text-ink transition hover:bg-surface-soft"
                        >
                            <span class="min-w-0 font-semibold">{{
                                item.label
                            }}</span>
                            <span class="flex items-center gap-2">
                                <span
                                    v-if="item.count > 0"
                                    class="text-tag rounded-pill bg-tag-blue-bg px-2.5 py-1 text-tag-blue-text"
                                    >{{ item.count }}</span
                                >
                                <ChevronRight
                                    class="size-4 shrink-0 text-ink-muted"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                            </span>
                        </Link>
                    </div>
                    <EmptyState
                        v-else
                        bare
                        title="Belum ada antrean klaim"
                        description="Klaim peserta yang masuk akan tampil di sini."
                        :icon="Banknote"
                    />
                </div>
            </Panel>
            <Panel>
                <div class="card-surface">
                    <h2
                        class="text-card-title flex items-center gap-2 text-ink"
                    >
                        <FileText
                            class="size-4 shrink-0 text-ink-muted"
                            stroke-width="1.75"
                            aria-hidden="true"
                        />
                        Nominatif &amp; SPJ
                    </h2>
                    <p class="text-body mt-1 text-ink-secondary">
                        Kelola daftar nominatif dan unduh bundel SPJ per
                        kegiatan.
                    </p>
                    <Link
                        href="/nominatif"
                        :class="[
                            buttonVariants({
                                variant: 'secondary',
                                size: 'sm',
                            }),
                            'mt-3 text-primary',
                        ]"
                    >
                        <FileCheck2
                            class="size-4"
                            stroke-width="1.75"
                            aria-hidden="true"
                        />
                        Buka Daftar Nominatif
                    </Link>
                </div>
            </Panel>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <StatCard
                label="Total Pagu"
                :value="formatRupiah(props.stats.total_ceiling ?? 0)"
                detail="Alokasi anggaran kegiatan"
                :icon="Landmark"
                compact
            />
            <StatCard
                label="Komitmen Berjalan"
                :value="formatRupiah(props.stats.total_committed ?? 0)"
                detail="Klaim sedang diproses"
                :icon="WalletCards"
                compact
            />
            <StatCard
                label="Realisasi Cair"
                :value="formatRupiah(props.stats.total_realized ?? 0)"
                detail="Telah dibayarkan"
                :icon="Banknote"
                compact
            />
            <StatCard
                label="Klaim Diproses"
                :value="props.stats.pending_claims ?? 0"
                detail="Menunggu verifikasi / pembayaran"
                :icon="Clock"
            />
            <StatCard
                label="Cek Komitmen"
                :value="props.stats.pending_commitments ?? 0"
                detail="Usulan menunggu pemeriksaan"
                :icon="ListChecks"
            />
            <StatCard
                label="Penerima Belum Valid"
                :value="props.stats.unverified_recipients ?? 0"
                detail="Data perlu diverifikasi"
                :icon="Users"
            />
        </section>

        <section class="mt-5 space-y-3">
            <h2 class="text-card-title text-ink">Klaim Transport</h2>
            <Panel>
                <div v-if="props.transportClaims.length" class="card-surface">
                    <table
                        class="w-full border-collapse text-left max-sm:block"
                    >
                        <thead class="max-sm:hidden">
                            <tr class="text-table-head text-ink-secondary">
                                <th
                                    class="border-b border-border px-3 py-2 font-semibold"
                                >
                                    Kegiatan
                                </th>
                                <th
                                    class="border-b border-border px-3 py-2 font-semibold"
                                >
                                    Peserta
                                </th>
                                <th
                                    class="border-b border-border px-3 py-2 font-semibold"
                                >
                                    Asal
                                </th>
                                <th
                                    class="border-b border-border px-3 py-2 font-semibold"
                                >
                                    Tujuan
                                </th>
                                <th
                                    class="border-b border-border px-3 py-2 text-right font-semibold"
                                >
                                    Nominal
                                </th>
                                <th
                                    class="border-b border-border px-3 py-2 font-semibold"
                                >
                                    Status
                                </th>
                            </tr>
                        </thead>
                        <tbody class="max-sm:grid max-sm:gap-3">
                            <tr
                                v-for="(claim, index) in props.transportClaims"
                                :key="`${claim.claim_id}-${index}`"
                                class="text-table-cell text-ink max-sm:grid max-sm:gap-x-3 max-sm:rounded-inner max-sm:border max-sm:border-border max-sm:p-3 sm:border-b sm:border-border sm:last:border-0"
                            >
                                <td
                                    class="px-3 py-3 max-sm:grid max-sm:grid-cols-[5.5rem_1fr] max-sm:gap-2 max-sm:before:content-['Kegiatan']"
                                >
                                    {{ claim.activity_title }}
                                </td>
                                <td
                                    class="px-3 py-3 max-sm:grid max-sm:grid-cols-[5.5rem_1fr] max-sm:gap-2 max-sm:before:content-['Peserta']"
                                >
                                    {{
                                        claim.claimant_name ||
                                        'Nama tidak tersedia'
                                    }}
                                </td>
                                <td
                                    class="px-3 py-3 max-sm:grid max-sm:grid-cols-[5.5rem_1fr] max-sm:gap-2 max-sm:before:content-['Asal']"
                                >
                                    {{ claim.from }}
                                </td>
                                <td
                                    class="px-3 py-3 max-sm:grid max-sm:grid-cols-[5.5rem_1fr] max-sm:gap-2 max-sm:before:content-['Tujuan']"
                                >
                                    {{ claim.to }}
                                </td>
                                <td
                                    class="px-3 py-3 text-right tabular-nums max-sm:grid max-sm:grid-cols-[5.5rem_1fr] max-sm:gap-2 max-sm:text-left max-sm:before:content-['Nominal']"
                                >
                                    {{ formatRupiah(claim.amount) }}
                                </td>
                                <td
                                    class="px-3 py-3 max-sm:grid max-sm:grid-cols-[5.5rem_1fr] max-sm:items-center max-sm:gap-2 max-sm:before:content-['Status']"
                                >
                                    <StatusPill :status="claim.status" />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    v-else
                    class="card-surface text-body py-5 text-center text-ink-secondary"
                >
                    Belum ada rincian klaim transport.
                </div>
            </Panel>
        </section>

        <EmptyState
            v-if="!props.activities.length"
            class="mt-3"
            title="Belum ada kegiatan keuangan"
            description="Kegiatan dengan penugasan posisi Keuangan akan tampil di sini."
            :icon="Landmark"
        />

        <section class="mt-5 space-y-3">
            <h2 class="text-card-title flex items-center gap-2 text-ink">
                <Layers3
                    class="size-4 shrink-0 text-ink-muted"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Menu Keuangan
            </h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <Panel v-for="group in props.menuGroups" :key="group.title">
                    <div class="card-surface">
                        <h3 class="text-card-title text-ink">{{ group.title }}</h3>
                        <div class="mt-3 divide-y divide-border">
                            <component
                                :is="item.href ? Link : 'div'"
                                v-for="item in group.items"
                                :key="item.label"
                                v-bind="item.href ? { href: item.href } : {}"
                                :class="[
                                    'flex items-start justify-between gap-3 py-3 first:pt-0 last:pb-0',
                                    item.href ? 'transition hover:text-primary' : 'text-ink-muted',
                                ]"
                            >
                                <span class="min-w-0">
                                    <span class="block text-body font-semibold text-ink">{{ item.label }}</span>
                                    <span class="mt-1 block text-small text-ink-secondary">{{ item.description }}</span>
                                </span>
                                <span v-if="item.href" class="shrink-0 text-small font-semibold text-primary">Buka</span>
                                <span v-else class="shrink-0 text-small font-semibold text-ink-muted">Belum tersedia</span>
                            </component>
                        </div>
                    </div>
                </Panel>
            </div>
        </section>
    </PanitiaPage>
</template>
