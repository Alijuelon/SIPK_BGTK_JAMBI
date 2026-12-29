<script setup lang="ts">
import { Menu } from '@lucide/vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBackground from '@/components/AppBackground.vue';
import Drawer from '@/components/Drawer.vue';
import Panel from '@/components/Panel.vue';
import PublicLogo from '@/components/PublicLogo.vue';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/sonner';
import { useRoleNav } from '@/composables/useRoleNav';
import { home, login, register } from '@/routes';

const page = usePage();
const menuOpen = ref(false);
const { homeHref } = useRoleNav();
const isAuthenticated = computed(() => Boolean(page.props.auth?.user));

const menu = [
    { label: 'Beranda', href: '/', exact: true },
    { label: 'Program', href: '/program' },
    { label: 'Pengumuman', href: '/pengumuman' },
    { label: 'Cek Sertifikat', href: '/cek-sertifikat' },
    { label: 'Cek GTK', href: '/cek-gtk' },
];

const current = computed(() => page.url.split('?')[0].split('#')[0]);
const isActive = (href: string, exact?: boolean) =>
    exact ? current.value === href : current.value.startsWith(href);
</script>

<template>
    <div class="flex min-h-svh flex-col">
        <AppBackground />
        <header class="sticky top-3 z-30 px-3">
            <Panel>
                <div
                    class="card-surface flex h-14 items-center gap-2 px-3 py-0 sm:gap-3"
                >
                    <Link
                        :href="home()"
                        class="flex min-h-11 shrink-0 items-center rounded-inner focus-visible:outline-none"
                        aria-label="SIPK BGTK — Beranda"
                    >
                        <PublicLogo />
                    </Link>

                    <nav
                        class="mx-auto hidden items-center gap-1 rounded-pill bg-surface-soft p-1 lg:flex"
                        aria-label="Navigasi publik"
                    >
                        <Link
                            v-for="item in menu"
                            :key="item.label"
                            :href="item.href"
                            class="text-body rounded-pill px-3 py-2 font-medium whitespace-nowrap transition-[background-color,color,transform] hover:-translate-y-0.5 focus-visible:-translate-y-0.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-reduce:transform-none motion-reduce:transition-none"
                            :class="
                                isActive(item.href, item.exact)
                                    ? 'bg-surface font-semibold text-ink shadow-item'
                                    : 'text-ink-secondary hover:text-ink'
                            "
                        >
                            {{ item.label }}
                        </Link>
                    </nav>

                    <div
                        class="ml-auto flex shrink-0 items-center gap-1.5 sm:gap-2"
                    >
                        <template v-if="isAuthenticated">
                            <Button size="sm" as-child>
                                <Link :href="homeHref">Dashboard</Link>
                            </Button>
                        </template>
                        <template v-else>
                            <Button
                                variant="ghost"
                                size="sm"
                                class="hidden sm:inline-flex"
                                as-child
                            >
                                <Link :href="login()">Masuk</Link>
                            </Button>
                            <Button size="sm" as-child>
                                <Link :href="register()">Daftar</Link>
                            </Button>
                        </template>
                        <button
                            type="button"
                            class="btn-icon lg:hidden"
                            aria-label="Buka menu navigasi"
                            @click="menuOpen = true"
                        >
                            <Menu class="size-4" stroke-width="1.75" />
                        </button>
                    </div>
                </div>
            </Panel>
        </header>

        <main
            id="main-content"
            class="mx-auto w-full max-w-6xl flex-1 px-3 pt-4 pb-10 sm:px-6"
        >
            <slot />
        </main>

        <footer class="px-3 pb-3">
            <Panel>
                <div
                    class="card-surface text-small flex flex-col gap-2 px-4 py-5 text-ink-muted sm:flex-row sm:items-center sm:justify-between"
                >
                    <div>
                        <p class="text-body font-bold text-ink">SIPK BGTK</p>
                        <p class="mt-0.5">
                            Sistem Informasi Peningkatan Kompetensi GTK
                        </p>
                    </div>
                    <p>© 2026 BGTK. Semua hak dilindungi.</p>
                </div>
            </Panel>
        </footer>

        <Drawer v-model:open="menuOpen" side="right" title="Menu">
            <nav class="space-y-1" aria-label="Menu publik">
                <Link
                    v-for="item in menu"
                    :key="item.label"
                    :href="item.href"
                    class="text-body flex min-h-11 items-center rounded-inner px-3 font-medium transition-[background-color,color,transform] hover:translate-x-1 focus-visible:translate-x-1 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary motion-reduce:transform-none motion-reduce:transition-none"
                    :class="
                        isActive(item.href, item.exact)
                            ? 'bg-tag-blue-bg font-semibold text-tag-blue-text'
                            : 'text-ink hover:bg-surface-soft'
                    "
                    @click="menuOpen = false"
                >
                    {{ item.label }}
                </Link>
            </nav>
            <div class="mt-4 flex flex-col gap-2 border-t border-border pt-4">
                <template v-if="isAuthenticated">
                    <Button as-child>
                        <Link :href="homeHref" @click="menuOpen = false"
                            >Dashboard</Link
                        >
                    </Button>
                </template>
                <template v-else>
                    <Button variant="secondary" as-child>
                        <Link :href="login()" @click="menuOpen = false"
                            >Masuk</Link
                        >
                    </Button>
                    <Button as-child>
                        <Link :href="register()" @click="menuOpen = false"
                            >Daftar</Link
                        >
                    </Button>
                </template>
            </div>
        </Drawer>
        <Toaster />
    </div>
</template>
