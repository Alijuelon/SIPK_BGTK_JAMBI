<script setup lang="ts">
import type { Component, HTMLAttributes } from "vue"
import { useVModel } from "@vueuse/core"
import { cn } from "@/lib/utils"

defineOptions({ inheritAttrs: false })

const props = defineProps<{
  defaultValue?: string | number
  modelValue?: string | number
  class?: HTMLAttributes["class"]
  /** Ikon dekoratif di sisi kiri dalam kotak input. */
  icon?: Component
}>()

const emits = defineEmits<{
  (e: "update:modelValue", payload: string | number): void
}>()

const modelValue = useVModel(props, "modelValue", emits, {
  passive: true,
  defaultValue: props.defaultValue,
})
</script>

<template>
  <div v-if="icon" class="relative w-full">
    <component
      :is="icon"
      class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-muted"
      stroke-width="1.75"
      aria-hidden="true"
    />
    <input
      v-bind="$attrs"
      v-model="modelValue"
      data-slot="input"
      :class="cn(
        'file:text-foreground placeholder:text-ink-muted selection:bg-primary selection:text-primary-foreground h-11 w-full min-w-0 rounded-input border border-input-border bg-surface py-1 pr-3 pl-9 text-input text-ink shadow-none transition-[border-color,box-shadow] outline-none file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-input file:font-medium disabled:pointer-events-none disabled:cursor-not-allowed disabled:bg-surface-soft disabled:opacity-60 md:h-10',
        'focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35',
        'aria-invalid:border-danger aria-invalid:ring-2 aria-invalid:ring-danger/20',
        props.class,
      )"
    >
  </div>
  <input
    v-else
    v-bind="$attrs"
    v-model="modelValue"
    data-slot="input"
    :class="cn(
      'file:text-foreground placeholder:text-ink-muted selection:bg-primary selection:text-primary-foreground h-11 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 py-1 text-input text-ink shadow-none transition-[border-color,box-shadow] outline-none file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-input file:font-medium disabled:pointer-events-none disabled:cursor-not-allowed disabled:bg-surface-soft disabled:opacity-60 md:h-10',
      'focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35',
      'aria-invalid:border-danger aria-invalid:ring-2 aria-invalid:ring-danger/20',
      props.class,
    )"
  >
</template>
