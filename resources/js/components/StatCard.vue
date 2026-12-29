<script setup lang="ts">
import { TrendingDown, TrendingUp } from '@lucide/vue';
import type { Component } from 'vue';
import Panel from '@/components/Panel.vue';
import TagChip from '@/components/TagChip.vue';

export type StatTrend = { direction: 'up' | 'down'; label: string };

defineProps<{
    label: string;
    value: string | number;
    detail?: string;
    trend?: StatTrend;
    icon?: Component;
    compact?: boolean;
}>();
</script>

<template>
    <Panel :class="compact && 'stat-compact'">
        <div
            :class="[
                'card-surface',
                compact &&
                    'flex min-h-12 items-center justify-between gap-3 py-2.5',
            ]"
        >
            <template v-if="compact">
                <div class="min-w-0">
                    <p class="text-small font-medium text-ink-secondary">
                        {{ label }}
                    </p>
                    <p v-if="detail" class="text-small text-ink-muted">
                        {{ detail }}
                    </p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <span class="text-body font-bold text-ink tabular-nums">{{
                        value
                    }}</span>
                    <span
                        v-if="icon"
                        class="inline-flex size-7 shrink-0 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text"
                        aria-hidden="true"
                    >
                        <component
                            :is="icon"
                            class="size-3.5"
                            stroke-width="1.75"
                        />
                    </span>
                </div>
            </template>
            <template v-else>
                <div class="flex items-start justify-between gap-2">
                    <p class="text-small font-medium text-ink-secondary">
                        {{ label }}
                    </p>
                    <div class="flex items-center gap-1.5">
                        <TagChip
                            v-if="trend"
                            :tone="trend.direction === 'up' ? 'green' : 'red'"
                        >
                            <component
                                :is="
                                    trend.direction === 'up'
                                        ? TrendingUp
                                        : TrendingDown
                                "
                                class="size-3"
                                stroke-width="2"
                            />
                            {{ trend.label }}
                        </TagChip>
                        <span
                            v-if="icon"
                            class="inline-flex size-7 shrink-0 items-center justify-center rounded-pill bg-tag-blue-bg text-tag-blue-text"
                            aria-hidden="true"
                        >
                            <component
                                :is="icon"
                                class="size-3.5"
                                stroke-width="1.75"
                            />
                        </span>
                    </div>
                </div>
                <p class="text-stat mt-1.5 leading-tight text-ink">
                    {{ value }}
                </p>
                <p v-if="detail" class="text-small mt-0.5 text-ink-muted">
                    {{ detail }}
                </p>
            </template>
        </div>
    </Panel>
</template>
