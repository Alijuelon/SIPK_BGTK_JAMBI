import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Badge } from "./Badge.vue"

export const badgeVariants = cva(
  "inline-flex items-center justify-center rounded-pill border px-2 py-0.5 text-tag font-semibold w-fit whitespace-nowrap shrink-0 [&>svg]:size-3 gap-1 [&>svg]:pointer-events-none focus-visible:ring-2 focus-visible:ring-primary/35 transition-colors overflow-hidden",
  {
    variants: {
      variant: {
        default:
          "border-transparent bg-primary text-primary-foreground [a&]:hover:bg-primary-dark",
        secondary:
          "border-transparent bg-surface-soft text-ink [a&]:hover:bg-tag-blue-bg",
        destructive:
         "border-transparent bg-tag-red-bg text-tag-red-text [a&]:hover:bg-danger/15 focus-visible:ring-danger/20",
        outline:
          "border-border bg-surface text-ink [a&]:hover:bg-surface-soft",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  },
)
export type BadgeVariants = VariantProps<typeof badgeVariants>
