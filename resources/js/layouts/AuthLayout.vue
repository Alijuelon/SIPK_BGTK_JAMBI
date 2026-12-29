<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppBackground from '@/components/AppBackground.vue';
import Panel from '@/components/Panel.vue';
import PublicLogo from '@/components/PublicLogo.vue';
import { home } from '@/routes';

const { title = '', description = '' } = defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <main id="main-content" class="flex min-h-svh items-center justify-center px-3 py-8">
        <AppBackground />
        <div class="w-full max-w-md">
            <Panel>
                <div class="card-surface p-6 sm:p-8">
                    <div class="mb-3 flex flex-col items-center gap-3 text-center">
                        <Link
                            :href="home()"
                            class="flex min-h-11 items-center rounded-inner focus-visible:outline-none"
                            aria-label="SIPK BGTK — Beranda"
                        >
                            <PublicLogo />
                        </Link>
                        <div v-if="title || description">
                            <h1 class="text-page-title text-ink">{{ title }}</h1>
                            <p
                                v-if="description"
                                class="mt-1 text-body text-ink-secondary"
                            >
                                {{ description }}
                            </p>
                        </div>
                    </div>

                    <slot />

                    <div class="mt-3 text-center">
                        <Link
                            :href="home()"
                            class="inline-flex min-h-11 items-center text-body font-semibold text-primary underline-offset-4 hover:underline"
                        >
                            ← Kembali ke beranda
                        </Link>
                    </div>
                </div>
            </Panel>
        </div>
    </main>
</template>
