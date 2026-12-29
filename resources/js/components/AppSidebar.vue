<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import HelpModal from '@/components/HelpModal.vue';
import RailItem from '@/components/RailItem.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { useRoleNav } from '@/composables/useRoleNav';
import type { MenuItem } from '@/config/role-menu';

const { navItems, utilityGroups, helpItem, homeHref, isActive } =
    useRoleNav();
const helpOpen = ref(false);

const utilityItems = computed<MenuItem[]>(() =>
    utilityGroups.flatMap((group) => group.items),
);
</script>

<template>
    <Sidebar collapsible="icon" variant="floating" class="text-primary-foreground">
        <SidebarHeader class="shrink-0 p-3 pb-1 group-data-[collapsible=icon]:px-2">
            <Link
                :href="homeHref"
                class="flex min-h-11 items-center justify-center rounded-inner focus-visible:outline-none md:justify-start"
                aria-label="SIPK BGTK — Beranda"
            >
                <AppLogo inverted />
            </Link>
        </SidebarHeader>

        <SidebarContent
            class="sidebar-scrollbar-hidden min-h-0 flex-1 overflow-x-hidden overflow-y-auto px-3 py-2 group-data-[collapsible=icon]:px-2"
        >
            <nav class="flex flex-col gap-1" aria-label="Navigasi utama">
                <RailItem
                    v-for="item in navItems"
                    :key="item.label"
                    :label="item.label"
                    :icon="item.icon"
                    :href="item.href"
                    :soon="item.soon"
                    :active="!item.soon && isActive(item.href)"
                />
            </nav>
        </SidebarContent>

        <SidebarFooter
            class="mt-auto shrink-0 gap-1 px-3 pt-2 pb-3 group-data-[collapsible=icon]:px-2"
        >
            <div class="rail-divider mb-1 border-t" />
            <p
                class="px-2 pb-1 text-tag font-semibold tracking-wide uppercase text-primary-foreground group-data-[collapsible=icon]:hidden"
            >
                Pengaturan
            </p>
            <div class="flex flex-col gap-1">
                <RailItem
                    v-for="item in utilityItems"
                    :key="item.label"
                    :label="item.label"
                    :icon="item.icon"
                    :href="item.href"
                    :active="isActive(item.href)"
                />
                <RailItem
                    :label="helpItem.label"
                    :icon="helpItem.icon"
                    @click="helpOpen = true"
                />
            </div>
        </SidebarFooter>
    </Sidebar>

    <HelpModal v-model:open="helpOpen" />
</template>
