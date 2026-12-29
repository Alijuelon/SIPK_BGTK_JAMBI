<script setup lang="ts">
withDefaults(
    defineProps<{
        inverted?: boolean;
        compact?: boolean;
    }>(),
    {
        inverted: false,
        compact: false,
    },
);
</script>

<template>
    <div class="flex min-w-0 items-center gap-2.5">
        <span
            class="inline-flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-surface shadow-item"
        >
            <img
                src="/favicon.jpeg"
                alt="Logo SIPK BGTK"
                class="size-9 object-contain"
            />
        </span>
        <div
            v-if="!compact"
            class="grid min-w-0 text-left leading-tight group-data-[collapsible=icon]:hidden"
        >
            <span
                class="truncate text-body font-bold tracking-tight"
                :class="inverted ? 'text-primary-foreground' : 'text-ink'"
            >
                SIPK BGTK
            </span>
            <span
                class="truncate text-tag font-medium"
                :class="inverted ? 'text-primary-foreground' : 'text-ink-muted'"
            >
                Portal Kompetensi
            </span>
        </div>
    </div>
</template>
