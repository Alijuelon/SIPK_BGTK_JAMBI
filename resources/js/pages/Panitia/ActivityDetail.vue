<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BadgeCheck,
    Banknote,
    ChartColumn,
    ClipboardCheck,
    FileSpreadsheet,
    FlaskConical,
    GraduationCap,
    Info,
    Layers3,
    Settings2,
    Users,
    WalletCards,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, nextTick, ref, watch } from 'vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip, { type TagTone } from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { alertAction, confirmAction } from '@/lib/confirm';
import { formatDate } from '@/lib/date';
import AttendanceRecap from '../Attendance/Recap.vue';
import FinanceIndex from '../Finance/Index.vue';
import Nominative from '../Finance/Nominative.vue';
import GraduationIndex from '../Graduation/Index.vue';
import OfficialDocumentsIndex from '../OfficialDocuments/Index.vue';
import ParticipantsIndex from '../Participants/Index.vue';
import Team from './Team.vue';
import ActivitySettings from './ActivitySettings.vue';
import Learning from './Learning.vue';
import MemberInfo from './MemberInfo.vue';
import MonitoringSummary from './MonitoringSummary.vue';
import Operations from './Operations.vue';
import ScoreRecap from './ScoreRecap.vue';

type SectionKey =
    | 'ringkasan'
    | 'info'
    | 'rencana'
    | 'tim'
    | 'pembelajaran'
    | 'presensi'
    | 'rekap-nilai'
    | 'operasional'
    | 'dokumen-rencana'
    | 'dokumen-spj'
    | 'surat'
    | 'kelulusan'
    | 'laporan-akhir'
    | 'peserta'
    | 'keuangan'
    | 'rab'
    | 'verifikasi-spj'
    | 'nominatif'
    | 'pencairan';

type WorkspaceMenu = {
    key: string;
    label: string;
    sections: { key: SectionKey; label: string }[];
};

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
    menu: string;
    menus: WorkspaceMenu[];
    sectionKey: SectionKey;
    canFillDummy?: boolean;
    section: Record<string, any> | null;
}>();

const sectionComponents: Record<SectionKey, Component> = {
    ringkasan: MonitoringSummary,
    info: MemberInfo,
    rencana: ActivitySettings,
    tim: Team,
    pembelajaran: Learning,
    presensi: AttendanceRecap,
    'rekap-nilai': ScoreRecap,
    operasional: Operations,
    'dokumen-rencana': Operations,
    'dokumen-spj': Operations,
    surat: OfficialDocumentsIndex,
    kelulusan: GraduationIndex,
    'laporan-akhir': GraduationIndex,
    peserta: ParticipantsIndex,
    keuangan: FinanceIndex,
    rab: FinanceIndex,
    'verifikasi-spj': FinanceIndex,
    nominatif: Nominative,
    pencairan: Nominative,
};

const menuIcons: Record<string, Component> = {
    'persetujuan-awal': ClipboardCheck,
    monitoring: ChartColumn,
    pengesahan: BadgeCheck,
    pengaturan: Settings2,
    peserta: Users,
    'monitoring-kelas': Layers3,
    info: Info,
    'operasional-kelas': Layers3,
    nilai: GraduationCap,
    rab: WalletCards,
    'verifikasi-spj': ClipboardCheck,
    nominatif: FileSpreadsheet,
    pencairan: Banknote,
};

const roleTone: Record<string, TagTone> = {
    pj: 'rose',
    ketua: 'blue',
    keuangan: 'teal',
    anggota: 'amber',
};

const activeSection = computed(() => sectionComponents[props.sectionKey]);
const activeMenu = computed(() =>
    props.menus.find((item) => item.key === props.menu),
);
const menuHref = (menu: string, section?: string) =>
    `/panitia/kegiatan/${props.activity.id}?menu=${menu}${section ? `&bagian=${section}` : ''}`;
const dummyBusy = ref(false);
const fillDummy = async () => {
    const ok = await confirmAction({
        title: `Isi data dummy ${props.positionLabel}?`,
        description:
            'Bagian yang masih kosong di semua menu peran Anda akan diisi data contoh. Data yang sudah ada tidak ditimpa.',
        confirmLabel: 'Isi data',
    });

    if (!ok) return;

    dummyBusy.value = true;
    router.post(
        `/panitia/kegiatan/${props.activity.id}/data-dummy`,
        {},
        {
            preserveScroll: true,
            onError: (errors) =>
                void alertAction(
                    Object.values(errors).join('\n'),
                    'Data dummy belum dapat diisi',
                ),
            onFinish: () => (dummyBusy.value = false),
        },
    );
};
const tabsRoot = ref<HTMLElement | null>(null);

// Di layar sempit, baris tab dapat digeser: pastikan tab aktif selalu terlihat.
watch(
    () => [props.menu, props.sectionKey],
    async () => {
        await nextTick();
        tabsRoot.value
            ?.querySelectorAll<HTMLElement>('[aria-current="page"]')
            .forEach((tab) => {
                const row = tab.parentElement;

                if (row) {
                    row.scrollLeft =
                        tab.offsetLeft -
                        row.offsetLeft -
                        (row.clientWidth - tab.offsetWidth) / 2;
                }
            });
    },
    { immediate: true, flush: 'post' },
);
const description = computed(() =>
    [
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
        <header ref="tabsRoot" class="mb-3">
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
                <div class="flex flex-wrap items-center gap-2 sm:ml-auto">
                    <Button
                        v-if="canFillDummy"
                        type="button"
                        size="sm"
                        variant="secondary"
                        :disabled="dummyBusy"
                        @click="fillDummy"
                    >
                        <FlaskConical class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                        {{ dummyBusy ? 'Mengisi data...' : 'Isi Data Dummy' }}
                    </Button>
                    <TagChip :tone="roleTone[position] ?? 'slate'">
                        Peran Anda: {{ positionLabel }}
                    </TagChip>
                    <StatusPill :status="activity.status" />
                </div>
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
                <nav
                    v-if="activeMenu && activeMenu.sections.length > 1"
                    class="flex gap-4 overflow-x-auto border-t border-border px-4"
                    :aria-label="`Bagian ${activeMenu.label}`"
                >
                    <Link
                        v-for="item in activeMenu.sections"
                        :key="item.key"
                        :href="menuHref(menu, item.key)"
                        :aria-current="sectionKey === item.key ? 'page' : undefined"
                        :class="[
                            'inline-flex min-h-11 shrink-0 items-center whitespace-nowrap border-b-2 text-small font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                            sectionKey === item.key
                                ? 'border-primary text-primary'
                                : 'border-transparent text-ink-secondary hover:text-ink',
                        ]"
                    >
                        {{ item.label }}
                    </Link>
                </nav>
            </Panel>
        </header>

        <component
            :is="activeSection"
            v-if="activeSection && section"
            :key="sectionKey"
            v-bind="section"
            :embedded="true"
        />
    </div>
</template>
