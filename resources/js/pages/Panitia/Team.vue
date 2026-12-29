<script setup lang="ts">
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Panel from '@/components/Panel.vue';
import { panitiaPositionLabels } from '@/config/role-menu';

defineProps<{
    activity: { id: number; title: string };
    committees: {
        id: string;
        name: string;
        email: string;
        position: string;
        nomor_st: string | null;
        tgl_st: string | null;
        file_st_url: string | null;
    }[];
    sessions: {
        id: number;
        title: string;
        starts_at: string;
        ends_at: string;
        facilitators: { id: string; name: string; email: string }[];
    }[];
    proposedFacilitators: { id?: string; name?: string; email?: string }[];
}>();
</script>

<template>
    <div class="grid gap-4">
        <Panel>
            <section class="card-surface">
                <CardHeader title="Tim panitia" />
                <EmptyState
                    v-if="committees.length === 0"
                    title="Belum ada panitia"
                    description="Susunan tim akan tampil setelah penugasan kegiatan disimpan."
                />
                <ul v-else class="divide-y divide-border">
                    <li
                        v-for="member in committees"
                        :key="member.id"
                        class="flex flex-wrap justify-between gap-2 py-3"
                    >
                        <div class="min-w-0">
                            <p class="font-semibold text-ink">
                                {{ member.name }}
                            </p>
                            <p class="text-small text-ink-secondary">
                                {{ member.email }}
                            </p>
                        </div>
                        <div class="text-small text-ink-secondary">
                            <p>
                                {{
                                    panitiaPositionLabels[member.position] ??
                                    member.position
                                }}
                            </p>
                            <p v-if="member.nomor_st">{{ member.nomor_st }}</p>
                        </div>
                    </li>
                </ul>
            </section>
        </Panel>
        <Panel>
            <section class="card-surface">
                <CardHeader title="Narasumber per sesi" />
                <EmptyState
                    v-if="sessions.length === 0"
                    title="Belum ada sesi"
                    description="Narasumber akan tampil setelah jadwal sesi dibuat."
                />
                <ul v-else class="divide-y divide-border">
                    <li
                        v-for="session in sessions"
                        :key="session.id"
                        class="py-3"
                    >
                        <p class="font-semibold text-ink">
                            {{ session.title }}
                        </p>
                        <p
                            v-if="session.facilitators.length"
                            class="text-small mt-1 text-ink-secondary"
                        >
                            {{
                                session.facilitators
                                    .map((person) => person.name)
                                    .join(', ')
                            }}
                        </p>
                        <p v-else class="text-small mt-1 text-ink-muted">
                            Belum ada narasumber ditugaskan.
                        </p>
                    </li>
                </ul>
                <div
                    v-if="proposedFacilitators.length"
                    class="mt-3 border-t border-border pt-3"
                >
                    <p class="text-small font-semibold text-ink">
                        Usulan narasumber
                    </p>
                    <p class="text-small mt-1 text-ink-secondary">
                        {{
                            proposedFacilitators
                                .map(
                                    (person) =>
                                        person.name ??
                                        person.email ??
                                        person.id,
                                )
                                .join(', ')
                        }}
                    </p>
                </div>
            </section>
        </Panel>
    </div>
</template>
