<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Activity,
    CalendarDays,
    CalendarRange,
    ChevronLeft,
    ChevronRight,
    Clock,
    Download,
    FileText,
    Filter,
    Globe,
    Hash,
    History,
    Search,
    Trash2,
    UserRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type DetailItem = { label: string; value: string };
type ChangeItem = { label: string; before: string | null; after: string | null };

type AuditRow = {
    id: number;
    event_label: string;
    actor_name: string | null;
    actor_email: string | null;
    ip_address: string | null;
    detail_items: DetailItem[];
    change_items: ChangeItem[];
    created_at: string;
};

type Filters = { actor_id: string; event: string; date_from: string; date_to: string; q: string };

const props = defineProps<{
    logs: AuditRow[];
    pagination: { page: number; total: number; per_page: number; last_page: number };
    filters: Filters;
    actors: { id: string; name: string }[];
}>();

const actorId = ref(props.filters.actor_id ?? '');
const event = ref(props.filters.event ?? '');
const dateFrom = ref(props.filters.date_from ?? '');
const dateTo = ref(props.filters.date_to ?? '');
const q = ref(props.filters.q ?? '');

const deleteTarget = ref<AuditRow | null>(null);
const clearOpen = ref(false);
const deleting = ref(false);

const hasFilter = computed(() =>
    Boolean(actorId.value || event.value || dateFrom.value || dateTo.value || q.value),
);

const params = (extra: Record<string, string | number> = {}) => {
    const out: Record<string, string | number> = { ...extra };
    if (actorId.value) out.actor_id = actorId.value;
    if (event.value) out.event = event.value;
    if (dateFrom.value) out.date_from = dateFrom.value;
    if (dateTo.value) out.date_to = dateTo.value;
    if (q.value) out.q = q.value;
    return out;
};

const applyFilter = () => router.get('/super-admin/audit', params(), { preserveState: true, preserveScroll: true, replace: true });
const goPage = (page: number) => router.get('/super-admin/audit', params({ page }), { preserveState: true, preserveScroll: true, replace: true });

const exportUrl = () => {
    const qs = new URLSearchParams(Object.entries(params()).map(([k, v]) => [k, String(v)])).toString();
    return `/super-admin/audit/export${qs ? `?${qs}` : ''}`;
};

const confirmDelete = () => {
    if (!deleteTarget.value) return;
    deleting.value = true;
    router.delete(`/super-admin/audit/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            deleteTarget.value = null;
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
};

const confirmClear = () => {
    deleting.value = true;
    const qs = new URLSearchParams(Object.entries(params()).map(([k, v]) => [k, String(v)])).toString();
    router.delete(`/super-admin/audit${qs ? `?${qs}` : ''}`, {
        preserveScroll: true,
        onSuccess: () => {
            clearOpen.value = false;
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
};

const formatTime = (value: string) =>
    new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Asia/Jakarta',
    }).format(new Date(value));
</script>

<template>
    <Head title="Audit log" />
    <div class="space-y-3">
        <PageHeader
            title="Audit Log"
            description="Jejak aktivitas sensitif sistem: pelaku, alamat IP, rincian kegiatan, dan perubahan data."
            :icon="History"
        >
            <div class="flex flex-wrap gap-2">
                <a :href="exportUrl()" :class="buttonVariants({ variant: 'secondary', size: 'sm' })">
                    <Download class="size-4" stroke-width="1.75" /> Export CSV
                </a>
                <Button
                    v-if="props.pagination.total > 0"
                    type="button"
                    variant="destructive"
                    size="sm"
                    @click="clearOpen = true"
                >
                    <Trash2 class="size-4" stroke-width="1.75" />
                    {{ hasFilter ? 'Hapus hasil saringan' : 'Hapus semua log' }}
                </Button>
            </div>
        </PageHeader>

        <FormModal
            :open="deleteTarget !== null"
            title="Hapus catatan audit?"
            :description="`Catatan '${deleteTarget?.event_label ?? ''}' pada ${deleteTarget ? formatTime(deleteTarget.created_at) : ''} akan dihapus permanen.`"
            form-id="audit-delete-form"
            submit-label="Hapus"
            processing-label="Menghapus..."
            destructive
            :processing="deleting"
            @update:open="deleteTarget = $event ? deleteTarget : null"
        >
            <form id="audit-delete-form" @submit.prevent="confirmDelete" />
        </FormModal>

        <FormModal
            :open="clearOpen"
            :title="hasFilter ? 'Hapus catatan audit sesuai saringan?' : 'Hapus semua catatan audit?'"
            :description="`${props.pagination.total} catatan audit yang cocok akan dihapus permanen dan tidak dapat dipulihkan.`"
            form-id="audit-clear-form"
            submit-label="Ya, hapus"
            processing-label="Menghapus..."
            destructive
            :processing="deleting"
            @update:open="clearOpen = $event"
        >
            <form id="audit-clear-form" @submit.prevent="confirmClear" />
        </FormModal>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Saring catatan" subtitle="Filter berdasarkan pelaku, jenis aktivitas, tanggal, atau kata kunci." :icon="Filter" />
                <form class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6 lg:items-end" @submit.prevent="applyFilter">
                    <FormField label="Pelaku" for-id="audit-actor">
                        <InputIcon :icon="UserRound">
                            <select id="audit-actor" v-model="actorId" class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink">
                                <option value="">Semua pelaku</option>
                                <option v-for="a in props.actors" :key="a.id" :value="a.id">{{ a.name }}</option>
                            </select>
                        </InputIcon>
                    </FormField>
                    <FormField label="Aktivitas" for-id="audit-event">
                        <Input id="audit-event" v-model="event" placeholder="misal sertifikat" :icon="Hash" />
                    </FormField>
                    <FormField label="Dari tanggal" for-id="audit-from">
                        <Input id="audit-from" v-model="dateFrom" type="date" :icon="CalendarDays" />
                    </FormField>
                    <FormField label="Sampai tanggal" for-id="audit-to">
                        <Input id="audit-to" v-model="dateTo" type="date" :icon="CalendarRange" />
                    </FormField>
                    <FormField label="Kata kunci" for-id="audit-q" class="lg:col-span-1">
                        <Input id="audit-q" v-model="q" placeholder="IP, nama, rincian..." :icon="Search" @keyup.enter="applyFilter" />
                    </FormField>
                    <button type="submit" :class="buttonVariants({ size: 'sm', class: 'min-h-11' })">
                        <Search class="size-4" stroke-width="1.75" /> Saring
                    </button>
                </form>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Catatan audit" :subtitle="`${props.pagination.total} baris`" :icon="FileText" />
                <EmptyState
                    v-if="!props.logs.length"
                    bare
                    title="Belum ada log audit"
                    description="Ubah filter atau aktivitas sensitif akan tercatat di sini."
                    :icon="History"
                />
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-small">
                        <thead>
                            <tr class="border-b border-border text-ink-secondary">
                                <th class="px-3 py-2">
                                    <span class="inline-flex items-center gap-1.5">
                                        <Clock class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        Waktu
                                    </span>
                                </th>
                                <th class="px-3 py-2">
                                    <span class="inline-flex items-center gap-1.5">
                                        <Activity class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        Aksi
                                    </span>
                                </th>
                                <th class="px-3 py-2">
                                    <span class="inline-flex items-center gap-1.5">
                                        <UserRound class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        Pelaku
                                    </span>
                                </th>
                                <th class="px-3 py-2">
                                    <span class="inline-flex items-center gap-1.5">
                                        <Globe class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        IP
                                    </span>
                                </th>
                                <th class="px-3 py-2">
                                    <span class="inline-flex items-center gap-1.5">
                                        <FileText class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        Ringkasan Perubahan
                                    </span>
                                </th>
                                <th class="px-3 py-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="log in props.logs" :key="log.id" class="border-b border-border align-top last:border-0">
                                <td class="whitespace-nowrap px-3 py-2 text-ink-secondary">{{ formatTime(log.created_at) }}</td>
                                <td class="px-3 py-2">
                                    <p class="font-semibold text-ink">{{ log.event_label }}</p>
                                </td>
                                <td class="px-3 py-2">
                                    <p class="font-semibold text-ink">{{ log.actor_name ?? 'Sistem' }}</p>
                                    <p class="text-ink-muted">{{ log.actor_email ?? '-' }}</p>
                                </td>
                                <td class="px-3 py-2 text-ink-secondary">{{ log.ip_address ?? '-' }}</td>
                                <td class="px-3 py-2">
                                    <ul v-if="log.detail_items.length" class="space-y-0.5 text-ink-secondary">
                                        <li v-for="(item, idx) in log.detail_items" :key="`d-${idx}`">
                                            <span class="font-medium text-ink">{{ item.label }}:</span> {{ item.value }}
                                        </li>
                                    </ul>
                                    <ul v-if="log.change_items.length" class="mt-1 space-y-0.5 text-ink-secondary">
                                        <li v-for="(change, idx) in log.change_items" :key="`c-${idx}`">
                                            <span class="font-medium text-ink">{{ change.label }}:</span>
                                            <template v-if="change.before !== null && change.after !== null">
                                                {{ change.before }} menjadi {{ change.after }}
                                            </template>
                                            <template v-else-if="change.after !== null">
                                                {{ change.after }}
                                            </template>
                                            <template v-else>
                                                {{ change.before }} (dihapus)
                                            </template>
                                        </li>
                                    </ul>
                                    <p v-if="!log.detail_items.length && !log.change_items.length" class="text-ink-muted">
                                        Tidak ada rincian tambahan.
                                    </p>
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <Button
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        @click="deleteTarget = log"
                                    >
                                        <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Hapus
                                    </Button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="props.pagination.last_page > 1" class="mt-3 flex items-center justify-between gap-2 text-small">
                    <span class="text-ink-secondary">Halaman {{ props.pagination.page }} dari {{ props.pagination.last_page }}</span>
                    <div class="flex gap-2">
                        <button type="button" :class="buttonVariants({ variant: 'secondary', size: 'sm' })" :disabled="props.pagination.page <= 1" @click="goPage(props.pagination.page - 1)">
                            <ChevronLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Sebelumnya
                        </button>
                        <button type="button" :class="buttonVariants({ variant: 'secondary', size: 'sm' })" :disabled="props.pagination.page >= props.pagination.last_page" @click="goPage(props.pagination.page + 1)">
                            Berikutnya
                            <ChevronRight class="size-4" stroke-width="1.75" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </div>
        </Panel>
    </div>
</template>
