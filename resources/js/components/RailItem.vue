<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Component } from 'vue';
import { computed } from 'vue';
import { useSidebar } from '@/components/ui/sidebar';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

const props = withDefaults(
    defineProps<{
        label: string;
        icon: Component;
        href?: string;
        method?: 'get' | 'post';
        active?: boolean;
        soon?: boolean;
        badge?: number;
    }>(),
    {
        active: false,
        soon: false,
        method: 'get',
    },
);

const emit = defineEmits<{
    (e: 'click'): void;
}>();

const { state } = useSidebar();
const collapsed = computed(() => state.value === 'collapsed');
const tooltipLabel = computed(() =>
    props.soon ? `${props.label} — Segera` : props.label,
);
</script>

<template>
    <Tooltip v-if="collapsed">
        <TooltipTrigger as-child>
            <Link
                v-if="href && !soon"
                :href="href"
                :method="method"
                :as="method === 'post' ? 'button' : 'a'"
                class="rail-item relative"
                :class="[active ? 'is-active' : '', method === 'post' ? 'w-full text-left' : '']"
                :aria-current="active ? 'page' : undefined"
                @click="emit('click')"
            >
                <component :is="icon" class="size-[18px] shrink-0" stroke-width="1.75" />
                <span class="sr-only">{{ label }}</span>
                <span
                    v-if="badge"
                    class="absolute top-2 right-2 size-2 rounded-pill bg-surface"
                />
            </Link>
            <button
                v-else-if="soon"
                type="button"
                disabled
                class="rail-item is-disabled relative"
                :aria-label="tooltipLabel"
            >
                <component :is="icon" class="size-[18px] shrink-0" stroke-width="1.75" />
            </button>
            <button
                v-else
                type="button"
                class="rail-item relative"
                :aria-label="label"
                @click="emit('click')"
            >
                <component :is="icon" class="size-[18px] shrink-0" stroke-width="1.75" />
            </button>
        </TooltipTrigger>
        <TooltipContent side="right" align="center">
            {{ tooltipLabel }}
        </TooltipContent>
    </Tooltip>

    <template v-else>
        <Link
            v-if="href && !soon"
            :href="href"
            :method="method"
            :as="method === 'post' ? 'button' : 'a'"
            class="rail-item relative"
            :class="[active ? 'is-active' : '', method === 'post' ? 'text-left' : '']"
            :aria-current="active ? 'page' : undefined"
            @click="emit('click')"
        >
            <component :is="icon" class="size-[18px] shrink-0" stroke-width="1.75" />
            <span class="truncate text-primary-foreground">{{ label }}</span>
            <span
                v-if="badge"
                class="ml-auto inline-flex min-w-5 items-center justify-center rounded-pill bg-surface px-1.5 text-tag font-bold text-primary"
            >
                {{ badge }}
            </span>
        </Link>
        <button
            v-else-if="soon"
            type="button"
            disabled
            class="rail-item is-disabled"
        >
            <component :is="icon" class="size-[18px] shrink-0" stroke-width="1.75" />
            <span class="truncate text-primary-foreground">{{ label }}</span>
            <span class="ml-auto text-tag font-semibold text-primary-foreground">Segera</span>
        </button>
        <button v-else type="button" class="rail-item" @click="emit('click')">
            <component :is="icon" class="size-[18px] shrink-0" stroke-width="1.75" />
            <span class="truncate text-primary-foreground">{{ label }}</span>
        </button>
    </template>
</template>
