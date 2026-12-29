<script setup lang="ts">
import type { SidebarProps } from "."
import { cn } from "@/lib/utils"
import { useSidebar } from "./utils"

defineOptions({
  inheritAttrs: false,
})

const props = withDefaults(defineProps<SidebarProps>(), {
  side: "left",
  variant: "sidebar",
  collapsible: "offcanvas",
})

const { state } = useSidebar()
</script>

<template>
  <div
    v-if="collapsible === 'none'"
    data-slot="sidebar"
    :class="cn('app-rail text-sidebar-foreground flex h-full w-(--sidebar-width) flex-col', props.class)"
    v-bind="$attrs"
  >
    <slot />
  </div>

  <div
    v-else
    class="group peer text-primary-foreground hidden md:block"
    data-slot="sidebar"
    :data-state="state"
    :data-collapsible="state === 'collapsed' ? collapsible : ''"
    :data-variant="variant"
    :data-side="side"
  >
    <!-- Placeholder: frame width + 12px margin + 20px gap to content -->
    <div
      :class="cn(
        'relative shrink-0 w-[calc(var(--sidebar-width)+32px)] bg-transparent transition-[width] duration-200 ease-linear',
        'group-data-[collapsible=offcanvas]:w-0',
        'group-data-[side=right]:rotate-180',
        'group-data-[collapsible=icon]:w-[calc(var(--sidebar-width-icon)+32px)]',
      )"
    />
    <div
      :class="cn(
        'fixed inset-y-3 z-20 hidden w-(--sidebar-width) transition-[left,right,width] duration-200 ease-linear md:flex',
        side === 'left'
          ? 'left-3 group-data-[collapsible=offcanvas]:left-[calc(var(--sidebar-width)*-1)]'
          : 'right-3 group-data-[collapsible=offcanvas]:right-[calc(var(--sidebar-width)*-1)]',
        'group-data-[collapsible=icon]:w-(--sidebar-width-icon)',
        'app-rail-frame group-data-[variant=floating]:shadow-halo',
        props.class,
      )"
      v-bind="$attrs"
    >
      <div
        data-sidebar="sidebar"
        class="app-rail text-sidebar-foreground flex h-full w-full flex-col overflow-hidden"
      >
        <slot />
      </div>
    </div>
  </div>
</template>
