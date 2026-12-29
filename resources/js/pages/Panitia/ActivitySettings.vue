<script setup lang="ts">
import { CalendarDays, ClipboardList, Users } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import Panel from '@/components/Panel.vue';
import { formatDate } from '@/lib/date';
import Operations, {
    type AttendeeRow,
    type DocumentRow,
    type LogisticRow,
    type MinuteRow,
    type OperationsPart,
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
        targets:
            | { level?: string; region?: string; gtk_type?: string }[]
            | null;
        requirements:
            | { name?: string; required?: boolean; notes?: string }[]
            | null;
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
    canManageRab: boolean;
    canViewRab: boolean;
    canManageRecords: boolean;
    manageableCategories: string[];
    reviewableCategories: string[];
    parts?: OperationsPart[];
    embedded?: boolean;
}>();

const period = (start: string | null, end: string | null) =>
    start && end
        ? `${formatDate(start)} sampai ${formatDate(end)}`
        : 'Belum ditetapkan';
</script>

<template>
    <div class="grid gap-3">
        <Panel>
            <section class="card-surface">
                <CardHeader title="Rencana kegiatan" :icon="ClipboardList" />
                <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <dt
                            class="text-small flex items-center gap-2 text-ink-secondary"
                        >
                            <CalendarDays
                                class="size-4"
                                aria-hidden="true"
                            />Jadwal
                        </dt>
                        <dd class="text-body mt-1 text-ink">
                            {{ period(activity.starts_at, activity.ends_at) }}
                        </dd>
                    </div>
                    <div>
                        <dt
                            class="text-small flex items-center gap-2 text-ink-secondary"
                        >
                            <Users class="size-4" aria-hidden="true" />Kuota
                        </dt>
                        <dd class="text-body mt-1 text-ink">
                            {{ activity.quota }} peserta
                        </dd>
                    </div>
                    <div>
                        <dt
                            class="text-small flex items-center gap-2 text-ink-secondary"
                        >
                            <ClipboardList
                                class="size-4"
                                aria-hidden="true"
                            />Pendaftaran
                        </dt>
                        <dd class="text-body mt-1 text-ink">
                            {{
                                period(
                                    activity.registration_opens_at,
                                    activity.registration_closes_at,
                                )
                            }}
                        </dd>
                    </div>
                </dl>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <section>
                        <h3 class="text-label font-semibold text-ink">
                            Sasaran
                        </h3>
                        <p
                            v-if="!activity.targets?.length"
                            class="text-small mt-1 text-ink-secondary"
                        >
                            Sasaran belum dicatat.
                        </p>
                        <ul
                            v-else
                            class="text-small mt-1 list-inside list-disc text-ink-secondary"
                        >
                            <li
                                v-for="(target, index) in activity.targets"
                                :key="index"
                            >
                                {{
                                    [
                                        target.level,
                                        target.region,
                                        target.gtk_type,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                            </li>
                        </ul>
                    </section>
                    <section>
                        <h3 class="text-label font-semibold text-ink">
                            Persyaratan
                        </h3>
                        <p
                            v-if="!activity.requirements?.length"
                            class="text-small mt-1 text-ink-secondary"
                        >
                            Persyaratan belum dicatat.
                        </p>
                        <ul
                            v-else
                            class="text-small mt-1 list-inside list-disc text-ink-secondary"
                        >
                            <li
                                v-for="(item, index) in activity.requirements"
                                :key="index"
                            >
                                {{ item.name
                                }}{{ item.required ? ' (wajib)' : '' }}
                            </li>
                        </ul>
                    </section>
                </div>
            </section>
        </Panel>
        <Operations v-bind="$props" />
    </div>
</template>
