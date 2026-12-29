<script setup lang="ts">
import type { Component, HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

/**
 * Pembungkus untuk <input>/<select>/<textarea> native agar memiliki ikon di
 * sisi kiri dalam kotak. Elemen anak langsung otomatis diberi padding kiri.
 */
const props = defineProps<{
    icon: Component;
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <div
        :class="
            cn(
                'relative w-full [&>input]:!pl-9 [&>select]:!pl-9 [&>textarea]:!pl-9',
                props.class,
            )
        "
    >
        <component
            :is="props.icon"
            class="pointer-events-none absolute top-3 left-3 z-[1] size-4 text-ink-muted"
            stroke-width="1.75"
            aria-hidden="true"
        />
        <slot />
    </div>
</template>
