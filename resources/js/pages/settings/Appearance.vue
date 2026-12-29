<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Palette } from '@lucide/vue';
import Heading from '@/components/Heading.vue';

defineOptions({
    layout: {
        breadcrumbs: []
    },
});
</script>

<template>
    <Head title="Tampilan" />

    <div class="space-y-3">
        <Heading
            variant="small"
            title="Tampilan"
            description="Tampilan aplikasi menggunakan mode terang."
        />

        <div class="soft-inner flex items-start gap-3 p-4 text-body text-ink-secondary">
            <Palette class="mt-0.5 size-5 shrink-0 text-primary" stroke-width="1.75" aria-hidden="true" />
            <p>
                Mode gelap tidak didukung. Warna, tipografi, dan jarak antarmuka mengikuti panduan desain SIPK BGTK.
            </p>
        </div>
    </div>
</template>
