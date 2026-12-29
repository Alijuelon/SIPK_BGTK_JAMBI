<script setup lang="ts">
import { MoreHorizontal } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppBackground from '@/components/AppBackground.vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import Drawer from '@/components/Drawer.vue';
import HelpModal from '@/components/HelpModal.vue';
import Panel from '@/components/Panel.vue';
import PanitiaContextBar from '@/components/PanitiaContextBar.vue';
import { Toaster } from '@/components/ui/sonner';
import { useRoleNav } from '@/composables/useRoleNav';
import type { MenuGroup } from '@/config/role-menu';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const {
    navItems,
    menuGroups,
    utilityGroups,
    helpItem,
    roleLabel,
    switchableRoles,
    isActive,
} = useRoleNav();

const moreOpen = ref(false);
const helpOpen = ref(false);

const bottomItems = computed(() => navItems.value.slice(0, 4));
const drawerGroups = computed<MenuGroup[]>(() => [
    ...menuGroups.value,
    ...utilityGroups,
]);
</script>

<template>
    <AppBackground />
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <div class="flex min-h-svh w-full min-w-0 flex-col px-3 pt-3 pb-28 md:pr-3 md:pb-4 md:pl-0">
                <AppSidebarHeader :breadcrumbs="breadcrumbs" />
                <a
                    href="#main-content"
                    class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:rounded-button focus:bg-primary focus:px-4 focus:py-3 focus:text-button focus:font-semibold focus:text-primary-foreground"
                >
                    Lewati ke konten
                </a>
                <main id="main-content" class="mt-5 min-w-0 flex-1">
                    <PanitiaContextBar />
                    <slot />
                </main>
            </div>

            <nav
                class="fixed inset-x-3 bottom-3 z-40 md:hidden"
                aria-label="Navigasi mobile"
            >
                <Panel>
                    <div class="app-rail flex h-16 items-center gap-1 px-1.5">
                        <template v-for="item in bottomItems" :key="item.label">
                            <Link
                                v-if="item.href && !item.soon"
                                :href="item.href"
                                class="rail-item relative w-auto flex-1 flex-col gap-0.5 px-1 py-1 text-menu leading-tight"
                                :class="{ 'is-active': isActive(item.href) }"
                                :aria-current="
                                    isActive(item.href) ? 'page' : undefined
                                "
                            >
                                <component
                                    :is="item.icon"
                                    class="size-[18px] shrink-0"
                                    stroke-width="1.75"
                                />
                                <span class="max-w-full truncate text-primary-foreground">{{ item.label }}</span>
                            </Link>
                            <button
                                v-else
                                type="button"
                                disabled
                                class="rail-item is-disabled relative w-auto flex-1 flex-col gap-0.5 px-1 py-1 text-menu leading-tight"
                            >
                                <component
                                    :is="item.icon"
                                    class="size-[18px] shrink-0"
                                    stroke-width="1.75"
                                />
                                <span class="max-w-full truncate text-primary-foreground">{{ item.label }}</span>
                            </button>
                        </template>
                        <button
                            type="button"
                            class="rail-item relative w-auto flex-1 flex-col gap-0.5 px-1 py-1 text-menu leading-tight"
                            aria-label="Lainnya"
                            @click="moreOpen = true"
                        >
                            <MoreHorizontal
                                class="size-[18px] shrink-0"
                                stroke-width="1.75"
                            />
                            <span class="max-w-full truncate text-primary-foreground">Lainnya</span>
                        </button>
                    </div>
                </Panel>
            </nav>

            <Drawer
                v-model:open="moreOpen"
                side="bottom"
                title="Semua menu"
                :description="`Navigasi lengkap — ${roleLabel}`"
            >
                <nav class="space-y-3" aria-label="Menu lainnya">
                    <div
                        v-for="group in drawerGroups"
                        :key="group.label"
                        class="space-y-1"
                    >
                        <p
                            class="px-2 text-tag font-semibold tracking-wide text-ink-muted uppercase"
                        >
                            {{ group.label }}
                        </p>
                        <template v-for="item in group.items" :key="item.label">
                            <Link
                                v-if="item.href && !item.soon"
                                :href="item.href"
                                class="flex min-h-11 items-center gap-3 rounded-inner px-3 text-body font-medium transition-colors"
                                :class="
                                    isActive(item.href)
                                        ? 'bg-tag-blue-bg font-semibold text-tag-blue-text'
                                        : 'text-ink hover:bg-surface-soft'
                                "
                                @click="moreOpen = false"
                            >
                                <component
                                    :is="item.icon"
                                    class="size-4 shrink-0"
                                    stroke-width="1.75"
                                />
                                <span>{{ item.label }}</span>
                            </Link>
                            <div
                                v-else
                                class="flex min-h-11 items-center justify-between gap-3 rounded-inner px-3 text-body text-ink-muted opacity-60"
                            >
                                <span class="flex items-center gap-3">
                                    <component
                                        :is="item.icon"
                                        class="size-4 shrink-0"
                                        stroke-width="1.75"
                                    />
                                    <span>{{ item.label }}</span>
                                </span>
                                <span class="text-tag font-semibold">Segera</span>
                            </div>
                        </template>
                    </div>

                    <div class="space-y-1">
                        <p
                            class="px-2 text-tag font-semibold tracking-wide text-ink-muted uppercase"
                        >
                            Bantuan
                        </p>
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center gap-3 rounded-inner px-3 text-body font-medium text-ink transition-colors hover:bg-surface-soft"
                            @click="
                                moreOpen = false;
                                helpOpen = true;
                            "
                        >
                            <component
                                :is="helpItem.icon"
                                class="size-4 shrink-0"
                                stroke-width="1.75"
                            />
                            <span>{{ helpItem.label }}</span>
                        </button>
                    </div>

                    <div v-if="switchableRoles.length > 1" class="space-y-1">
                        <p
                            class="px-2 text-tag font-semibold tracking-wide text-ink-muted uppercase"
                        >
                            Peran
                        </p>
                        <Link
                            v-for="role in switchableRoles"
                            :key="role.role"
                            :href="role.href"
                            class="flex min-h-11 items-center gap-3 rounded-inner px-3 text-body font-medium text-ink transition-colors hover:bg-surface-soft"
                            @click="moreOpen = false"
                        >
                            {{ role.label }}
                        </Link>
                    </div>
                </nav>
            </Drawer>
        </AppContent>
        <Toaster />
        <HelpModal v-model:open="helpOpen" />
    </AppShell>
</template>
