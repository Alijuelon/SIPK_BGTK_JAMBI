<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ChartColumn,
    ClipboardCheck,
    FileText,
    GraduationCap,
    Layers3,
    Mail,
    Settings2,
    Target,
    Users,
    WalletCards,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { formatDate } from '@/lib/date';
import AttendanceRecap from '../Attendance/Recap.vue';
import FinanceIndex from '../Finance/Index.vue';
import GraduationIndex from '../Graduation/Index.vue';
import OfficialDocumentsIndex from '../OfficialDocuments/Index.vue';
import ParticipantsIndex from '../Participants/Index.vue';
import Team from './Team.vue';
import ActivitySettings from './ActivitySettings.vue';
import Learning from './Learning.vue';
import Operations from './Operations.vue';
import RtlCompliance from './RtlCompliance.vue';
import ScoreRecap from './ScoreRecap.vue';

type MenuKey =
    | 'pengaturan'
    | 'tim'
    | 'pembelajaran'
    | 'presensi'
    | 'rekap-nilai'
    | 'rtl'
    | 'operasional'
    | 'surat'
    | 'kelulusan'
    | 'laporan-akhir'
    | 'peserta'
    | 'keuangan';

const props = defineProps<{
    activity: {
        id: number;
        title: string;
        status: string;
        starts_at: string | null;
        ends_at: string | null;
    };
    position: string;
    positionLabel: string;
    backHref: string;
    menu: MenuKey;
    menus: { key: MenuKey; label: string }[];
    section: Record<string, any> | null;
}>();

const sectionComponents: Partial<Record<MenuKey, Component>> = {
    pengaturan: ActivitySettings,
    tim: Team,
    pembelajaran: Learning,
    presensi: AttendanceRecap,
    'rekap-nilai': ScoreRecap,
    rtl: RtlCompliance,
    operasional: Operations,
    surat: OfficialDocumentsIndex,
    kelulusan: GraduationIndex,
    'laporan-akhir': GraduationIndex,
    peserta: ParticipantsIndex,
    keuangan: FinanceIndex,
};

const menuIcons: Record<MenuKey, Component> = {
    pengaturan: Settings2,
    tim: Users,
    pembelajaran: Layers3,
    presensi: ClipboardCheck,
    'rekap-nilai': ChartColumn,
    rtl: Target,
    operasional: FileText,
    surat: Mail,
    kelulusan: GraduationCap,
    'laporan-akhir': FileText,
    peserta: Users,
    keuangan: WalletCards,
};

const activeSection = computed(() => sectionComponents[props.menu]);
const menuHref = (menu: MenuKey) => `/panitia/kegiatan/${props.activity.id}?menu=${menu}`;
const description = computed(() =>
    [
        props.positionLabel,
        props.activity.starts_at ? formatDate(props.activity.starts_at) : null,
        props.activity.ends_at ? formatDate(props.activity.ends_at) : null,
    ]
        .filter(Boolean)
        .join(' · '),
);
</script>

<template>
    <Head :title="activity.title" />
    <div>
        <header class="mb-3">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <Link
                    :href="backHref"
                    class="btn-icon shrink-0"
                    aria-label="Kembali ke daftar kegiatan"
                >
                    <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                </Link>
                <div class="min-w-0">
                    <h1 class="truncate text-page-title text-ink">{{ activity.title }}</h1>
                    <p class="truncate text-small text-ink-secondary">{{ description }}</p>
                </div>
                <StatusPill :status="activity.status" class="sm:ml-auto" />
            </div>

            <Panel class="mb-0 mt-3" :padded="false">
                <nav class="flex gap-1 overflow-x-auto p-2" aria-label="Menu kegiatan">
                    <Link
                        v-for="item in menus"
                        :key="item.key"
                        :href="menuHref(item.key)"
                        :aria-current="menu === item.key ? 'page' : undefined"
                        :class="[
                            'inline-flex min-h-11 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-pill px-3 text-button font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary active:scale-[0.98] md:min-h-9',
                            menu === item.key
                                ? 'bg-primary text-primary-foreground shadow-item'
                                : 'text-ink-secondary hover:bg-surface-soft hover:text-ink',
                        ]"
                    >
                        <component :is="menuIcons[item.key]" class="size-4" stroke-width="1.75" aria-hidden="true" />
                        {{ item.label }}
                    </Link>
                </nav>
            </Panel>
        </header>

        <component
            :is="activeSection"
            v-if="activeSection && section"
            v-bind="section"
            :embedded="true"
        />
    </div>
</template>
