<script setup lang="ts">
import type { SliderRootEmits, SliderRootProps } from "reka-ui"
import type { HTMLAttributes } from "vue"
import { reactiveOmit } from "@vueuse/core"
import { SliderRange, SliderRoot, SliderThumb, SliderTrack, useForwardPropsEmits } from "reka-ui"
import { cn } from "@/lib/utils"

const props = defineProps<SliderRootProps & { class?: HTMLAttributes["class"] }>()
const emits = defineEmits<SliderRootEmits>()

const delegatedProps = reactiveOmit(props, "class")
const forwarded = useForwardPropsEmits(delegatedProps, emits)
</script>

<template>
  <SliderRoot
    v-slot="{ modelValue }"
    data-slot="slider"
    v-bind="forwarded"
    :class="cn('relative flex w-full touch-none items-center py-2 select-none', props.class)"
  >
    <SliderTrack
      data-slot="slider-track"
      class="relative h-1.5 w-full grow overflow-hidden rounded-pill bg-chart-inactive"
    >
      <SliderRange
        data-slot="slider-range"
        class="absolute h-full bg-primary"
      />
    </SliderTrack>
    <SliderThumb
      v-for="(_, index) in (Array.isArray(modelValue) ? modelValue : [modelValue])"
      :key="index"
      data-slot="slider-thumb"
      class="block size-5 rounded-full border-2 border-primary bg-surface shadow-item transition-[box-shadow] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35"
    />
  </SliderRoot>
</template>
