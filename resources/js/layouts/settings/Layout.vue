<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import Panel from '@/components/Panel.vue';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profil',
        href: editProfile(),
    },
    {
        title: 'Keamanan Akun',
        href: editSecurity(),
    },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div class="space-y-3">
        <Heading
            as="h1"
            title="Pengaturan"
            description="Kelola profil dan keamanan akun Anda"
        />

        <Panel>
            <div class="card-surface">
                <div class="flex flex-col gap-3 lg:flex-row lg:gap-8">
                    <aside class="w-full lg:w-48">
                        <nav
                            class="flex flex-col gap-1"
                            aria-label="Pengaturan"
                        >
                            <Link
                                v-for="item in sidebarNavItems"
                                :key="toUrl(item.href)"
                                :href="item.href"
                                class="flex min-h-11 items-center gap-2 rounded-inner px-3 text-body font-medium transition-colors"
                                :class="
                                    isCurrentOrParentUrl(item.href)
                                        ? 'bg-tag-blue-bg font-semibold text-tag-blue-text'
                                        : 'text-ink-secondary hover:bg-surface-soft hover:text-ink'
                                "
                            >
                                {{ item.title }}
                            </Link>
                        </nav>
                    </aside>

                    <Separator class="lg:hidden" />

                    <div class="min-w-0 flex-1 md:max-w-2xl">
                        <section class="max-w-xl space-y-8">
                            <slot />
                        </section>
                    </div>
                </div>
            </div>
        </Panel>
    </div>
</template>
