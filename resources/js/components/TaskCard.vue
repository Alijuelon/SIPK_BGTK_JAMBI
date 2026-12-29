<script setup lang="ts">
import type { Component } from 'vue';
import TagChip, { type TagTone } from '@/components/TagChip.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';

export type TaskCardTag = { label: string; tone?: TagTone };
export type TaskCardCounter = { icon?: Component; label: string };
export type TaskCardMember = { name: string; src?: string; initials?: string };

withDefaults(
    defineProps<{
        title: string;
        description?: string;
        tags?: TaskCardTag[];
        members?: TaskCardMember[];
        counters?: TaskCardCounter[];
        timeLeft?: string;
    }>(),
    {
        tags: () => [],
        members: () => [],
        counters: () => [],
    },
);

const initialsOf = (name: string) =>
    name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase();
</script>

<template>
    <article
        class="item-surface flex flex-col gap-3 p-4 transition-shadow hover:shadow-card"
    >
        <div v-if="tags.length > 0" class="flex flex-wrap items-center gap-1.5">
            <TagChip
                v-for="tag in tags"
                :key="tag.label"
                :tone="tag.tone ?? 'blue'"
            >
                {{ tag.label }}
            </TagChip>
        </div>

        <div class="space-y-1">
            <h3 class="text-card-title text-ink">{{ title }}</h3>
            <p
                v-if="description"
                class="line-clamp-2 text-body text-ink-secondary"
            >
                {{ description }}
            </p>
        </div>

        <slot />

        <div
            v-if="members.length > 0 || counters.length > 0 || timeLeft || $slots.footer"
            class="mt-auto flex flex-wrap items-center gap-3 border-t border-border pt-3"
        >
            <div v-if="members.length > 0" class="flex -space-x-2">
                <Avatar
                    v-for="member in members.slice(0, 4)"
                    :key="member.name"
                    class="size-8 ring-2 ring-surface"
                >
                    <AvatarImage v-if="member.src" :src="member.src" :alt="member.name" />
                    <AvatarFallback class="text-tag font-semibold">
                        {{ member.initials ?? initialsOf(member.name) }}
                    </AvatarFallback>
                </Avatar>
            </div>

            <span
                v-for="counter in counters"
                :key="counter.label"
                class="inline-flex items-center gap-1 text-small font-medium text-ink-secondary"
            >
                <component
                    :is="counter.icon"
                    v-if="counter.icon"
                    class="size-3.5"
                    stroke-width="1.75"
                />
                {{ counter.label }}
            </span>

            <span
                v-if="timeLeft"
                class="ml-auto text-small font-semibold text-ink-secondary"
            >
                {{ timeLeft }}
            </span>

            <slot name="footer" />
        </div>
    </article>
</template>
