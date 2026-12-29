<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    CalendarDays,
    ChevronRight,
    CircleCheck,
    FileText,
    ListChecks,
    MapPin,
    Paperclip,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import DetailItem from '@/components/DetailItem.vue';
import EmptyState from '@/components/EmptyState.vue';
import Panel from '@/components/Panel.vue';
import { buttonVariants } from '@/components/ui/button';
import { panitiaPositionLabels } from '@/config/role-menu';
import { formatDate, formatDateTime } from '@/lib/date';

const props = defineProps<{
    activity: {
        id: number;
        title: string;
        status: string;
        mode: string | null;
        location: string | null;
        starts_at: string | null;
        ends_at: string | null;
        quota: number;
    };
    assignment: {
        position: string;
        nomor_st: string | null;
        tgl_st: string | null;
        file_st_url: string | null;
    } | null;
    tasks: { label: string; count: number; menu: string; section: string }[];
    committees: { id: string; name: string; position: string }[];
    sessions: {
        id: number;
        title: string;
        starts_at: string;
        facilitators: { id: string; name: string }[];
    }[];
    embedded?: boolean;
}>();

const openTasks = computed(() => props.tasks.filter((task) => task.count > 0));
const schedule = computed(() =>
    [props.activity.starts_at, props.activity.ends_at]
        .filter((value): value is string => Boolean(value))
        .map((value) => formatDate(value))
        .join(' sampai '),
);
</script>

<template>
    <div class="grid gap-3 lg:grid-cols-2">
        <Panel>
            <section class="card-surface">
                <CardHeader
                    title="Tugas menunggu Anda"
                    subtitle="Dihitung langsung dari data kegiatan ini."
                    :icon="ListChecks"
                />
                <EmptyState
                    v-if="!openTasks.length"
                    bare
                    title="Tidak ada tugas tertunda"
                    description="Semua verifikasi, presensi, dan sertifikat sudah beres."
                    :icon="CircleCheck"
                />
                <ul v-else class="divide-y divide-border">
                    <li v-for="task in openTasks" :key="task.label">
                        <Link
                            :href="`/panitia/kegiatan/${activity.id}?menu=${task.menu}&bagian=${task.section}`"
                            class="text-body flex min-h-11 items-center gap-3 py-2 text-ink hover:text-primary"
                        >
                            <span class="min-w-0 flex-1">{{ task.label }}</span>
                            <span class="font-semibold tabular-nums">{{
                                task.count
                            }}</span>
                            <ChevronRight
                                class="size-4 shrink-0"
                                stroke-width="1.75"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                </ul>
            </section>
        </Panel>

        <Panel>
            <section class="card-surface">
                <CardHeader title="Informasi kegiatan" :icon="CalendarDays" />
                <dl class="grid gap-3 sm:grid-cols-2">
                    <DetailItem
                        label="Pelaksanaan"
                        :value="schedule || 'Belum ditetapkan'"
                        :icon="CalendarDays"
                    />
                    <DetailItem
                        label="Lokasi"
                        :value="
                            [activity.location, activity.mode]
                                .filter(Boolean)
                                .join(' · ') || 'Belum ditetapkan'
                        "
                        :icon="MapPin"
                    />
                    <DetailItem
                        label="Kuota"
                        :value="`${activity.quota} peserta`"
                        :icon="Users"
                    />
                    <DetailItem label="Surat tugas Anda" :icon="FileText">
                        {{ assignment?.nomor_st ?? 'Belum dicatat' }}
                        <span
                            v-if="assignment?.tgl_st"
                            class="text-small block text-ink-secondary"
                            >{{ formatDate(assignment.tgl_st) }}</span
                        >
                    </DetailItem>
                </dl>
                <a
                    v-if="assignment?.file_st_url"
                    :href="assignment.file_st_url"
                    target="_blank"
                    rel="noopener"
                    :class="[
                        buttonVariants({ variant: 'secondary', size: 'sm' }),
                        'mt-4',
                    ]"
                >
                    <Paperclip
                        class="size-4"
                        stroke-width="1.75"
                        aria-hidden="true"
                    />
                    Unduh surat tugas
                </a>
            </section>
        </Panel>

        <Panel>
            <section class="card-surface">
                <CardHeader title="Tim panitia" :icon="Users" />
                <ul class="divide-y divide-border">
                    <li
                        v-for="member in committees"
                        :key="`${member.id}-${member.position}`"
                        class="text-body flex justify-between gap-3 py-2.5"
                    >
                        <span class="min-w-0 text-ink">{{ member.name }}</span>
                        <span class="shrink-0 text-ink-secondary">{{
                            panitiaPositionLabels[member.position] ??
                            member.position
                        }}</span>
                    </li>
                </ul>
            </section>
        </Panel>

        <Panel>
            <section class="card-surface">
                <CardHeader title="Jadwal sesi" :icon="CalendarDays" />
                <EmptyState
                    v-if="!sessions.length"
                    bare
                    title="Belum ada sesi"
                    description="Buat kelas dan jadwal sesi di tab Operasional Kelas."
                    :icon="CalendarDays"
                />
                <ul v-else class="divide-y divide-border">
                    <li
                        v-for="session in sessions"
                        :key="session.id"
                        class="py-2.5"
                    >
                        <p class="text-body font-semibold text-ink">
                            {{ session.title }}
                        </p>
                        <p class="text-small text-ink-secondary">
                            {{ formatDateTime(session.starts_at) }} ·
                            {{
                                session.facilitators
                                    .map((person) => person.name)
                                    .join(', ') ||
                                'Fasilitator belum ditugaskan'
                            }}
                        </p>
                    </li>
                </ul>
            </section>
        </Panel>
    </div>
</template>
