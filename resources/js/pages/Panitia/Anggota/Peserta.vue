<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ClipboardCheck, FileCheck2, Users } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, {
    type DataTableColumn,
    type DataTableRow,
} from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { buttonVariants } from '@/components/ui/button';
import { formatDateTime } from '@/lib/date';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

type SessionRow = {
    id: number;
    title: string;
    total_jp: number;
    starts_at: string | null;
};

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'participants_locked_at', label: 'Status Daftar', sortable: false },
    { key: 'stats', label: 'Peserta', sortable: false },
    { key: 'sessions', label: 'Sesi & Presensi', sortable: false },
    { key: 'aksi', label: 'Aksi', sortable: false },
];

const rows: DataTableRow[] = props.activities;

const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
];

const sessionList = (activity: DataTableRow): SessionRow[] =>
    Array.isArray(activity.sessions) ? (activity.sessions as SessionRow[]) : [];
</script>

<template>
    <PanitiaPage
        title="Panitia — Anggota · Peserta"
        description="Registrasi, verifikasi, dan absensi peserta sesuai penugasan."
        :icon="Users"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader title="Peserta & Presensi" :icon="Users" />
                <DataTable
                    :columns="columns"
                    :rows="rows"
                    mobile-table
                    search-placeholder="Cari kegiatan..."
                    empty-title="Belum ada kegiatan yang ditugaskan"
                    empty-description="Penugasan sebagai Anggota akan muncul setelah ditetapkan oleh Admin BGTK."
                >
                    <template #cell-title="{ row }">
                        <span class="text-body font-semibold text-ink">
                            {{ row.title }}
                        </span>
                    </template>
                    <template #cell-participants_locked_at="{ row }">
                        <StatusPill
                            v-if="row.participants_locked_at"
                            label="Terkunci"
                            tone="slate"
                        />
                        <StatusPill v-else label="Terbuka" tone="green" />
                    </template>
                    <template #cell-stats="{ row }">
                        <p class="text-small text-ink-secondary">
                            Pendaftar {{ row.applicants_count }} · Terpilih
                            {{ row.selected_count }}/{{ row.quota ?? '-' }}
                        </p>
                    </template>
                    <template #cell-sessions="{ row }">
                        <div class="min-w-0 space-y-3">
                            <div v-for="s in sessionList(row)" :key="s.id">
                                <p class="text-body font-semibold text-ink">
                                    {{ s.title }}
                                </p>
                                <p class="text-small text-ink-muted">
                                    {{ s.total_jp }} JP ·
                                    {{
                                        s.starts_at
                                            ? formatDateTime(s.starts_at)
                                            : '-'
                                    }}
                                </p>
                                <div class="mt-1 flex flex-wrap gap-2">
                                    <Link
                                        :href="`/sesi/${s.id}/presensi/review`"
                                        :class="linkSecondary"
                                    >
                                        <ClipboardCheck
                                            class="size-4"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        Review Presensi
                                    </Link>
                                    <Link
                                        :href="`/sesi/${s.id}/presensi/rekap`"
                                        :class="linkSecondary"
                                    >
                                        <FileCheck2
                                            class="size-4"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        Rekap Sesi
                                    </Link>
                                </div>
                            </div>
                            <p
                                v-if="sessionList(row).length === 0"
                                class="text-small text-ink-muted"
                            >
                                Belum ada sesi kelas untuk kegiatan ini.
                            </p>
                        </div>
                    </template>
                    <template #cell-aksi="{ row }">
                        <Link
                            :href="`/panitia/kegiatan/${row.id}/pendaftar`"
                            :class="buttonVariants({ size: 'sm' })"
                        >
                            <Users
                                class="size-4"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                            Verifikasi Berkas
                        </Link>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>
