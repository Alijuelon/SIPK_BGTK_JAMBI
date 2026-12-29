<script setup lang="ts">
import type { CheckboxRootEmits, CheckboxRootProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { Check } from "@lucide/vue"
import { reactiveOmit } from "@vueuse/core"
import { CheckboxIndicator, CheckboxRoot, useForwardPropsEmits } from "reka-ui"
import { cn } from "@/lib/utils"

const props = defineProps<CheckboxRootProps & { class?: HTMLAttributes["class"] }>()
const emits = defineEmits<CheckboxRootEmits>()

const delegatedProps = reactiveOmit(props, "class")

const forwarded = useForwardPropsEmits(delegatedProps, emits)
</script>

<template>
  <CheckboxRoot
    v-slot="slotProps"
    data-slot="checkbox"
    v-bind="forwarded"
    :class="
      cn('group relative -m-3.5 inline-grid size-11 shrink-0 cursor-pointer place-items-center rounded-input text-primary-foreground outline-none disabled:cursor-not-allowed disabled:opacity-50',
         props.class)"
  >
    <span
      class="grid size-4 place-content-center rounded-[6px] border border-input-border bg-surface shadow-none transition-[background-color,border-color,box-shadow] group-data-[state=checked]:border-primary group-data-[state=checked]:bg-primary group-focus-visible:border-primary group-focus-visible:ring-2 group-focus-visible:ring-primary/35 group-aria-invalid:border-danger group-aria-invalid:ring-2 group-aria-invalid:ring-danger/20"
    >
      <CheckboxIndicator
        data-slot="checkbox-indicator"
        class="grid place-content-center text-current transition-none"
      >
        <slot v-bind="slotProps">
          <Check class="size-3.5" />
        </slot>
      </CheckboxIndicator>
    </span>
  </CheckboxRoot>
</template>
