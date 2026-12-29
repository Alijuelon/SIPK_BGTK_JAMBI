<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { ArrowLeft, Download, NotebookPen, Upload } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import TaskCard from '@/components/TaskCard.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{ session: any; tasks: any[]; backHref: string }>();
const files = ref<Record<number, File>>({});

const submit = (evaluationId: number) => {
    const file = files.value[evaluationId];
    if (!file) return;
    const d = new FormData();
    d.append('file', file);
    router.post(`/sesi/${props.session.id}/tugas/${evaluationId}`, d);
};
</script>

<template>
    <Head title="Tugas Saya" />
    <div class="space-y-3">
        <PageHeader title="Tugas Saya" :description="session.title" :icon="NotebookPen">
            <Link
                :href="backHref"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-4 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-10"
            >
                <ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />
                Kembali
            </Link>
        </PageHeader>

        <EmptyState
            v-if="!tasks.length"
            title="Belum ada tugas"
            description="Tugas yang diberikan fasilitator akan tampil di sini."
            :icon="NotebookPen"
        />

        <Panel v-else><div class="card-surface space-y-3">
            <h2 class="sr-only">Daftar tugas</h2>
            <TaskCard
                v-for="t in tasks"
                :key="t.task_id"
                :title="t.title"
                :description="t.instructions"
                :time-left="`Tenggat: ${t.due_at || '-'}`"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <StatusPill :status="t.status || 'belum ada alokasi'" />
                </div>

                <template v-if="t.id" #footer>
                    <div class="w-full space-y-3">
                        <input
                            type="file"
                            aria-label="Berkas tugas"
                            class="block h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 py-2 text-body text-ink file:mr-2 file:rounded-button file:border-0 file:bg-surface-soft file:px-3 file:py-1 file:text-small file:font-semibold file:text-primary"
                            @change="files[t.id] = ($event.target as HTMLInputElement).files?.[0] as File"
                        />
                        <div class="flex flex-wrap gap-2">
                            <Button type="button" size="sm" @click="submit(t.id)">
                                <Upload class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Unggah tugas
                            </Button>
                            <a
                                v-if="t.submitted_at"
                                :href="`/sesi/${session.id}/tugas/${t.id}/unduh`"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-button border border-border bg-surface px-3 text-small font-semibold text-primary transition hover:bg-surface-soft md:min-h-9"
                            >
                                <Download class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Unduh Berkas
                            </a>
                        </div>
                    </div>
                </template>
            </TaskCard>
        </div></Panel>
    </div>
</template>
