<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CalendarDays,
    ClipboardCheck,
    FileCheck2,
    FileText,
    GraduationCap,
    Layers3,
} from '@lucide/vue';
import { computed } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, { type DataTableColumn } from '@/components/DataTable.vue';
import DetailItem from '@/components/DetailItem.vue';
import PageHeader from '@/components/PageHeader.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import ProgressBar from '@/components/ProgressBar.vue';
import StatusPill from '@/components/StatusPill.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatDate, formatDateTime } from '@/lib/date';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

const activity = computed(() => props.activities[0] ?? null);
const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
];

const sessionColumns: DataTableColumn[] = [
    { key: 'title', label: 'Sesi' },
    { key: 'starts_at', label: 'Jadwal', align: 'right' },
    { key: 'actions', label: 'Aksi', sortable: false },
];
</script>

<template>
    <PanitiaPage
        :title="
            activity ? `Panitia - Ketua · ${activity.title}` : 'Detail Kegiatan'
        "
        description="Pusat pengelolaan operasional Ketua untuk kegiatan terpilih."
        :icon="Layers3"
        :position="props.position"
        :positions="props.positions"
    >
        <div v-if="activity" class="space-y-4">
            <PageHeader
                back-href="/panitia/ketua/kegiatan"
                back-label="Kembali ke daftar kegiatan"
                :title="activity.title"
                :icon="CalendarDays"
                :description="`${formatDate(activity.starts_at)} - ${formatDate(activity.ends_at)} · MAK: ${activity.mak_code ?? '-'}`"
            >
                <StatusPill :status="activity.status" />
            </PageHeader>

            <Panel>
                <div class="card-surface space-y-4">
                    <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <DetailItem
                            label="Pendaftar"
                            :value="String(activity.applicants_count ?? 0)"
                        />
                        <DetailItem
                            label="Terpilih / Kuota"
                            :value="`${activity.selected_count ?? 0} / ${activity.quota ?? '-'}`"
                        />
                        <DetailItem
                            label="Lulus"
                            :value="String(activity.passed_count ?? 0)"
                        />
                        <DetailItem
                            label="Arsip"
                            :value="
                                activity.archived_at
                                    ? 'Sudah diarsipkan'
                                    : 'Belum diarsipkan'
                            "
                        />
                    </dl>
                    <div class="soft-inner p-4">
                        <ProgressBar
                            label="Peserta Terpilih terhadap Kuota"
                            :value="activity.selected_count ?? 0"
                            :max="Math.max(1, activity.quota ?? 1)"
                            :caption="`${activity.selected_count ?? 0} / ${activity.quota ?? 0} peserta`"
                        />
                    </div>
                </div>
            </Panel>

            <div class="grid gap-4 lg:grid-cols-3">
                <Panel>
                    <div class="card-surface space-y-3">
                        <h2 class="text-card-title text-ink">
                            Kelas & Pembelajaran
                        </h2>
                        <div class="flex flex-wrap gap-2">
                            <Link
                                :href="`/panitia/kegiatan/${activity.id}/pembelajaran`"
                                :class="linkSecondary"
                            >
                                <Layers3
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Kelas & Sesi
                            </Link>
                        </div>
                    </div>
                </Panel>

                <Panel>
                    <div class="card-surface space-y-3">
                        <h2 class="text-card-title text-ink">
                            Kehadiran & Dokumen
                        </h2>
                        <div class="flex flex-wrap gap-2">
                            <Link
                                :href="`/kegiatan/${activity.id}/presensi/rekap`"
                                :class="linkSecondary"
                            >
                                <ClipboardCheck
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Rekap Presensi
                            </Link>
                            <Link
                                :href="`/kegiatan/${activity.id}/operasional`"
                                :class="linkSecondary"
                            >
                                <FileText
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Dokumen & Operasional
                            </Link>
                        </div>
                    </div>
                </Panel>

                <Panel>
                    <div class="card-surface space-y-3">
                        <h2 class="text-card-title text-ink">
                            Kelulusan & Laporan Akhir
                        </h2>
                        <div class="flex flex-wrap gap-2">
                            <Link
                                :href="`/kegiatan/${activity.id}/kelulusan`"
                                :class="linkSecondary"
                            >
                                <GraduationCap
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Kelulusan
                            </Link>
                            <Link
                                :href="`/kegiatan/${activity.id}/kelulusan#laporan-akhir`"
                                :class="linkSecondary"
                            >
                                <FileCheck2
                                    class="size-4"
                                    stroke-width="1.75"
                                    aria-hidden="true"
                                />
                                Laporan Akhir
                            </Link>
                        </div>
                    </div>
                </Panel>
            </div>

            <Panel>
                <div class="card-surface">
                    <CardHeader
                        title="Daftar Sesi Kelas"
                        :icon="CalendarDays"
                    />
                    <DataTable
                        :columns="sessionColumns"
                        :rows="activity.sessions ?? []"
                        mobile-table
                        :searchable="false"
                        empty-title="Belum ada sesi kelas"
                        empty-description="Tambahkan kelas dan jadwal sesi melalui menu Kelas & Sesi."
                    >
                        <template #cell-title="{ row }">
                            <span class="font-semibold text-ink">{{
                                row.title
                            }}</span>
                        </template>
                        <template #cell-starts_at="{ row }">
                            {{ row.total_jp }} JP ·
                            {{ formatDateTime(String(row.starts_at ?? '')) }}
                        </template>
                        <template #cell-actions="{ row }">
                            <div class="flex flex-wrap items-center gap-2">
                                <Link
                                    :href="`/sesi/${row.id}/presensi/review`"
                                    :class="linkSecondary"
                                    >Review Presensi</Link
                                >
                                <Link
                                    :href="`/sesi/${row.id}/presensi/rekap`"
                                    :class="linkSecondary"
                                    >Rekap Sesi</Link
                                >
                            </div>
                        </template>
                    </DataTable>
                </div>
            </Panel>
        </div>
    </PanitiaPage>
</template>
