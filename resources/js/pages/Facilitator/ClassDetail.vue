<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import type { Component } from 'vue';
import { computed, ref } from 'vue';
import {
    BookOpen,
    ClipboardCheck,
    FileText,
    Layers3,
    ListChecks,
    NotebookPen,
    Printer,
    Send,
    Target,
    Users,
} from '@lucide/vue';
import DummyFillButton from '@/components/DummyFillButton.vue';
import PageHeader from '@/components/PageHeader.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import StatusPill from '@/components/StatusPill.vue';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { confirmAction } from '@/lib/confirm';
import ClassDetailPanel from './ClassDetailPanel.vue';
import GradingQueue from './GradingQueue.vue';
import Materials from './Materials.vue';
import Rtl from './Rtl.vue';
import type { FacilitatorClassDetail } from './types';
import BankSoal from '../Panitia/BankSoal.vue';
import ScoreRecap from '../Panitia/ScoreRecap.vue';
import Learning from '../Panitia/Learning.vue';
import Tasks from '../Panitia/Tasks.vue';

type MenuKey =
    | 'ringkasan'
    | 'kelas'
    | 'materi'
    | 'bank-soal'
    | 'tugas'
    | 'penilaian'
    | 'rekap-nilai'
    | 'rtl';

const props = withDefaults(
    defineProps<
        FacilitatorClassDetail & {
            menu?: MenuKey;
            section?: Record<string, any> | null;
        }
    >(),
    { menu: 'ringkasan', section: null },
);

const page = usePage();
const previewOpen = ref(false);

const currentQuery = () => new URLSearchParams(page.url.split('?')[1]?.split('#')[0] ?? '');

const backHref = computed(() => {
    const dari = currentQuery().get('dari');
    if (dari === 'riwayat') return '/fasilitator/riwayat';
    if (dari === 'kelas') return '/fasilitator/kelas';
    return props.read_only ? '/fasilitator/riwayat' : '/fasilitator/kelas';
});

const baseHref = computed(
    () =>
        `/fasilitator/kelas/${props.activity.id}${props.class_info ? `/${props.class_info.id}` : ''}`,
);

const hrefWith = (params: Record<string, string | number>) => {
    const query = new URLSearchParams();
    Object.entries(params).forEach(([key, value]) => query.set(key, String(value)));
    const dari = currentQuery().get('dari');
    if (dari) query.set('dari', dari);
    return `${baseHref.value}?${query.toString()}`;
};

const menuHref = (menu: MenuKey) => hrefWith({ menu });

const description = computed(() =>
    [
        props.class_info?.name ?? 'Tanpa Kelas',
        `${props.sessions.length} sesi`,
        `${props.sessions.reduce((sum, session) => sum + session.total_jp, 0)} JP`,
    ].join(' · '),
);

const menuItems = computed<
    { key: MenuKey; label: string; icon: Component; badge?: number }[]
>(() => [
    { key: 'ringkasan', label: 'Ringkasan', icon: Layers3 },
    { key: 'kelas', label: 'Kelas & Sesi', icon: Users },
    { key: 'materi', label: 'Materi', icon: BookOpen },
    { key: 'bank-soal', label: 'Bank Soal', icon: ListChecks },
    { key: 'tugas', label: 'Tugas & LK', icon: NotebookPen },
    { key: 'penilaian', label: 'Penilaian', icon: ClipboardCheck, badge: props.pending_count },
    { key: 'rekap-nilai', label: 'Rekap Nilai', icon: FileText },
    { key: 'rtl', label: 'RTL', icon: Target },
]);

const sectionComponents: Partial<Record<MenuKey, Component>> = {
    kelas: Learning,
    materi: Materials,
    'bank-soal': BankSoal,
    tugas: Tasks,
    penilaian: GradingQueue,
    'rekap-nilai': ScoreRecap,
    rtl: Rtl,
};

const activeMenu = computed(() => menuItems.value.find((item) => item.key === props.menu));
const activeSection = computed(() => sectionComponents[props.menu]);
const materiSessionId = computed(() => Number(props.section?.session?.id ?? 0));

const changeMateriSession = (event: Event) => {
    const session = Number((event.target as HTMLSelectElement).value);
    router.get(baseHref.value, { menu: 'materi', session }, { preserveScroll: true });
};

const sendRecap = async () => {
    const confirmed = await confirmAction({
        title: 'Kirim Rekap Nilai Kelas?',
        description: `Rekap nilai untuk ${props.class_info?.name ?? 'kelas ini'} akan diajukan ke Ketua Panitia.`,
        confirmLabel: 'Kirim Rekap',
    });
    if (!confirmed) return;

    router.post(
        `/fasilitator/kegiatan/${props.activity.id}/rekap-nilai/kirim`,
        { activity_class_id: props.class_info?.id ?? null },
        { preserveScroll: true },
    );
};

const pdfHref = computed(() => `${baseHref.value}/ringkasan-pdf`);
</script>

<template>
    <Head :title="activity.title" />
    <div>
        <PageHeader
            :title="activity.title"
            :description="description"
            :icon="Layers3"
            :back-href="backHref"
        >
            <DummyFillButton
                v-if="!read_only && class_info && activeMenu"
                scope="kelas"
                :menu="menu"
                :label="activeMenu.label"
                :url="`${baseHref}/data-dummy`"
            />
            <StatusPill v-if="activity.status" :status="activity.status" />
            <TagChip v-if="read_only" tone="slate">Riwayat</TagChip>
            <StatusPill v-if="recap_submitted_at" label="Rekap diajukan" tone="green" />
            <Button
                type="button"
                variant="secondary"
                size="sm"
                @click="previewOpen = true"
            >
                <Printer class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                Pratinjau PDF
            </Button>
            <Button
                v-if="!read_only && !recap_submitted_at"
                type="button"
                size="sm"
                @click="sendRecap"
            >
                <Send class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                Kirim Rekap Nilai
            </Button>
        </PageHeader>

        <nav
            class="mb-3 flex flex-wrap gap-1 rounded-pill bg-surface-soft p-1"
            aria-label="Menu kelas"
        >
            <Link
                v-for="item in menuItems"
                :key="item.key"
                :href="menuHref(item.key)"
                :aria-current="menu === item.key ? 'page' : undefined"
                :class="[
                    'inline-flex min-h-11 items-center gap-1.5 rounded-pill px-3 text-button font-semibold transition-colors md:min-h-9',
                    menu === item.key
                        ? 'bg-surface text-ink shadow-item'
                        : 'text-ink-secondary hover:text-ink',
                ]"
            >
                <component :is="item.icon" class="size-4" stroke-width="1.75" aria-hidden="true" />
                {{ item.label }}
                <span
                    v-if="item.badge"
                    class="rounded-pill bg-tag-amber-bg px-1.5 text-tag text-tag-amber-text"
                >
                    {{ item.badge }}
                </span>
            </Link>
        </nav>

        <ClassDetailPanel
            v-if="menu === 'ringkasan'"
            :flat="true"
            :activity="activity"
            :class-info="class_info"
            :read_only="read_only"
            :sessions="sessions"
            :participants="participants"
            :evaluations="evaluations"
            :score_rows="score_rows"
            :pending_count="pending_count"
            :graded_count="graded_count"
            :recap_submitted_at="recap_submitted_at"
        />

        <div v-else>
            <label
                v-if="menu === 'materi' && sessions.length > 1"
                class="mb-3 grid gap-1 text-small font-semibold text-ink-secondary sm:max-w-sm"
            >
                Sesi
                <select
                    :value="materiSessionId"
                    class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink outline-none focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35 md:h-10"
                    @change="changeMateriSession"
                >
                    <option v-for="session in sessions" :key="session.id" :value="session.id">
                        {{ session.title }}
                    </option>
                </select>
            </label>

            <component
                :is="activeSection"
                v-if="activeSection && section"
                v-bind="section"
                :embedded="true"
            />
        </div>

        <PdfPreviewModal
            :open="previewOpen"
            :src="pdfHref"
            :download-href="`${pdfHref}?unduh=1`"
            :title="activity.title"
            description="Pratinjau cetak detail kelas dalam format PDF."
            @update:open="(open) => { if (!open) previewOpen = false; }"
        />
    </div>
</template>
