<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import {
    CalendarClock,
    CalendarDays,
    ChartColumn,
    CircleCheck,
    ClipboardList,
    Download,
    Eye,
    Filter,
    GraduationCap,
    MapPin,
    Printer,
    QrCode,
    RotateCcw,
    Search,
    Users,
    UsersRound,
} from '@lucide/vue';
import type { TagTone } from '@/components/TagChip.vue';
import CardHeader from '@/components/CardHeader.vue';
import DetailItem from '@/components/DetailItem.vue';
import EmptyState from '@/components/EmptyState.vue';
import InputIcon from '@/components/InputIcon.vue';
import Modal from '@/components/Modal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import TaskCard from '@/components/TaskCard.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AttendanceRecap from '@/pages/Attendance/Recap.vue';
import GraduationIndex from '@/pages/Graduation/Index.vue';
import { dateKey } from '@/lib/date';

type Summary = {
    id: number;
    code: string | null;
    title: string;
    type: string;
    mode: string;
    location: string;
    level: string;
    region: string;
    gtk_type: string;
    starts_at: string | null;
    ends_at: string | null;
    registration_opens_at: string | null;
    registration_closes_at: string | null;
    quota: number;
    minimum_attendance: number;
    passing_score: number;
    status: string;
    approval_status: string;
    status_category: string;
    status_category_label: string;
    applications: number;
    selected: number;
    attendance_total: number;
    attendance_validated: number;
    incomplete_profiles: number;
    documents: number;
    graduation_decided: number;
    graduation_passed: number;
    avg_final: number | null;
    avg_pre_test: number | null;
    avg_post_test: number | null;
};

type Participant = {
    application_id: number;
    name: string;
    email: string;
    status: string;
    school: string | null;
    region: string | null;
    profile_complete: boolean;
    documents_count: number;
    attendance_pct: number | null;
    final_score: number | null;
    graduation_result: string | null;
};

type ActivityDetail = { activity: Summary; participants: Participant[] };

const props = defineProps<{
    filters: { activity_id: number | null; q?: string; status?: string };
    activities: any[];
    summaries: Summary[];
}>();

const activityId = ref(
    props.filters.activity_id ? String(props.filters.activity_id) : '',
);
const q = ref(props.filters.q ?? '');
const status = ref(props.filters.status ?? '');

watch(
    () => props.filters,
    () => {
        activityId.value = props.filters.activity_id
            ? String(props.filters.activity_id)
            : '';
        q.value = props.filters.q ?? '';
        status.value = props.filters.status ?? '';
    },
    { deep: true },
);

const hasFilter = computed(() =>
    Boolean(activityId.value || q.value.trim() || status.value),
);

const applyFilter = () => {
    const query: Record<string, string> = {};
    if (activityId.value) query.activity_id = activityId.value;
    if (q.value.trim()) query.q = q.value.trim();
    if (status.value) query.status = status.value;

    router.get('/admin-bgtk/monitoring', query, {
        preserveState: true,
        replace: true,
    });
};

const resetFilter = () => {
    activityId.value = '';
    q.value = '';
    status.value = '';
    router.get(
        '/admin-bgtk/monitoring',
        {},
        { preserveState: true, replace: true },
    );
};

const exportUrl = () => {
    const params = new URLSearchParams();
    if (activityId.value) params.set('activity_id', activityId.value);
    const qs = params.toString();

    return `/admin-bgtk/monitoring/export${qs ? `?${qs}` : ''}`;
};

const pdfUrl = (id: number) => `/admin-bgtk/monitoring/activities/${id}/pdf`;

const statusLabel = (value: string): string =>
    (
        {
            draft: 'Draf',
            pending_approval: 'Menunggu Persetujuan',
            approved: 'Disetujui',
            open: 'Dibuka',
            ongoing: 'Berjalan',
            completed: 'Selesai',
            archived: 'Diarsipkan',
            returned: 'Dikembalikan',
        } as Record<string, string>
    )[value] ?? value;

const statusTone = (value: string): TagTone =>
    value === 'pending_approval'
        ? 'amber'
        : ['open', 'ongoing', 'approved', 'completed'].includes(value)
          ? 'green'
          : value === 'draft' || value === 'archived'
            ? 'slate'
            : 'blue';

const categoryTone = (value: string): TagTone =>
    value === 'upcoming'
        ? 'amber'
        : value === 'ongoing'
          ? 'blue'
          : value === 'done'
            ? 'green'
            : 'slate';

const formatDate = (value: string | null): string =>
    dateKey(value) || '-';

const formatAvg = (value: number | null): string =>
    value !== null ? String(value) : '-';

const groups = computed(() => {
    const meta = [
        { key: 'upcoming', label: 'Belum Berjalan', icon: CalendarClock },
        { key: 'ongoing', label: 'Sedang Berjalan', icon: ChartColumn },
        { key: 'done', label: 'Selesai', icon: CircleCheck },
    ];

    return meta
        .map((group) => ({
            ...group,
            items: props.summaries.filter(
                (s) => s.status_category === group.key,
            ),
        }))
        .filter((group) => group.items.length > 0);
});

const detailOpen = ref(false);
const detailLoading = ref(false);
const detailError = ref<string | null>(null);
const detail = ref<ActivityDetail | null>(null);
const activeSummary = ref<Summary | null>(null);
const recapOpen = ref(false);
const recapLoading = ref(false);
const recapError = ref<string | null>(null);
const recap = ref<{
    activity: any;
    classes: any[];
    formulaNote: string;
} | null>(null);
const graduationOpen = ref(false);
const graduationLoading = ref(false);
const graduationError = ref<string | null>(null);
const graduation = ref<any | null>(null);

const modalActivity = computed(
    () => detail.value?.activity ?? activeSummary.value,
);
const modalTitle = computed(
    () => modalActivity.value?.title ?? 'Detail Kegiatan',
);
const modalDescription = computed(() => {
    const activity = modalActivity.value;
    if (!activity) return undefined;

    const status = statusLabel(activity.status);
    const category = activity.status_category_label;

    return `${activity.code ?? '-'} · ${status}${category && category !== status ? ` · ${category}` : ''}`;
});

const openDetail = async (summary: Summary) => {
    activeSummary.value = summary;
    detail.value = null;
    detailError.value = null;
    detailLoading.value = true;
    detailOpen.value = true;

    try {
        const response = await fetch(
            `/admin-bgtk/monitoring/activities/${summary.id}`,
            {
                headers: { Accept: 'application/json' },
            },
        );
        if (!response.ok) throw new Error('request failed');
        detail.value = await response.json();
    } catch {
        detailError.value = 'Gagal memuat detail kegiatan. Coba lagi.';
    } finally {
        detailLoading.value = false;
    }
};

const openRecap = async (summary: Summary) => {
    activeSummary.value = summary;
    recap.value = null;
    recapError.value = null;
    recapLoading.value = true;
    recapOpen.value = true;

    try {
        const response = await fetch(
            `/kegiatan/${summary.id}/presensi/rekap?embedded=1`,
            {
                headers: { Accept: 'application/json' },
            },
        );
        if (!response.ok) throw new Error('request failed');
        recap.value = await response.json();
    } catch {
        recapError.value = 'Gagal memuat rekap presensi. Coba lagi.';
    } finally {
        recapLoading.value = false;
    }
};

const openGraduation = async (summary: Summary) => {
    activeSummary.value = summary;
    graduation.value = null;
    graduationError.value = null;
    graduationLoading.value = true;
    graduationOpen.value = true;

    try {
        const response = await fetch(
            `/kegiatan/${summary.id}/kelulusan?embedded=1`,
            {
                headers: { Accept: 'application/json' },
            },
        );
        if (!response.ok) throw new Error('request failed');
        graduation.value = await response.json();
    } catch {
        graduationError.value = 'Gagal memuat data kelulusan. Coba lagi.';
    } finally {
        graduationLoading.value = false;
    }
};
</script>

<template>
    <Head title="Monitoring Admin BGTK" />
    <div class="monitoring-compact space-y-2">
        <PageHeader
            title="Monitoring Kegiatan"
            :icon="ChartColumn"
            description="Pantau presensi, kelengkapan data/berkas peserta, dan rekap nilai per kegiatan. Hanya baca."
        >
            <a
                :href="exportUrl()"
                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
            >
                <Download
                    class="size-4"
                    stroke-width="1.75"
                    aria-hidden="true"
                />
                Export CSV
            </a>
        </PageHeader>

        <Panel :padded="false">
            <form
                class="card-surface flex flex-wrap items-end gap-2 p-2"
                @submit.prevent="applyFilter"
            >
                <InputIcon :icon="CalendarDays" class="w-auto">
                    <select
                        v-model="activityId"
                        aria-label="Filter kegiatan"
                        class="text-body h-11 rounded-input border border-input-border bg-surface px-3 text-ink"
                    >
                        <option value="">Semua kegiatan</option>
                        <option
                            v-for="a in props.activities"
                            :key="a.id"
                            :value="a.id"
                        >
                            {{ a.title }}
                        </option>
                    </select>
                </InputIcon>
                <InputIcon :icon="ChartColumn" class="w-auto">
                    <select
                        v-model="status"
                        aria-label="Filter tahap kegiatan"
                        class="text-body h-11 rounded-input border border-input-border bg-surface px-3 text-ink"
                    >
                        <option value="">Semua tahap</option>
                        <option value="upcoming">Belum Berjalan</option>
                        <option value="ongoing">Sedang Berjalan</option>
                        <option value="done">Selesai</option>
                    </select>
                </InputIcon>
                <div class="w-full max-w-xs">
                    <Input
                        v-model="q"
                        :icon="Search"
                        aria-label="Cari kegiatan"
                        placeholder="Cari judul atau kode kegiatan..."
                    />
                </div>
                <Button type="submit" variant="secondary" size="sm">
                    <Filter
                        class="size-4"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Filter
                </Button>
                <Button
                    v-if="hasFilter"
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="resetFilter"
                >
                    <RotateCcw
                        class="size-4"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Reset
                </Button>
            </form>
        </Panel>

        <Panel v-if="!props.summaries.length">
            <div class="card-surface">
                <EmptyState
                    bare
                    :icon="CalendarDays"
                    :title="
                        hasFilter
                            ? 'Tidak ada kegiatan sesuai filter'
                            : 'Belum ada kegiatan'
                    "
                    :description="
                        hasFilter
                            ? 'Ubah atau reset filter untuk melihat kegiatan lain.'
                            : 'Data monitoring akan tampil setelah kegiatan dibuat.'
                    "
                />
            </div>
        </Panel>

        <template v-else>
            <Panel>
                <div class="card-surface">
                    <section
                        v-for="group in groups"
                        :key="group.key"
                        class="space-y-2.5"
                    >
                        <CardHeader
                            :title="group.label"
                            :icon="group.icon"
                            :subtitle="`${group.items.length} kegiatan`"
                        />
                        <TaskCard
                            v-for="s in group.items"
                            :key="s.id"
                            :class="`monitoring-card--${s.status_category}`"
                            :title="s.title"
                            :description="`${s.code ?? '-'} · ${s.type} · ${s.mode} · ${s.location}`"
                            :tags="[
                                {
                                    label: statusLabel(s.status),
                                    tone: statusTone(s.status),
                                },
                                {
                                    label: s.status_category_label,
                                    tone: categoryTone(s.status_category),
                                },
                            ]"
                        >
                            <div class="space-y-2">
                                <p class="text-small text-ink-secondary">
                                    Pelaksanaan
                                    <span class="tabular-nums">
                                        {{ formatDate(s.starts_at) }} s.d.
                                        {{ formatDate(s.ends_at) }}
                                    </span>
                                    · Kuota
                                    <span class="tabular-nums">{{
                                        s.quota
                                    }}</span>
                                </p>
                                <dl
                                    class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-5"
                                >
                                    <div
                                        class="rounded-inner bg-surface-soft px-2.5 py-2"
                                    >
                                        <dt class="text-small text-ink-muted">
                                            Pendaftar
                                        </dt>
                                        <dd
                                            class="text-body font-semibold text-ink tabular-nums"
                                        >
                                            {{ s.applications }}
                                            <span
                                                class="text-small font-normal text-ink-secondary"
                                            >
                                                ({{ s.selected }} terpilih)
                                            </span>
                                        </dd>
                                    </div>
                                    <div
                                        class="rounded-inner bg-surface-soft px-2.5 py-2"
                                    >
                                        <dt class="text-small text-ink-muted">
                                            Presensi
                                        </dt>
                                        <dd
                                            class="text-body font-semibold text-ink tabular-nums"
                                        >
                                            {{ s.attendance_validated }}/{{
                                                s.attendance_total
                                            }}
                                            <span
                                                class="text-small font-normal text-ink-secondary"
                                                >valid</span
                                            >
                                        </dd>
                                    </div>
                                    <div
                                        class="rounded-inner bg-surface-soft px-2.5 py-2"
                                    >
                                        <dt class="text-small text-ink-muted">
                                            Data &amp; Berkas
                                        </dt>
                                        <dd
                                            class="text-body font-semibold text-ink tabular-nums"
                                        >
                                            {{ s.incomplete_profiles }} belum
                                            lengkap
                                            <span
                                                class="text-small font-normal text-ink-secondary"
                                            >
                                                · {{ s.documents }} berkas
                                            </span>
                                        </dd>
                                    </div>
                                    <div
                                        class="rounded-inner bg-surface-soft px-2.5 py-2"
                                    >
                                        <dt class="text-small text-ink-muted">
                                            Kelulusan
                                        </dt>
                                        <dd
                                            class="text-body font-semibold text-ink tabular-nums"
                                        >
                                            {{ s.graduation_passed }}/{{
                                                s.graduation_decided
                                            }}
                                            lulus
                                            <span
                                                class="text-small font-normal text-ink-secondary"
                                            >
                                                · rata-rata
                                                {{ formatAvg(s.avg_final) }}
                                            </span>
                                        </dd>
                                    </div>
                                    <div
                                        class="rounded-inner bg-surface-soft px-2.5 py-2"
                                    >
                                        <dt class="text-small text-ink-muted">
                                            Nilai Pre / Post
                                        </dt>
                                        <dd
                                            class="text-body font-semibold text-ink tabular-nums"
                                        >
                                            {{ formatAvg(s.avg_pre_test) }} /
                                            {{ formatAvg(s.avg_post_test) }}
                                        </dd>
                                    </div>
                                </dl>
                            </div>

                            <template #footer>
                                <div
                                    class="ml-auto flex flex-wrap items-center gap-2"
                                >
                                    <Button
                                        type="button"
                                        size="sm"
                                        @click="openDetail(s)"
                                    >
                                        <Eye
                                            class="size-4"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        Detail
                                    </Button>
                                    <a
                                        :href="pdfUrl(s.id)"
                                        target="_blank"
                                        rel="noopener"
                                        :class="
                                            buttonVariants({
                                                variant: 'secondary',
                                                size: 'sm',
                                            })
                                        "
                                    >
                                        <Printer
                                            class="size-4"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        Cetak PDF
                                    </a>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        @click="openRecap(s)"
                                    >
                                        <QrCode
                                            class="size-4"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        Rekap presensi
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        @click="openGraduation(s)"
                                    >
                                        <GraduationCap
                                            class="size-4"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        Kelulusan
                                    </Button>
                                </div>
                            </template>
                        </TaskCard>
                    </section>
                </div>
            </Panel>
        </template>

        <Modal
            :open="detailOpen"
            :title="modalTitle"
            :description="modalDescription"
            class="max-w-5xl"
            @update:open="detailOpen = $event"
        >
            <p v-if="detailLoading" class="text-body text-ink-muted">
                Memuat detail kegiatan...
            </p>
            <p v-else-if="detailError" class="text-body text-danger">
                {{ detailError }}
            </p>
            <div v-else-if="detail" class="space-y-4">
                <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
                    <DetailItem
                        label="Pelaksanaan"
                        :value="`${formatDate(detail.activity.starts_at)} s.d. ${formatDate(detail.activity.ends_at)}`"
                        :icon="CalendarDays"
                    />
                    <DetailItem
                        label="Pendaftaran"
                        :value="`${formatDate(detail.activity.registration_opens_at)} s.d. ${formatDate(detail.activity.registration_closes_at)}`"
                        :icon="CalendarClock"
                    />
                    <DetailItem
                        label="Lokasi"
                        :value="detail.activity.location || '-'"
                        :icon="MapPin"
                    />
                    <DetailItem
                        label="Jenis & Moda"
                        :value="`${detail.activity.type} · ${detail.activity.mode}`"
                        :icon="ClipboardList"
                    />
                    <DetailItem
                        label="Sasaran"
                        :value="`${detail.activity.level} · ${detail.activity.region} · ${detail.activity.gtk_type}`"
                        :icon="UsersRound"
                    />
                    <DetailItem
                        label="Kuota & Min. Kehadiran"
                        :value="`${detail.activity.quota} peserta · ${detail.activity.minimum_attendance}%`"
                        :icon="Users"
                    />
                    <DetailItem
                        label="Nilai Kelulusan"
                        :value="String(detail.activity.passing_score)"
                        :icon="GraduationCap"
                    />
                </dl>

                <div
                    class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5"
                >
                    <div class="rounded-inner bg-surface-soft px-3 py-2">
                        <p class="text-small text-ink-muted">Pendaftar</p>
                        <p
                            class="text-body font-semibold text-ink tabular-nums"
                        >
                            {{ detail.activity.applications }}
                            <span
                                class="text-small font-normal text-ink-secondary"
                            >
                                ({{ detail.activity.selected }} terpilih)
                            </span>
                        </p>
                    </div>
                    <div class="rounded-inner bg-surface-soft px-3 py-2">
                        <p class="text-small text-ink-muted">
                            Presensi tervalidasi
                        </p>
                        <p
                            class="text-body font-semibold text-ink tabular-nums"
                        >
                            {{ detail.activity.attendance_validated }}/{{
                                detail.activity.attendance_total
                            }}
                        </p>
                    </div>
                    <div class="rounded-inner bg-surface-soft px-3 py-2">
                        <p class="text-small text-ink-muted">
                            Data &amp; Berkas
                        </p>
                        <p
                            class="text-body font-semibold text-ink tabular-nums"
                        >
                            {{ detail.activity.incomplete_profiles }} belum
                            lengkap
                            <span
                                class="text-small font-normal text-ink-secondary"
                            >
                                · {{ detail.activity.documents }} berkas
                            </span>
                        </p>
                    </div>
                    <div class="rounded-inner bg-surface-soft px-3 py-2">
                        <p class="text-small text-ink-muted">Kelulusan</p>
                        <p
                            class="text-body font-semibold text-ink tabular-nums"
                        >
                            {{ detail.activity.graduation_passed }}/{{
                                detail.activity.graduation_decided
                            }}
                            lulus
                            <span
                                class="text-small font-normal text-ink-secondary"
                            >
                                · rata-rata
                                {{ formatAvg(detail.activity.avg_final) }}
                            </span>
                        </p>
                    </div>
                    <div class="rounded-inner bg-surface-soft px-3 py-2">
                        <p class="text-small text-ink-muted">
                            Nilai Pre / Post
                        </p>
                        <p
                            class="text-body font-semibold text-ink tabular-nums"
                        >
                            {{ formatAvg(detail.activity.avg_pre_test) }} /
                            {{ formatAvg(detail.activity.avg_post_test) }}
                        </p>
                    </div>
                </div>

                <section>
                    <h3 class="text-card-title mb-2 text-ink">
                        Daftar Peserta ({{ detail.participants.length }})
                    </h3>
                    <div
                        v-if="detail.participants.length"
                        class="max-h-[45vh] overflow-auto rounded-inner border border-border"
                    >
                        <table
                            class="text-small w-full min-w-[820px] text-left"
                        >
                            <thead
                                class="sticky top-0 bg-surface-soft text-ink-secondary"
                            >
                                <tr>
                                    <th class="px-3 py-2">No</th>
                                    <th class="px-3 py-2">Peserta</th>
                                    <th class="px-3 py-2">Sekolah / Wilayah</th>
                                    <th class="px-3 py-2">Status</th>
                                    <th class="px-3 py-2">Data</th>
                                    <th class="px-3 py-2">Berkas</th>
                                    <th class="px-3 py-2">Kehadiran</th>
                                    <th class="px-3 py-2">Nilai Akhir</th>
                                    <th class="px-3 py-2">Kelulusan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, index) in detail.participants"
                                    :key="row.application_id"
                                    class="border-t border-border align-top"
                                >
                                    <td
                                        class="px-3 py-2 text-ink-secondary tabular-nums"
                                    >
                                        {{ index + 1 }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <p class="font-semibold text-ink">
                                            {{ row.name }}
                                        </p>
                                        <p class="text-ink-muted">
                                            {{ row.email }}
                                        </p>
                                    </td>
                                    <td class="px-3 py-2 text-ink-secondary">
                                        <p>{{ row.school || '-' }}</p>
                                        <p class="text-ink-muted">
                                            {{ row.region || '-' }}
                                        </p>
                                    </td>
                                    <td class="px-3 py-2">
                                        <StatusPill :status="row.status" />
                                    </td>
                                    <td class="px-3 py-2">
                                        <StatusPill
                                            :label="
                                                row.profile_complete
                                                    ? 'Lengkap'
                                                    : 'Belum lengkap'
                                            "
                                            :tone="
                                                row.profile_complete
                                                    ? 'green'
                                                    : 'amber'
                                            "
                                        />
                                    </td>
                                    <td class="px-3 py-2 tabular-nums">
                                        {{ row.documents_count }}
                                    </td>
                                    <td class="px-3 py-2 tabular-nums">
                                        {{
                                            row.attendance_pct !== null
                                                ? `${row.attendance_pct}%`
                                                : '-'
                                        }}
                                    </td>
                                    <td class="px-3 py-2 tabular-nums">
                                        {{
                                            row.final_score !== null
                                                ? row.final_score
                                                : '-'
                                        }}
                                    </td>
                                    <td class="px-3 py-2">
                                        <StatusPill
                                            v-if="row.graduation_result"
                                            :status="row.graduation_result"
                                        />
                                        <span v-else>-</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="text-body text-ink-muted">
                        Belum ada peserta terdaftar.
                    </p>
                </section>
            </div>

            <template #footer>
                <a
                    v-if="activeSummary"
                    :href="pdfUrl(activeSummary.id)"
                    target="_blank"
                    rel="noopener"
                    :class="
                        buttonVariants({ variant: 'secondary', size: 'sm' })
                    "
                >
                    <Printer
                        class="size-4"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Cetak PDF
                </a>
                <Button type="button" size="sm" @click="detailOpen = false"
                    >Tutup</Button
                >
            </template>
        </Modal>

        <Modal
            :open="recapOpen"
            title="Rekap Presensi"
            :description="activeSummary?.title"
            class="max-w-5xl"
            @update:open="recapOpen = $event"
        >
            <p v-if="recapLoading" class="text-body text-ink-muted">
                Memuat rekap presensi...
            </p>
            <p v-else-if="recapError" class="text-body text-danger">
                {{ recapError }}
            </p>
            <AttendanceRecap
                v-else-if="recap"
                v-bind="recap"
                :embedded="true"
            />
            <template #footer>
                <Button type="button" size="sm" @click="recapOpen = false"
                    >Tutup</Button
                >
            </template>
        </Modal>

        <Modal
            :open="graduationOpen"
            title="Penetapan Kelulusan"
            :description="activeSummary?.title"
            class="max-w-6xl"
            @update:open="graduationOpen = $event"
        >
            <p v-if="graduationLoading" class="text-body text-ink-muted">
                Memuat data kelulusan...
            </p>
            <p v-else-if="graduationError" class="text-body text-danger">
                {{ graduationError }}
            </p>
            <GraduationIndex
                v-else-if="graduation"
                v-bind="graduation"
                :embedded="true"
            />
            <template #footer>
                <Button type="button" size="sm" @click="graduationOpen = false"
                    >Tutup</Button
                >
            </template>
        </Modal>
    </div>
</template>

<style scoped>
:deep(button:focus-visible),
:deep(a:focus-visible),
:deep(select:focus-visible),
:deep(input:focus-visible) {
    outline: 2px solid var(--ds-primary-dark);
    outline-offset: 2px;
}

:deep(button:active),
:deep(a:active) {
    transform: translateY(1px);
}

:deep(button:disabled),
:deep(a[aria-disabled='true']) {
    cursor: not-allowed;
    opacity: 0.6;
}

.monitoring-card--upcoming,
.monitoring-card--ongoing,
.monitoring-card--done {
    gap: 4px;
    padding: 8px;
    position: relative;
    isolation: isolate;
    border-width: 2px;
}

.monitoring-card--upcoming {
    border-color: color-mix(in srgb, var(--ds-warning) 42%, var(--ds-border));
    box-shadow:
        0 0 0 1px color-mix(in srgb, var(--ds-warning) 8%, transparent),
        0 0 12px color-mix(in srgb, var(--ds-warning) 14%, transparent);
}

.monitoring-card--ongoing {
    border-color: color-mix(in srgb, var(--ds-primary) 42%, var(--ds-border));
    box-shadow:
        0 0 0 1px color-mix(in srgb, var(--ds-primary) 8%, transparent),
        0 0 12px color-mix(in srgb, var(--ds-primary) 14%, transparent);
}

.monitoring-card--done {
    border-color: color-mix(in srgb, var(--ds-success) 42%, var(--ds-border));
    box-shadow:
        0 0 0 1px color-mix(in srgb, var(--ds-success) 8%, transparent),
        0 0 12px color-mix(in srgb, var(--ds-success) 14%, transparent);
}

:deep(.monitoring-compact .panel) {
    padding: 8px;
}

:deep(.monitoring-compact .card-surface) {
    padding: 8px;
}
</style>
