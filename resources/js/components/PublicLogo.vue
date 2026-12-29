<script setup lang="ts">
withDefaults(
    defineProps<{
        compact?: boolean;
    }>(),
    { compact: false },
);
</script>

<template>
    <span class="flex min-w-0 items-center gap-2.5">
        <img
            src="/logo_utama.png"
            alt="Kementerian Pendidikan"
            class="h-9 w-auto shrink-0 object-contain"
            :class="compact ? 'max-w-10' : 'max-w-32 sm:max-w-52'"
        />
    </span>
</template>
