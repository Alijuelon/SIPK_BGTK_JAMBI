<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Archive, BadgeCheck, FileCheck2, FolderArchive, X } from '@lucide/vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/date';

type Bundle = {
    id: number;
    activity_id: number;
    document_number: string;
    archive_number: string | null;
    classification_code: string | null;
    verification_status: string | null;
    verification_note: string | null;
    verified_at: string | null;
    archived_at: string | null;
    checksum: string | null;
    activity_code: string | null;
    activity_title: string;
    activity_status: string;
    created_by_name: string | null;
    verified_by_name: string | null;
};

const props = defineProps<{
    bundles: Bundle[];
    canVerify: boolean;
}>();

const verify = (id: number, status: 'verified' | 'revision') => {
    let note = '';
    if (status === 'revision') {
        note = window.prompt('Catatan perbaikan bundel arsip:') ?? '';
        if (!note.trim()) return;
    }
    router.post(
        `/arsip/${id}/verifikasi`,
        { verification_status: status, verification_note: note || null },
        { preserveScroll: true },
    );
};
void props;
</script>

<template>
    <Head title="Arsip" />
    <div class="dashboard-compact">
        <PageHeader
            title="Arsip Kegiatan"
            description="Bundel arsip kegiatan, kode klasifikasi, dan status verifikasi."
            :icon="Archive"
        />

        <Panel>
            <div class="card-surface">
                <CardHeader
                    title="Bundel Arsip"
                    subtitle="Bundel dibuat otomatis saat kegiatan diarsipkan."
                    :icon="FolderArchive"
                />
                <EmptyState
                    v-if="!bundles.length"
                    bare
                    :icon="FileCheck2"
                    title="Belum ada bundel arsip"
                    description="Bundel arsip kegiatan yang telah diarsipkan akan tampil di sini."
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="b in bundles"
                        :key="b.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p class="flex items-center gap-1.5 font-semibold text-ink">
                                <Archive class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ b.archive_number ?? b.document_number }}
                            </p>
                            <div class="mt-1 flex flex-wrap items-center gap-2 text-small text-ink-muted">
                                <span>{{ b.activity_code }} · {{ b.activity_title }}</span>
                                <span v-if="b.classification_code">Klasifikasi: {{ b.classification_code }}</span>
                                <StatusPill :status="b.verification_status ?? 'pending'" />
                                <span v-if="b.archived_at">Diarsipkan {{ formatDateTime(b.archived_at) }}</span>
                                <span v-if="b.verified_by_name">Diverifikasi {{ b.verified_by_name }}</span>
                            </div>
                            <p v-if="b.verification_note" class="mt-1 text-small text-tag-amber-text">
                                Catatan: {{ b.verification_note }}
                            </p>
                        </div>
                        <div v-if="props.canVerify" class="flex flex-wrap gap-2">
                            <Button
                                v-if="b.verification_status !== 'verified'"
                                type="button"
                                size="sm"
                                @click="verify(b.id, 'verified')"
                            >
                                <BadgeCheck class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Verifikasi
                            </Button>
                            <Button
                                v-if="b.verification_status !== 'revision'"
                                type="button"
                                size="sm"
                                variant="secondary"
                                @click="verify(b.id, 'revision')"
                            >
                                <X class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Minta Perbaikan
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </Panel>
    </div>
</template>
