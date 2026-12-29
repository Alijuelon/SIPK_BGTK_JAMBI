<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, CalendarDays, Check, CircleCheck, FileText, History, Lock, Paperclip, Percent, RotateCcw, ShieldCheck, Users, UsersRound } from '@lucide/vue';
import type { TagTone } from '@/components/TagChip.vue';
import CardHeader from '@/components/CardHeader.vue';
import DetailItem from '@/components/DetailItem.vue';
import FormField from '@/components/FormField.vue';
import InputError from '@/components/InputError.vue';
import MessageCard from '@/components/MessageCard.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

type Target = { level: string; region: string; gtk_type: string };
type Requirement = { name: string; required: boolean; notes?: string };
type Committee = { position: string; user?: { name: string; email?: string } | null };
type Activity = {
    id: number;
    code: string | null;
    title: string;
    description: string;
    type: string;
    mode: string;
    location: string;
    level: string;
    region: string;
    gtk_type: string;
    starts_at: string;
    ends_at: string;
    registration_opens_at: string;
    registration_closes_at: string;
    quota: number;
    minimum_attendance: number;
    passing_score: number;
    status: string;
    approval_status: string;
    return_reason: string | null;
    targets?: Target[] | null;
    requirements?: Requirement[] | null;
    required_documents?: string[] | null;
    committees?: Committee[];
};

const props = defineProps<{ activity: Activity; history: any[] }>();
const page = usePage();
const passphrase = ref('');
const returnNote = ref('');
const processing = ref(false);

const errors = computed(() => page.props.errors as Record<string, string | null | undefined>);

const positions: Record<string, string> = {
    pj: 'PJ',
    ketua: 'Ketua',
    anggota: 'Anggota',
    keuangan: 'Keuangan',
};

const statusLabel = (value: string): string =>
    ({
        pending_approval: 'Menunggu Persetujuan',
        approved: 'Disetujui',
        returned: 'Dikembalikan',
        draft: 'Draf',
        open: 'Dibuka',
        ongoing: 'Berjalan',
        completed: 'Selesai',
    })[value] ?? value;

const statusTone = (value: string): TagTone =>
    value === 'pending_approval'
        ? 'amber'
        : ['approved', 'open', 'ongoing', 'completed'].includes(value)
          ? 'green'
          : value === 'returned'
            ? 'red'
            : value === 'draft'
              ? 'slate'
              : 'blue';

const targets = computed<Target[]>(() => {
    if (props.activity.targets && props.activity.targets.length > 0) return props.activity.targets;
    return [{ level: props.activity.level, region: props.activity.region, gtk_type: props.activity.gtk_type }];
});

const requirements = computed<Requirement[]>(() => {
    if (props.activity.requirements && props.activity.requirements.length > 0) return props.activity.requirements;
    return (props.activity.required_documents ?? []).map((name) => ({ name, required: true }));
});

const approve = () => {
    processing.value = true;
    router.post(
        `/approval/activities/${props.activity.id}/approve`,
        { passphrase: passphrase.value },
        {
            preserveScroll: true,
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const returnActivity = () => {
    processing.value = true;
    router.post(
        `/approval/activities/${props.activity.id}/return`,
        { note: returnNote.value },
        {
            preserveScroll: true,
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};
</script>

<template>
    <Head title="Tinjau Kegiatan" />
    <div class="space-y-3">
        <PageHeader
            :title="activity.title"
            :icon="CalendarDays"
            :description="`${activity.code ?? '-'} · ${activity.type} · ${activity.mode} · ${activity.location}`"
        >
            <Link
                href="/approval/activities"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-pill border border-border bg-surface px-5 text-body font-semibold text-ink transition hover:bg-surface-soft"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Ringkasan Kegiatan" :icon="FileText" />
                <p class="whitespace-pre-line text-body text-ink">
                    {{ activity.description }}
                </p>
                <dl class="mt-4 grid gap-3 sm:grid-cols-2">
                    <DetailItem label="Status Persetujuan" :icon="ShieldCheck">
                        <StatusPill
                            :label="statusLabel(activity.approval_status)"
                            :tone="statusTone(activity.approval_status)"
                        />
                    </DetailItem>
                    <DetailItem label="Status Kegiatan" :icon="CircleCheck">
                        <StatusPill
                            :label="statusLabel(activity.status)"
                            :tone="statusTone(activity.status)"
                        />
                    </DetailItem>
                    <DetailItem
                        label="Pendaftaran"
                        :icon="CalendarDays"
                        :value="`${activity.registration_opens_at} s.d. ${activity.registration_closes_at}`"
                    />
                    <DetailItem
                        label="Pelaksanaan"
                        :icon="CalendarDays"
                        :value="`${activity.starts_at} s.d. ${activity.ends_at}`"
                    />
                    <DetailItem
                        label="Kuota"
                        :icon="Users"
                        :value="`${activity.quota} peserta`"
                    />
                    <DetailItem
                        label="Minimal kehadiran / nilai lulus"
                        :icon="Percent"
                        :value="`${activity.minimum_attendance}% / ${activity.passing_score}`"
                    />
                </dl>
                <p
                    v-if="activity.return_reason"
                    class="mt-4 rounded-input bg-tag-red-bg px-3 py-2 text-small text-danger"
                >
                    Catatan pengembalian sebelumnya: {{ activity.return_reason }}
                </p>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Sasaran Peserta" :icon="Users" />
                <ul class="grid gap-2 text-body">
                    <li
                        v-for="(target, index) in targets"
                        :key="`t-${index}`"
                        class="flex items-center gap-1.5 rounded-input bg-surface-soft px-3 py-2 text-ink"
                    >
                        <Users class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        Jenjang {{ target.level }} · Wilayah
                        {{ target.region }} · {{ target.gtk_type }}
                    </li>
                </ul>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Syarat & Berkas" :icon="Paperclip" />
                <ul class="grid gap-2 text-body">
                    <li
                        v-for="(requirement, index) in requirements"
                        :key="`r-${index}`"
                        class="flex items-center gap-1.5 rounded-input bg-surface-soft px-3 py-2 text-ink"
                    >
                        <Paperclip class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        {{ requirement.name }}
                        <span class="text-small text-ink-muted">
                            · {{ requirement.required ? 'Wajib' : 'Opsional' }}{{ requirement.notes ? ` · ${requirement.notes}` : '' }}
                        </span>
                    </li>
                    <li
                        v-if="requirements.length === 0"
                        class="text-body text-ink-muted"
                    >
                        Belum ada syarat.
                    </li>
                </ul>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Susunan Panitia" :icon="UsersRound" />
                <ul class="grid gap-2 text-body sm:grid-cols-2">
                    <li
                        v-for="(member, index) in activity.committees ?? []"
                        :key="`c-${index}`"
                        class="flex items-center justify-between gap-2 rounded-input bg-surface-soft px-3 py-2"
                    >
                        <span class="min-w-0 truncate text-ink">
                            {{ member.user?.name ?? '-' }}
                        </span>
                        <span class="text-small font-semibold text-ink-muted">
                            {{ positions[member.position] ?? member.position }}
                        </span>
                    </li>
                    <li
                        v-if="activity.committees?.length === 0"
                        class="text-body text-ink-muted"
                    >
                        Belum ada panitia.
                    </li>
                </ul>
            </div>
        </Panel>

        <Panel v-if="activity.approval_status === 'pending_approval'">
            <div class="card-surface">
                <CardHeader
                    title="Keputusan"
                    :icon="ShieldCheck"
                    subtitle="Setujui dengan passphrase TTE atau kembalikan untuk perbaikan."
                />
                <div class="grid gap-3">
                    <FormField
                        label="Passphrase TTE (min. 6 karakter)"
                        for-id="passphrase"
                    >
                        <Input
                            id="passphrase"
                            v-model="passphrase"
                            type="password"
                            :icon="Lock"
                            autocomplete="off"
                        />
                        <InputError :message="errors.passphrase ?? undefined" />
                    </FormField>
                    <div>
                        <Button type="button" :disabled="processing" @click="approve">
                            <Check class="size-4" stroke-width="1.75" aria-hidden="true" />
                            {{
                                processing
                                    ? 'Memproses...'
                                    : 'Setujui Kegiatan'
                            }}
                        </Button>
                    </div>

                    <FormField
                        label="Alasan pengembalian"
                        for-id="return-note"
                    >
                        <Textarea
                            id="return-note"
                            v-model="returnNote"
                            rows="3"
                            placeholder="Tuliskan catatan perbaikan untuk Admin BGTK"
                        />
                        <InputError :message="errors.note ?? undefined" />
                    </FormField>
                    <div>
                        <Button
                            type="button"
                            variant="secondary"
                            :disabled="processing"
                            @click="returnActivity"
                        >
                            <RotateCcw class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Kembalikan ke Admin BGTK
                        </Button>
                    </div>
                </div>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Riwayat Persetujuan" :icon="History" />
                <div v-if="history.length" class="space-y-3">
                    <MessageCard v-for="item in history" :key="item.id">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <StatusPill
                                    :label="
                                        item.action === 'approved'
                                            ? 'Disetujui'
                                            : 'Dikembalikan'
                                    "
                                    :tone="
                                        item.action === 'approved'
                                            ? 'green'
                                            : 'red'
                                    "
                                />
                            </div>
                            <span class="text-small text-ink-muted tabular-nums">
                                {{ item.created_at }}
                            </span>
                        </div>
                        <p class="mt-1.5 text-small text-ink-secondary">
                            {{ item.note || '-' }}
                        </p>
                    </MessageCard>
                </div>
                <p v-else class="text-body text-ink-muted">
                    Belum ada riwayat persetujuan.
                </p>
            </div>
        </Panel>
    </div>
</template>
