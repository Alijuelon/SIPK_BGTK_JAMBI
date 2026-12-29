<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Users } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DataTable, { type DataTableColumn } from '@/components/DataTable.vue';
import PanitiaPage from '@/components/PanitiaPage.vue';
import Panel from '@/components/Panel.vue';
import { buttonVariants } from '@/components/ui/button';

const props = defineProps<{
    position: string;
    positions: { key: string; label: string; href: string }[];
    activities: any[];
}>();

const columns: DataTableColumn[] = [
    { key: 'title', label: 'Kegiatan' },
    { key: 'applicants_count', label: 'Pendaftar', align: 'right' },
    { key: 'selected_count', label: 'Terpilih / Kuota', align: 'right' },
    { key: 'participants_locked_at', label: 'Status daftar' },
    { key: 'actions', label: 'Aksi', sortable: false },
];

const linkSecondary = [
    buttonVariants({ variant: 'secondary', size: 'sm' }),
    'text-primary',
];
</script>

<template>
    <PanitiaPage
        title="Panitia — Ketua · Peserta"
        description="Data peserta, registrasi, verifikasi, dan pembagian kelas."
        :icon="Users"
        :position="props.position"
        :positions="props.positions"
    >
        <Panel>
            <div class="card-surface">
                <CardHeader title="Peserta per Kegiatan" :icon="Users" />
                <DataTable
                    :columns="columns"
                    :rows="props.activities"
                    mobile-table
                    search-placeholder="Cari kegiatan..."
                    empty-title="Belum ada kegiatan yang ditugaskan"
                    empty-description="Penugasan sebagai Ketua akan muncul setelah ditetapkan oleh Admin BGTK."
                >
                    <template #cell-title="{ row }">
                        <span class="font-semibold text-ink">{{
                            row.title
                        }}</span>
                    </template>
                    <template #cell-selected_count="{ row }">
                        {{ row.selected_count ?? 0 }} / {{ row.quota ?? '-' }}
                    </template>
                    <template #cell-participants_locked_at="{ row }">
                        <span class="text-small font-medium text-ink">
                            {{
                                row.participants_locked_at
                                    ? 'Terkunci'
                                    : 'Terbuka'
                            }}
                        </span>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="`/panitia/kegiatan/${row.id}/pendaftar`"
                                :class="linkSecondary"
                                >Kelola Pendaftar</Link
                            >
                            <Link
                                :href="`/panitia/kegiatan/${row.id}/pembelajaran`"
                                :class="linkSecondary"
                                >Pembagian Kelas</Link
                            >
                        </div>
                    </template>
                </DataTable>
            </div>
        </Panel>
    </PanitiaPage>
</template>
