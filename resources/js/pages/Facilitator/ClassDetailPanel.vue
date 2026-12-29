<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import {
    BookOpen,
    CalendarClock,
    ChartColumn,
    ClipboardCheck,
    Download,
    FileText,
    Info,
    Send,
    UserRound,
    Users,
} from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import { confirmAction } from '@/lib/confirm';
import { formatDate, formatDateTime } from '@/lib/date';
import type { FacilitatorClassDetail } from './types';

type TabKey = 'sesi' | 'peserta' | 'penilaian' | 'rekap';

type Props = Omit<FacilitatorClassDetail, 'class_info'> & {
    classInfo: FacilitatorClassDetail['class_info'];
    flat?: boolean;
};

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'recap-sent'): void;
}>();

const activeTab = ref<TabKey>('sesi');
const sendingRecap = ref(false);

const tabs = computed<
    { key: TabKey; label: string; icon: Component; count: number | null }[]
>(() => [
    { key: 'sesi', label: 'Sesi & Materi', icon: BookOpen, count: props.sessions.length },
    { key: 'peserta', label: 'Peserta', icon: Users, count: props.participants.length },
    {
        key: 'penilaian',
        label: 'Penilaian',
        icon: ClipboardCheck,
        count: props.read_only ? props.evaluations.length : props.pending_count,
    },
    {
        key: 'rekap',
        label: 'Rekap Nilai',
        icon: ChartColumn,
        count: props.read_only ? (props.score_rows?.length ?? 0) : null,
    },
]);

const materialTypeLabels: Record<string, string> = {
    materi: 'Materi',
    bahan_tayang: 'Bahan Tayang',
};

const formatSize = (bytes?: number | null): string => {
    if (!bytes) return '-';
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${Math.round((bytes / 1024 / 1024) * 10) / 10} MB`;
};

const sendRecap = async () => {
    if (sendingRecap.value) return;
    const confirmed = await confirmAction({
        title: 'Kirim Rekap Nilai Kelas?',
        description: `Rekap nilai untuk ${props.classInfo?.name ?? 'kelas ini'} akan diajukan ke Ketua Panitia.`,
        confirmLabel: 'Kirim Rekap',
    });
    if (!confirmed) return;

    sendingRecap.value = true;
    router.post(
        `/fasilitator/kegiatan/${props.activity.id}/rekap-nilai/kirim`,
        { activity_class_id: props.classInfo?.id ?? null },
        {
            preserveScroll: true,
            onFinish: () => {
                sendingRecap.value = false;
                emit('recap-sent');
            },
        },
    );
};
</script>

<template>
    <div>
        <p
            v-if="read_only"
            class="mb-3 flex items-start gap-2 rounded-input bg-surface-soft px-3 py-2 text-small text-ink-secondary"
        >
            <Info class="mt-0.5 size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
            Kegiatan sudah selesai. Riwayat sesi, materi, peserta, penilaian, dan rekap nilai ditampilkan tanpa aksi perubahan.
        </p>

        <div
            v-if="!flat"
            class="mb-3 flex flex-wrap gap-1 rounded-pill bg-surface-soft p-1"
            role="tablist"
            aria-label="Bagian detail kelas"
        >
            <button
                v-for="tab in tabs"
                :id="`tab-${tab.key}`"
                :key="tab.key"
                type="button"
                role="tab"
                :aria-selected="activeTab === tab.key"
                :aria-controls="`panel-${tab.key}`"
                :class="[
                    'inline-flex min-h-11 items-center gap-1.5 rounded-pill px-3 text-button font-semibold transition-colors md:min-h-9',
                    activeTab === tab.key
                        ? 'bg-surface text-ink shadow-item'
                        : 'text-ink-secondary hover:text-ink',
                ]"
                @click="activeTab = tab.key"
            >
                <component :is="tab.icon" class="size-4" stroke-width="1.75" aria-hidden="true" />
                {{ tab.label }}
                <span v-if="tab.count !== null" class="text-small font-normal text-ink-muted">
                    ({{ tab.count }})
                </span>
            </button>
        </div>

        <Panel
            v-if="activeTab === 'sesi' || flat"
            id="panel-sesi"
            :role="flat ? undefined : 'tabpanel'"
            :aria-labelledby="flat ? undefined : 'tab-sesi'"
        >
            <div class="card-surface">
                <CardHeader
                    title="Sesi & Materi Pembelajaran"
                    :subtitle="`Periode ${formatDate(activity.starts_at)} sampai ${formatDate(activity.ends_at)}`"
                    :icon="BookOpen"
                />
                <EmptyState
                    v-if="!sessions.length"
                    bare
                    title="Belum ada sesi"
                    description="Sesi akan tampil setelah panitia menugaskan Anda."
                    :icon="BookOpen"
                />
                <div v-else class="space-y-3">
                    <article
                        v-for="session in sessions"
                        :key="session.id"
                        class="item-surface p-4"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-ink">{{ session.title }}</p>
                                <p class="mt-1 flex items-center gap-1.5 text-small text-ink-secondary">
                                    <CalendarClock class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                    {{ formatDateTime(session.starts_at) }} sampai {{ formatDateTime(session.ends_at) }}
                                </p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <TagChip tone="blue">{{ session.total_jp }} JP</TagChip>
                                    <TagChip tone="slate">{{ session.materials_count }} materi</TagChip>
                                </div>
                            </div>
                            <Link
                                v-if="!read_only && !flat"
                                :href="`/fasilitator/sesi/${session.id}/materi`"
                                :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                            >
                                <BookOpen class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                Materi
                            </Link>
                        </div>

                        <div v-if="read_only" class="mt-3 border-t border-border pt-3">
                            <p v-if="!(session.materials ?? []).length" class="text-small text-ink-muted">
                                Tidak ada berkas materi pada sesi ini.
                            </p>
                            <ul v-else class="space-y-2">
                                <li
                                    v-for="material in session.materials"
                                    :key="material.id"
                                    class="flex flex-wrap items-center justify-between gap-2 rounded-inner bg-surface-soft px-3 py-2"
                                >
                                    <div class="min-w-0">
                                        <p class="flex items-center gap-1.5 text-body font-semibold text-ink">
                                            <FileText class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                            <span>{{ material.title }}</span>
                                        </p>
                                        <p class="mt-0.5 text-small text-ink-muted">
                                            {{ materialTypeLabels[material.material_type] ?? material.material_type }}, {{ formatSize(material.size) }}, {{ formatDateTime(material.created_at) }}
                                        </p>
                                        <p v-if="material.description" class="mt-1 text-small text-ink-secondary">
                                            {{ material.description }}
                                        </p>
                                    </div>
                                    <a
                                        :href="`/fasilitator/sesi/${session.id}/materi/${material.id}`"
                                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                                    >
                                        <Download class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                                        Unduh
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </article>
                </div>
            </div>
        </Panel>

        <Panel
            v-else-if="activeTab === 'peserta' || flat"
            id="panel-peserta"
            :role="flat ? undefined : 'tabpanel'"
            :aria-labelledby="flat ? undefined : 'tab-peserta'"
        >
            <div class="card-surface">
                <CardHeader
                    title="Daftar Peserta"
                    subtitle="Kehadiran dihitung dari presensi tervalidasi."
                    :icon="Users"
                />
                <EmptyState
                    v-if="!participants.length"
                    bare
                    title="Belum ada peserta"
                    description="Peserta akan tampil di sini setelah ditempatkan panitia."
                    :icon="Users"
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="participant in participants"
                        :key="participant.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 font-semibold text-ink">
                                <UserRound class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ participant.name }}
                            </span>
                            <StatusPill v-if="participant.status" :status="participant.status" />
                            <StatusPill
                                v-if="participant.attendance_status"
                                :status="participant.attendance_status"
                            />
                        </div>
                        <span class="text-small text-ink-secondary">
                            Kehadiran {{ Math.round(participant.attendance_pct ?? 0) }}%
                        </span>
                    </div>
                </div>
            </div>
        </Panel>

        <Panel
            v-else-if="activeTab === 'penilaian' && !flat"
            id="panel-penilaian"
            role="tabpanel"
            aria-labelledby="tab-penilaian"
        >
            <div class="card-surface">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <CardHeader
                        :title="read_only ? 'Riwayat Penilaian' : 'Antrean Penilaian'"
                        subtitle="Kiriman tes, tugas, dan esai peserta kelas ini."
                        :icon="ClipboardCheck"
                    />
                    <Link
                        v-if="!read_only"
                        :href="`/fasilitator/kegiatan/${activity.id}/penilaian`"
                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                    >
                        <ClipboardCheck class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Buka Antrean Penilaian
                    </Link>
                </div>
                <div class="mb-3 mt-3 flex flex-wrap gap-2">
                    <TagChip tone="amber">{{ pending_count }} menunggu dinilai</TagChip>
                    <TagChip tone="slate">{{ graded_count }} sudah dinilai</TagChip>
                </div>
                <EmptyState
                    v-if="!evaluations.length"
                    bare
                    title="Belum ada kiriman"
                    description="Kiriman peserta akan muncul setelah mereka mengumpulkan."
                    :icon="ClipboardCheck"
                />
                <div v-else class="space-y-2">
                    <div
                        v-for="evaluation in evaluations"
                        :key="evaluation.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-2 p-3"
                    >
                        <div class="min-w-0">
                            <p class="font-semibold text-ink">
                                {{ evaluation.participant_name }} · {{ evaluation.title }}
                            </p>
                            <p class="mt-0.5 text-small text-ink-muted">
                                Dikumpulkan {{ formatDateTime(evaluation.submitted_at) }}
                                <span v-if="read_only && evaluation.graded_at">
                                    · Dinilai {{ formatDateTime(evaluation.graded_at) }}
                                </span>
                            </p>
                            <p v-if="read_only && evaluation.feedback" class="mt-1 text-small text-ink-secondary">
                                Catatan: {{ evaluation.feedback }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <TagChip v-if="evaluation.score !== null" tone="blue">
                                Nilai {{ evaluation.score }}
                            </TagChip>
                            <StatusPill :status="evaluation.status" />
                        </div>
                    </div>
                </div>
            </div>
        </Panel>

        <Panel
            v-else-if="activeTab === 'rekap' && !flat"
            id="panel-rekap"
            role="tabpanel"
            aria-labelledby="tab-rekap"
        >
            <div class="card-surface">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <CardHeader
                        title="Rekap Nilai"
                        :subtitle="read_only ? 'Ringkasan nilai akhir peserta kelas ini.' : 'Nilai akhir peserta dan pengajuan rekap ke Ketua Panitia.'"
                        :icon="ChartColumn"
                    />
                    <Link
                        v-if="!read_only"
                        :href="`/fasilitator/kegiatan/${activity.id}/rekap-nilai`"
                        :class="buttonVariants({ variant: 'secondary', size: 'sm' })"
                    >
                        <ChartColumn class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Buka Rekap Nilai
                    </Link>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3">
                    <div>
                        <p v-if="recap_submitted_at" class="flex flex-wrap items-center gap-2 text-small text-ink-secondary">
                            <StatusPill label="Rekap diajukan" tone="green" />
                            Diajukan {{ formatDateTime(recap_submitted_at) }}
                        </p>
                        <p v-else class="text-small text-ink-muted">
                            {{ read_only ? 'Rekap nilai belum diajukan.' : 'Rekap nilai belum diajukan ke Ketua Panitia.' }}
                        </p>
                    </div>
                    <Button
                        v-if="!read_only && !recap_submitted_at"
                        type="button"
                        size="sm"
                        :disabled="sendingRecap"
                        @click="sendRecap"
                    >
                        <Send class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        Kirim Rekap Nilai
                    </Button>
                </div>

                <div v-if="read_only" class="mt-4">
                    <EmptyState
                        v-if="!(score_rows ?? []).length"
                        bare
                        title="Belum ada peserta"
                        description="Data rekap nilai peserta tidak tersedia untuk kelas ini."
                        :icon="ChartColumn"
                    />
                    <div v-else class="overflow-x-auto rounded-inner border border-border">
                        <table class="w-full min-w-[680px] border-collapse text-left">
                            <thead>
                                <tr class="border-b border-border text-table-head text-ink-secondary">
                                    <th class="px-3 py-3" scope="col">Peserta</th>
                                    <th class="px-3 py-3" scope="col">Status</th>
                                    <th class="px-3 py-3 text-right" scope="col">Kehadiran</th>
                                    <th class="px-3 py-3 text-right" scope="col">Pre-Test</th>
                                    <th class="px-3 py-3 text-right" scope="col">Post-Test</th>
                                    <th class="px-3 py-3 text-right" scope="col">Tugas</th>
                                    <th class="px-3 py-3 text-right" scope="col">Nilai Akhir</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in score_rows"
                                    :key="row.user_id"
                                    class="border-b border-border transition-colors last:border-b-0 hover:bg-surface-soft"
                                >
                                    <td class="px-3 py-3 text-table-cell font-semibold text-ink">
                                        {{ row.name }}
                                    </td>
                                    <td class="px-3 py-3">
                                        <StatusPill v-if="row.status" :status="row.status" />
                                        <span v-else class="text-small text-ink-muted">-</span>
                                    </td>
                                    <td
                                        class="px-3 py-3 text-right text-table-cell tabular-nums"
                                        :class="
                                            activity.minimum_attendance &&
                                            row.attendance_pct < activity.minimum_attendance
                                                ? 'text-danger'
                                                : 'text-ink'
                                        "
                                    >
                                        {{ Math.round(row.attendance_pct) }}%
                                    </td>
                                    <td class="px-3 py-3 text-right text-table-cell tabular-nums text-ink">
                                        {{ row.pretest ?? '-' }}
                                    </td>
                                    <td class="px-3 py-3 text-right text-table-cell tabular-nums text-ink">
                                        {{ row.posttest ?? '-' }}
                                    </td>
                                    <td class="px-3 py-3 text-right text-table-cell tabular-nums text-ink">
                                        {{ row.task_average ?? '-' }}
                                    </td>
                                    <td class="px-3 py-3 text-right">
                                        <StatusPill
                                            :label="row.final_score === null ? 'Belum' : String(row.final_score)"
                                            :tone="
                                                row.final_score === null
                                                    ? 'slate'
                                                    : activity.passing_score &&
                                                        row.final_score >= activity.passing_score
                                                      ? 'green'
                                                      : 'amber'
                                            "
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </Panel>
    </div>
</template>
