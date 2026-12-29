<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, BookOpen, CalendarClock, CalendarDays, CalendarRange, ChartColumn, CircleCheck, ClipboardList, FileText, Hash, History, Landmark, Mail, MapPin, Paperclip, Pencil, Percent, Send, Target, Trash2, UserRound, Users, UsersRound, WalletCards } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import DetailItem from '@/components/DetailItem.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { alertAction, confirmAction } from '@/lib/confirm';
import { dateKey, dateTimeKey } from '@/lib/date';

type Target = { level: string; region: string; gtk_type: string };
type Requirement = { name: string; required: boolean; notes: string };
type Committee = {
    user_id: string;
    name: string;
    email: string;
    position: string;
    nomor_st?: string | null;
    tgl_st?: string | null;
    file_st_url?: string | null;
};
type ActivityDetail = {
    id: number;
    code: string | null;
    title: string;
    description: string;
    type: string;
    mode: string;
    location: string;
    work_team: string | null;
    level: string;
    region: string;
    gtk_type: string;
    fiscal_year: number | null;
    mak_code: string | null;
    sinde_reference: string | null;
    registration_mode: string;
    starts_at: string | null;
    ends_at: string | null;
    rtl_due_date: string | null;
    registration_opens_at: string | null;
    registration_closes_at: string | null;
    claim_opens_at: string | null;
    claim_closes_at: string | null;
    quota: number;
    minimum_attendance: number;
    passing_score: number;
    status: string;
    approval_status: string;
    budget_validated_at: string | null;
    return_reason: string | null;
    submitted_at: string | null;
    approved_at: string | null;
    returned_at: string | null;
    creator: { name: string; email: string } | null;
    targets: Target[];
    requirements: Requirement[];
    committee: Committee[];
};
type HistoryRow = {
    id: number;
    action: string;
    note: string | null;
    acted_as_plh: boolean;
    actor_name: string;
    created_at: string | null;
};

const props = defineProps<{
    activity: ActivityDetail;
    history: HistoryRow[];
    counts: {
        applications: number;
        selected: number;
        sessions: number;
    };
    can: {
        update: boolean;
        delete: boolean;
        submit: boolean;
    };
}>();

const page = usePage();
const errors = computed(
    () => page.props.errors as Record<string, string | undefined>,
);
const submitErrors = computed(() =>
    Object.values(errors.value).filter(Boolean) as string[],
);

const positions: Record<string, string> = {
    pj: 'PJ',
    ketua: 'Ketua',
    anggota: 'Anggota',
    keuangan: 'Keuangan',
};

const registrationModes: Record<string, string> = {
    public: 'Publik',
    invitation: 'Undangan',
    both: 'Publik & Undangan',
};

const historyLabels: Record<string, string> = {
    submitted: 'Diajukan',
    approved: 'Disetujui',
    returned: 'Dikembalikan',
};

const historyOpen = ref(false);

const formatDate = (value: string | null): string => {
    if (!value) return '-';

    return dateKey(value);
};

const formatDateTime = (value: string | null): string => {
    if (!value) return '-';

    return dateTimeKey(value);
};

const positionLabel = (value: string): string => positions[value] ?? value;

const scheduleRange = computed(() => {
    const start = formatDate(props.activity.registration_opens_at);
    const end = formatDate(props.activity.registration_closes_at);

    return `${start} s.d. ${end}`;
});

const periodRange = computed(() => {
    const start = formatDate(props.activity.starts_at);
    const end = formatDate(props.activity.ends_at);

    return `${start} s.d. ${end}`;
});

const claimRange = computed(() => {
    if (!props.activity.claim_opens_at && !props.activity.claim_closes_at) {
        return '-';
    }

    return `${formatDateTime(props.activity.claim_opens_at)} s.d. ${formatDateTime(props.activity.claim_closes_at)}`;
});

const facts = computed(() => [
    {
        label: 'Pelaksanaan',
        value: periodRange.value,
        icon: CalendarDays,
    },
    {
        label: 'Pendaftaran',
        value: scheduleRange.value,
        icon: CalendarClock,
    },
    {
        label: 'Lokasi',
        value: props.activity.location || '-',
        icon: MapPin,
    },
    {
        label: 'Kuota',
        value: `${props.activity.quota} peserta`,
        icon: Users,
    },
    {
        label: 'Minimum Kehadiran',
        value: `${props.activity.minimum_attendance}%`,
        icon: Percent,
    },
    {
        label: 'Nilai Kelulusan',
        value: String(props.activity.passing_score),
        icon: ChartColumn,
    },
    {
        label: 'Batas Tindak Lanjut (RTL)',
        value: formatDate(props.activity.rtl_due_date),
        icon: Target,
    },
    {
        label: 'Mode Pendaftaran',
        value: registrationModes[props.activity.registration_mode] ?? props.activity.registration_mode,
        icon: CircleCheck,
    },
    {
        label: 'Pendaftar / Terpilih',
        value: `${props.counts.applications} / ${props.counts.selected}`,
        icon: Users,
    },
    {
        label: 'Sesi Pembelajaran',
        value: `${props.counts.sessions} sesi`,
        icon: BookOpen,
    },
    {
        label: 'Jendela Klaim',
        value: claimRange.value,
        icon: WalletCards,
    },
    {
        label: 'Dibuat Oleh',
        value: props.activity.creator
            ? `${props.activity.creator.name} (${props.activity.creator.email})`
            : '-',
        icon: UserRound,
    },
]);

const adminFacts = computed(() => [
    { label: 'Kode Kegiatan', value: props.activity.code || '-', icon: Hash },
    { label: 'Tahun Anggaran', value: props.activity.fiscal_year ? String(props.activity.fiscal_year) : '-', icon: CalendarRange },
    { label: 'Kode MAK', value: props.activity.mak_code || '-', icon: Landmark },
    { label: 'Referensi SINDE', value: props.activity.sinde_reference || '-', icon: FileText },
    { label: 'Tim Kerja', value: props.activity.work_team || '-', icon: UsersRound },
]);

const submit = async () => {
    if (!props.activity.budget_validated_at) {
        await alertAction('Validasi keuangan wajib dilakukan sebelum kegiatan dapat diajukan ke Kasubbag.', 'Pengajuan belum dapat dilakukan');
        return;
    }
    router.post(
        `/admin-bgtk/activities/${props.activity.id}/submit`,
        {},
        {
            preserveScroll: true,
            onError: () => window.scrollTo({ top: 0, behavior: 'smooth' }),
        },
    );
};

const destroy = async () => {
    if (
        !(await confirmAction({
            title: 'Hapus draf kegiatan?',
            description: `Draf kegiatan "${props.activity.title}" akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    ) {
        return;
    }
    router.delete(`/admin-bgtk/activities/${props.activity.id}`);
};
</script>

<template>
    <Head :title="activity.title" />
    <div class="space-y-3">
        <PageHeader
            :title="activity.title"
            :icon="CalendarDays"
            :description="`${activity.code ?? 'Tanpa kode'} · ${activity.type} · ${activity.mode}`"
        >
            <Link
                href="/admin-bgtk/activities"
                class="inline-flex min-h-11 items-center gap-2 rounded-pill border border-border bg-surface px-4 text-body font-semibold text-ink transition hover:bg-surface-soft"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" />
                Daftar Kegiatan
            </Link>
            <Button
                type="button"
                variant="secondary"
                @click="historyOpen = true"
            >
                <History class="size-4" stroke-width="1.75" aria-hidden="true" />
                Riwayat Persetujuan
            </Button>
            <Link
                v-if="can.update"
                :href="`/admin-bgtk/activities/${activity.id}/edit`"
                class="inline-flex min-h-11 items-center gap-2 rounded-pill border border-border bg-surface px-4 text-body font-semibold text-ink transition hover:bg-surface-soft"
            >
                <Pencil class="size-4" stroke-width="1.75" />
                Ubah
            </Link>
            <Button v-if="can.submit" type="button" @click="submit">
                <Send class="size-4" stroke-width="1.75" />
                Ajukan ke Kasubbag
            </Button>
            <Button v-if="can.delete" type="button" variant="destructive" @click="destroy">
                <Trash2 class="size-4" stroke-width="1.75" />
                Hapus
            </Button>
        </PageHeader>

        <div
            v-if="submitErrors.length"
            class="text-body rounded-input border border-danger/30 bg-tag-red-bg px-4 py-3 text-danger"
            role="alert"
        >
            <ul class="list-disc space-y-1 pl-5">
                <li v-for="(message, index) in submitErrors" :key="index">
                    {{ message }}
                </li>
            </ul>
        </div>

        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Ringkasan Kegiatan"
                    :icon="ClipboardList"
                    :subtitle="`${activity.level} · ${activity.region} · ${activity.gtk_type}`"
                >
                    <template #actions>
                        <StatusPill :status="activity.status" />
                        <StatusPill :status="activity.approval_status" />
                    </template>
                </CardHeader>

                <p v-if="activity.description" class="text-body text-ink-secondary">
                    {{ activity.description }}
                </p>

                <div
                    v-if="activity.return_reason"
                    class="mt-3 rounded-input border border-danger/30 bg-tag-red-bg px-4 py-3 text-body text-danger"
                >
                    Catatan pengembalian: {{ activity.return_reason }}
                </div>

                <dl class="mt-4 grid gap-x-6 gap-y-3 border-t border-border pt-4 sm:grid-cols-2 lg:grid-cols-3">
                    <DetailItem
                        v-for="fact in facts"
                        :key="fact.label"
                        :label="fact.label"
                        :value="fact.value"
                        :icon="fact.icon"
                        class="min-w-0"
                    />
                </dl>

                <dl class="mt-4 grid gap-x-6 gap-y-3 border-t border-border pt-4 sm:grid-cols-2 lg:grid-cols-4">
                    <DetailItem
                        v-for="fact in adminFacts"
                        :key="fact.label"
                        :label="fact.label"
                        :value="fact.value"
                        :icon="fact.icon"
                        class="min-w-0"
                    />
                </dl>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <section>
                    <h2 class="flex items-center gap-2 text-card-title text-ink">
                        <Users class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        Sasaran Peserta
                    </h2>
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full text-left text-small">
                            <thead>
                                <tr class="border-b border-border text-ink-secondary">
                                    <th class="py-2 pr-4">Jenjang</th>
                                    <th class="py-2 pr-4">Wilayah</th>
                                    <th class="py-2">Jenis GTK</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(target, index) in activity.targets"
                                    :key="`${target.level}-${target.region}-${index}`"
                                    class="border-b border-border last:border-0"
                                >
                                    <td class="py-2 pr-4 font-semibold text-ink">{{ target.level }}</td>
                                    <td class="py-2 pr-4 text-ink-secondary">{{ target.region }}</td>
                                    <td class="py-2 text-ink-secondary">{{ target.gtk_type }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="mt-4 border-t border-border pt-4">
                    <h2 class="flex items-center gap-2 text-card-title text-ink">
                        <Paperclip class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        Syarat &amp; Berkas
                    </h2>
                    <ul v-if="activity.requirements.length" class="mt-2 space-y-2">
                        <li
                            v-for="requirement in activity.requirements"
                            :key="requirement.name"
                            class="flex flex-wrap items-start justify-between gap-2 rounded-inner border border-border bg-surface px-3 py-2"
                        >
                            <div class="min-w-0">
                                <p class="flex items-center gap-1.5 text-body font-semibold text-ink">
                                    <Paperclip class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    {{ requirement.name }}
                                </p>
                                <p v-if="requirement.notes" class="text-small text-ink-secondary">
                                    {{ requirement.notes }}
                                </p>
                            </div>
                            <StatusPill
                                :label="requirement.required ? 'Wajib' : 'Opsional'"
                                :tone="requirement.required ? 'green' : 'slate'"
                            />
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-body text-ink-muted">Belum ada syarat/berkas.</p>
                </section>

                <section class="mt-4 border-t border-border pt-4">
                    <h2 class="flex items-center gap-2 text-card-title text-ink">
                        <UsersRound class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        Panitia Pelaksana
                    </h2>
                    <div v-if="activity.committee.length" class="mt-2 overflow-x-auto">
                        <table class="w-full text-left text-small">
                            <thead>
                                <tr class="border-b border-border text-ink-secondary">
                                    <th class="py-2 pr-4">Nama</th>
                                    <th class="py-2 pr-4">Email</th>
                                    <th class="py-2 pr-4">Posisi</th>
                                    <th class="py-2 pr-4">No. ST</th>
                                    <th class="py-2">Berkas ST</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="member in activity.committee"
                                    :key="`${member.user_id}-${member.position}`"
                                    class="border-b border-border last:border-0"
                                >
                                    <td class="py-2 pr-4 font-semibold text-ink">{{ member.name }}</td>
                                    <td class="py-2 pr-4 text-ink-secondary">
                                        <span class="inline-flex items-center gap-1.5">
                                            <Mail class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                            {{ member.email }}
                                        </span>
                                    </td>
                                    <td class="py-2 pr-4">
                                        <StatusPill
                                            :label="positionLabel(member.position)"
                                            :tone="member.position === 'keuangan' ? 'teal' : 'blue'"
                                        />
                                    </td>
                                    <td class="py-2 pr-4 text-ink-secondary">
                                        {{ member.nomor_st || '-' }}
                                        <span v-if="member.tgl_st" class="block text-small text-ink-muted">{{ member.tgl_st }}</span>
                                    </td>
                                    <td class="py-2">
                                        <a
                                            v-if="member.file_st_url"
                                            :href="member.file_st_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="inline-flex items-center gap-1 text-primary underline-offset-2 hover:underline"
                                        >
                                            <Paperclip class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                            Buka
                                        </a>
                                        <span v-else class="text-ink-muted">-</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="mt-2 text-body text-ink-muted">Panitia belum ditambahkan.</p>
                </section>
            </div>
        </Panel>

        <Modal
            :open="historyOpen"
            title="Riwayat Persetujuan"
            description="Jejak pengajuan, persetujuan, dan pengembalian kegiatan ini."
            @update:open="historyOpen = $event"
        >
            <ul v-if="history.length" class="space-y-2">
                <li
                    v-for="row in history"
                    :key="row.id"
                    class="rounded-inner border border-border bg-surface px-3 py-2 text-small"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-semibold text-ink">
                            {{ historyLabels[row.action] ?? row.action }}
                        </span>
                        <span class="text-ink-muted">{{ formatDateTime(row.created_at) }}</span>
                    </div>
                    <p class="mt-1 text-ink-secondary">
                        Oleh {{ row.actor_name }}
                    </p>
                    <p v-if="row.note" class="mt-1 text-ink">{{ row.note }}</p>
                </li>
            </ul>
            <p v-else class="text-body text-ink-muted">
                Belum ada riwayat persetujuan.
            </p>
            <template #footer>
                <Button type="button" size="sm" @click="historyOpen = false">
                    Tutup
                </Button>
            </template>
        </Modal>
    </div>
</template>
