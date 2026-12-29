<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Bell, Check, CheckCheck, Clock } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';

type NotificationItem = {
    id: number;
    activity_id: number | null;
    type: string;
    title: string;
    body: string | null;
    read_at: string | null;
    created_at: string;
};

const props = withDefaults(
    defineProps<{
        notifications?: NotificationItem[];
        unreadCount?: number;
    }>(),
    { notifications: () => [], unreadCount: 0 },
);

const markRead = (id: number) => {
    router.post(`/notifikasi/${id}/baca`, {}, { preserveScroll: true });
};

const markAllRead = () => {
    router.post('/notifikasi/baca-semua', {}, { preserveScroll: true });
};

const formatDate = (value: string) =>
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
    <Head title="Notifikasi" />
    <div class="space-y-3">
        <PageHeader
            title="Notifikasi"
            :icon="Bell"
            :description="`${props.unreadCount} notifikasi belum dibaca`"
        >
            <button
                v-if="props.unreadCount > 0"
                type="button"
                class="inline-flex min-h-11 items-center gap-2 rounded-button bg-primary px-4 text-button font-semibold text-primary-foreground shadow-item transition hover:bg-primary-dark"
                @click="markAllRead"
            >
                <CheckCheck class="size-4" stroke-width="1.75" />
                Tandai semua dibaca
            </button>
        </PageHeader>

        <Panel>
            <div class="card-surface">
                <div v-if="props.notifications.length" class="space-y-2">
                    <component
                        :is="n.read_at ? 'div' : 'button'"
                        v-for="n in props.notifications"
                        :key="n.id"
                        type="button"
                        class="item-surface block w-full p-4 text-left"
                        :class="{ 'opacity-70': n.read_at }"
                        @click="!n.read_at && markRead(n.id)"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="flex min-w-0 items-start gap-2">
                                <Bell class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                <p class="font-semibold text-ink">{{ n.title }}</p>
                            </div>
                            <span class="inline-flex items-center gap-1.5 text-small text-ink-muted">
                                <Clock class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                                {{ formatDate(n.created_at) }}
                            </span>
                        </div>
                        <p v-if="n.body" class="mt-1 text-small text-ink-secondary">{{ n.body }}</p>
                        <p v-if="!n.read_at" class="mt-2 inline-flex items-center gap-1.5 text-tag font-semibold text-primary">
                            <Check class="size-3.5 shrink-0" stroke-width="1.75" aria-hidden="true" />
                            Tandai sudah dibaca
                        </p>
                    </component>
                </div>
                <div v-else class="flex flex-col items-center gap-2 px-4 py-10 text-center">
                    <Bell class="size-6 text-ink-muted" stroke-width="1.75" />
                    <p class="text-body font-semibold text-ink">Belum ada notifikasi</p>
                    <p class="text-small text-ink-secondary">Pemberitahuan kegiatan akan muncul di halaman ini.</p>
                </div>
            </div>
        </Panel>
    </div>
</template>
