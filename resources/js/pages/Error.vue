<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, CircleAlert } from '@lucide/vue';
import { home } from '@/routes';
import Panel from '@/components/Panel.vue';
import { Button } from '@/components/ui/button';

defineProps<{ status: number; message: string }>();
</script>

<template>
    <Head :title="`${status} — ${message}`" />

    <main id="main-content" class="flex min-h-svh items-center justify-center px-3 py-10">
        <Panel class="w-full max-w-lg">
            <section class="card-surface p-8 text-center sm:p-10">
                <span class="mx-auto mb-4 inline-flex size-12 items-center justify-center rounded-pill bg-tag-red-bg text-tag-red-text" aria-hidden="true">
                    <CircleAlert class="size-6" stroke-width="1.75" />
                </span>
                <p class="text-6xl font-bold text-primary tabular-nums">{{ status }}</p>
                <h1 class="mt-4 text-page-title text-ink">{{ message }}</h1>
                <p class="mt-3 text-body leading-6 text-ink-secondary">
                    Halaman tidak dapat ditampilkan. Silakan kembali dan coba lagi.
                </p>
                <Button class="mt-7" as-child>
                    <Link :href="home()"><ArrowLeft class="size-4" stroke-width="1.75" aria-hidden="true" />Kembali</Link>
                </Button>
            </section>
        </Panel>
    </main>
</template>
