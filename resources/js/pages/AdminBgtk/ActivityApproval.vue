<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Check, Clock, Eye, History, KeyRound, ListChecks, Lock, ShieldCheck, UserRound, Users } from '@lucide/vue';
import type { TagTone } from '@/components/TagChip.vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import MessageCard from '@/components/MessageCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type ActivityRow = {
    id: number;
    title: string;
    approval_status: string;
    status: string;
    quota: number;
    created_at: string;
    creator?: { name: string } | null;
};

const props = defineProps<{ activities: ActivityRow[]; filter?: string }>();
const page = usePage();
const passphrase = ref('');
const processing = ref<number | null>(null);

const errors = computed(() => page.props.errors as Record<string, string | undefined>);

const statusLabel = (value: string): string =>
    ({
        pending_approval: 'Menunggu Persetujuan',
        approved: 'Disetujui',
        returned: 'Dikembalikan',
    })[value] ?? value;

const statusTone = (value: string): TagTone =>
    value === 'pending_approval'
        ? 'amber'
        : value === 'approved'
          ? 'green'
          : value === 'returned'
            ? 'red'
            : 'blue';

const approve = (id: number) => {
    processing.value = id;
    router.post(
        `/approval/activities/${id}/approve`,
        { passphrase: passphrase.value },
        {
            preserveScroll: true,
            onFinish: () => {
                processing.value = null;
            },
        },
    );
};
</script>

<template>
    <Head title="Persetujuan Kegiatan" />
    <div class="space-y-3">
        <PageHeader
            title="Persetujuan Kegiatan"
            :icon="ShieldCheck"
            description="Tinjau usulan kegiatan Admin BGTK, lalu setujui agar kegiatan dibuka untuk pendaftaran."
        >
            <Link
                href="/pimpinan"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-pill border border-border bg-surface px-5 text-body font-semibold text-ink transition hover:bg-surface-soft"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali ke Dashboard
            </Link>
        </PageHeader>

        <div class="flex flex-wrap gap-2">
            <Link
                href="/approval/activities"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-pill px-4 text-body font-semibold transition"
                :class="(filter ?? 'pending_approval') === 'pending_approval' ? 'bg-primary text-primary-foreground shadow-item' : 'border border-border bg-surface text-ink-secondary hover:bg-surface-soft'"
            >
                <Clock class="size-4" stroke-width="1.75" aria-hidden="true" />
                Menunggu Persetujuan
            </Link>
            <Link
                href="/approval/activities?status=history"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-pill px-4 text-body font-semibold transition"
                :class="filter === 'history' ? 'bg-primary text-primary-foreground shadow-item' : 'border border-border bg-surface text-ink-secondary hover:bg-surface-soft'"
            >
                <History class="size-4" stroke-width="1.75" aria-hidden="true" />
                Riwayat
            </Link>
        </div>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Otorisasi Tanda Tangan Elektronik"
                    :icon="KeyRound"
                    subtitle="Passphrase diperlukan setiap kali menyetujui usulan kegiatan."
                />
                <FormField
                    label="Passphrase TTE (min. 6 karakter)"
                    for-id="passphrase"
                    :error="errors.passphrase"
                >
                    <Input
                        id="passphrase"
                        v-model="passphrase"
                        type="password"
                        :icon="Lock"
                        placeholder="Masukkan passphrase"
                        autocomplete="off"
                    />
                </FormField>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    :title="
                        filter === 'history'
                            ? 'Riwayat Persetujuan Kegiatan'
                            : 'Kegiatan Menunggu Persetujuan'
                    "
                    :icon="filter === 'history' ? History : ListChecks"
                    :subtitle="`${activities.length} usulan ditampilkan`"
                />

                <div v-if="activities.length" class="space-y-3">
                    <MessageCard
                        v-for="activity in activities"
                        :key="activity.id"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <Link
                                    :href="`/approval/activities/${activity.id}`"
                                    class="inline-flex min-h-11 items-center font-bold text-primary hover:underline"
                                >
                                    {{ activity.title }}
                                </Link>
                                <div class="flex flex-wrap items-center gap-2 text-small text-ink-secondary">
                                    <span class="inline-flex items-center gap-1.5">
                                        <UserRound class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        Pengusul:
                                        {{ activity.creator?.name ?? '-' }}
                                    </span>
                                    <span aria-hidden="true">·</span>
                                    <span class="inline-flex items-center gap-1.5">
                                        <Users class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                        Kuota
                                        <span class="tabular-nums">{{ activity.quota }}</span>
                                    </span>
                                    <StatusPill
                                        :label="statusLabel(activity.approval_status)"
                                        :tone="statusTone(activity.approval_status)"
                                    />
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <Link
                                    :href="`/approval/activities/${activity.id}`"
                                    class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-button font-semibold text-ink transition hover:bg-surface-soft md:min-h-10"
                                >
                                    <Eye class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    Tinjau
                                </Link>
                                <Button
                                    v-if="activity.approval_status === 'pending_approval'"
                                    type="button"
                                    size="sm"
                                    :disabled="processing === activity.id"
                                    @click="approve(activity.id)"
                                >
                                    <Check class="size-4" stroke-width="1.75" aria-hidden="true" />
                                    {{
                                        processing === activity.id
                                            ? 'Memproses...'
                                            : 'Setujui'
                                    }}
                                </Button>
                            </div>
                        </div>
                    </MessageCard>
                </div>
                <EmptyState
                    v-else
                    bare
                    :icon="filter === 'history' ? History : ShieldCheck"
                    :title="
                        filter === 'history'
                            ? 'Belum ada riwayat persetujuan'
                            : 'Tidak ada kegiatan yang menunggu persetujuan'
                    "
                    :description="
                        filter === 'history'
                            ? 'Riwayat persetujuan kegiatan akan tampil di sini.'
                            : 'Usulan baru dari Admin BGTK akan tampil di sini.'
                    "
                />
            </div>
        </Panel>
    </div>
</template>
