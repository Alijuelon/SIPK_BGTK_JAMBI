<script setup lang="ts">
import { CalendarDays, ClipboardList, Users } from '@lucide/vue';
import Panel from '@/components/Panel.vue';
import Operations, {
    type AttendeeRow,
    type DocumentRow,
    type LogisticRow,
    type MinuteRow,
    type RabItem,
    type SessionOption,
} from './Operations.vue';

defineProps<{
    activity: {
        id: number;
        title: string;
        status: string;
        approval_status: string;
        starts_at: string | null;
        ends_at: string | null;
        registration_opens_at: string | null;
        registration_closes_at: string | null;
        quota: number;
        targets: { level?: string; region?: string; gtk_type?: string }[] | null;
        requirements: { name?: string; required?: boolean; notes?: string }[] | null;
    };
    documents: DocumentRow[];
    logistics: LogisticRow[];
    rabItems: RabItem[];
    rabTotal: number;
    minutes: MinuteRow[];
    sessions: SessionOption[];
    attendees: AttendeeRow[];
    staffOptions: { id: string; name: string }[];
    canManage: boolean;
    canReview: boolean;
    canSignMinute: boolean;
    canManageSpj: boolean;
    canViewLetters: boolean;
    embedded?: boolean;
}>();

const date = (value: string | null) => value ? new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', { dateStyle: 'long' }) : 'Belum ditetapkan';
</script>

<template>
    <div class="grid gap-3">
        <Panel>
            <h2 class="text-section-title text-ink">Rencana kegiatan</h2>
            <dl class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <dt class="flex items-center gap-2 text-small text-ink-secondary"><CalendarDays class="size-4" aria-hidden="true" />Jadwal</dt>
                    <dd class="mt-1 text-body text-ink">{{ date(activity.starts_at) }} sampai {{ date(activity.ends_at) }}</dd>
                </div>
                <div>
                    <dt class="flex items-center gap-2 text-small text-ink-secondary"><Users class="size-4" aria-hidden="true" />Kuota</dt>
                    <dd class="mt-1 text-body text-ink">{{ activity.quota }} peserta</dd>
                </div>
                <div>
                    <dt class="flex items-center gap-2 text-small text-ink-secondary"><ClipboardList class="size-4" aria-hidden="true" />Pendaftaran</dt>
                    <dd class="mt-1 text-body text-ink">{{ date(activity.registration_opens_at) }} sampai {{ date(activity.registration_closes_at) }}</dd>
                </div>
            </dl>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <section>
                    <h3 class="text-label font-semibold text-ink">Sasaran</h3>
                    <p v-if="!activity.targets?.length" class="mt-1 text-small text-ink-secondary">Sasaran belum dicatat.</p>
                    <ul v-else class="mt-1 list-inside list-disc text-small text-ink-secondary">
                        <li v-for="(target, index) in activity.targets" :key="index">{{ [target.level, target.region, target.gtk_type].filter(Boolean).join(' · ') }}</li>
                    </ul>
                </section>
                <section>
                    <h3 class="text-label font-semibold text-ink">Persyaratan</h3>
                    <p v-if="!activity.requirements?.length" class="mt-1 text-small text-ink-secondary">Persyaratan belum dicatat.</p>
                    <ul v-else class="mt-1 list-inside list-disc text-small text-ink-secondary">
                        <li v-for="(item, index) in activity.requirements" :key="index">{{ item.name }}{{ item.required ? ' (wajib)' : '' }}</li>
                    </ul>
                </section>
            </div>
        </Panel>
        <Operations v-bind="$props" />
    </div>
</template>
