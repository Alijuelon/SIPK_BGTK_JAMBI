<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Download, Layers3, Printer } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import Modal from '@/components/Modal.vue';
import PdfPreviewModal from '@/components/PdfPreviewModal.vue';
import { Button, buttonVariants } from '@/components/ui/button';
import ClassDetailPanel from './ClassDetailPanel.vue';
import type { FacilitatorClassDetail } from './types';

const props = defineProps<{
    open: boolean;
    activityId: number | null;
    classId?: number | null;
    title?: string;
    description?: string;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const detail = ref<FacilitatorClassDetail | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const previewOpen = ref(false);

const baseHref = computed(() =>
    props.activityId
        ? `/fasilitator/kelas/${props.activityId}${props.classId ? `/${props.classId}` : ''}`
        : null,
);
const pdfHref = computed(() =>
    baseHref.value ? `${baseHref.value}/ringkasan-pdf` : null,
);

const load = async () => {
    if (!baseHref.value) return;
    loading.value = true;
    error.value = null;
    try {
        const res = await fetch(baseHref.value, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) throw new Error('Detail kelas tidak dapat dimuat.');
        detail.value = (await res.json()) as FacilitatorClassDetail;
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Detail kelas tidak dapat dimuat.';
    } finally {
        loading.value = false;
    }
};

watch(
    () => [props.open, baseHref.value] as const,
    ([open]) => {
        if (!open) {
            previewOpen.value = false;
            return;
        }
        detail.value = null;
        void load();
    },
    { immediate: true },
);
</script>

<template>
    <Modal
        :open="props.open"
        :title="props.title ?? 'Detail Kelas'"
        :description="props.description"
        class="max-w-5xl"
        @update:open="emit('update:open', $event)"
    >
        <div v-if="loading" class="space-y-2" aria-busy="true">
            <div class="h-10 animate-pulse rounded-input bg-surface-soft" />
            <div class="h-24 animate-pulse rounded-input bg-surface-soft" />
        </div>
        <EmptyState
            v-else-if="error"
            bare
            title="Detail kelas tidak tersedia"
            :description="error"
            :icon="Layers3"
        />
        <ClassDetailPanel
            v-else-if="detail"
            :activity="detail.activity"
            :class-info="detail.class_info"
            :read_only="detail.read_only"
            :sessions="detail.sessions"
            :participants="detail.participants"
            :evaluations="detail.evaluations"
            :score_rows="detail.score_rows"
            :pending_count="detail.pending_count"
            :graded_count="detail.graded_count"
            :recap_submitted_at="detail.recap_submitted_at"
            @recap-sent="load"
        />

        <template #footer>
            <Button
                v-if="pdfHref"
                type="button"
                variant="secondary"
                size="sm"
                :disabled="!detail"
                @click="previewOpen = true"
            >
                <Printer class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                Pratinjau PDF
            </Button>
            <a
                v-if="pdfHref && detail"
                :href="`${pdfHref}?unduh=1`"
                :class="buttonVariants({ size: 'sm' })"
            >
                <Download class="size-3.5" stroke-width="1.75" aria-hidden="true" />
                Unduh PDF
            </a>
            <Button type="button" variant="secondary" size="sm" @click="emit('update:open', false)">
                Tutup
            </Button>
        </template>
    </Modal>

    <PdfPreviewModal
        :open="previewOpen"
        :src="pdfHref"
        :download-href="pdfHref ? `${pdfHref}?unduh=1` : null"
        :title="props.title ?? 'Detail Kelas'"
        description="Pratinjau cetak detail kelas dalam format PDF."
        @update:open="(open) => { if (!open) previewOpen = false; }"
    />
</template>
