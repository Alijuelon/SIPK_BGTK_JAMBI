<script setup lang="ts">
import { SlidersHorizontal } from '@lucide/vue';
import { ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';

const props = withDefaults(
    defineProps<{
        title?: string;
        subtitle?: string;
        open?: boolean;
        collapsible?: boolean;
    }>(),
    {
        title: 'Filter',
        open: false,
        collapsible: true,
    },
);

const emit = defineEmits<{
    (e: 'reset'): void;
    (e: 'apply'): void;
}>();

const expanded = ref(props.open);

const submit = () => emit('apply');
const reset = () => emit('reset');
</script>

<template>
    <Panel>
        <form class="card-surface" @submit.prevent="submit">
            <CardHeader :title="title" :subtitle="subtitle">
                <template #actions>
                    <button
                        v-if="collapsible"
                        type="button"
                        class="btn-icon md:hidden"
                        :aria-expanded="expanded"
                        aria-controls="filter-panel-body"
                        :aria-label="expanded ? 'Sembunyikan filter' : 'Tampilkan filter'"
                        @click="expanded = !expanded"
                    >
                        <SlidersHorizontal class="size-4" stroke-width="1.75" />
                    </button>
                </template>
            </CardHeader>

            <div
                id="filter-panel-body"
                :class="expanded ? 'block' : 'hidden md:block'"
            >
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <slot />
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-border pt-4">
                    <Button type="button" variant="secondary" @click="reset">
                        Reset
                    </Button>
                    <Button type="submit">Terapkan</Button>
                </div>
            </div>
        </form>
    </Panel>
</template>
