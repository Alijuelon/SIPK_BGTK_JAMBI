<script setup lang="ts">
import type { HTMLAttributes } from "vue"
import { useVModel } from "@vueuse/core"
import { cn } from "@/lib/utils"

const props = defineProps<{
  defaultValue?: string | number
  modelValue?: string | number
  class?: HTMLAttributes["class"]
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
  <textarea
    v-model="modelValue"
    data-slot="textarea"
    :class="cn(
      'placeholder:text-ink-muted flex min-h-24 w-full min-w-0 rounded-input border border-input-border bg-surface px-3 py-2 text-input text-ink shadow-none transition-[border-color,box-shadow] outline-none disabled:cursor-not-allowed disabled:bg-surface-soft disabled:opacity-60',
      'focus-visible:border-primary focus-visible:ring-2 focus-visible:ring-primary/35',
      'aria-invalid:border-danger aria-invalid:ring-2 aria-invalid:ring-danger/20',
      props.class,
    )"
  />
</template>
