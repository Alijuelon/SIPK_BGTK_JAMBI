import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Button } from "./Button.vue"

export const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-button text-button font-semibold transition-colors disabled:pointer-events-none disabled:opacity-50 aria-disabled:pointer-events-none aria-disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 shrink-0 [&_svg]:shrink-0 outline-none focus-visible:ring-2 focus-visible:ring-primary/35 aria-invalid:border-danger aria-invalid:ring-2 aria-invalid:ring-danger/20",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground shadow-item hover:bg-primary-dark",
        full:
          "w-full bg-primary text-primary-foreground shadow-item hover:bg-primary-dark",
        secondary:
          "border border-border bg-surface text-foreground shadow-item hover:bg-surface-soft",
        outline:
          "border border-border bg-surface text-foreground hover:bg-surface-soft",
        ghost:
          "text-foreground hover:bg-surface-soft",
        destructive:
          "bg-danger/10 text-danger hover:bg-danger/15",
        icon:
          "rounded-pill border border-border bg-surface p-0 text-ink-secondary shadow-item hover:bg-surface-soft hover:text-foreground",
        link: "text-primary underline-offset-4 hover:underline",
      },
      size: {
        "default": "h-11 px-4 py-2 md:h-10 has-[>svg]:px-3",
        "sm": "h-11 rounded-button gap-1.5 px-3 md:h-9 has-[>svg]:px-2.5",
        "lg": "h-11 rounded-button px-6 md:h-10 has-[>svg]:px-4",
        "icon": "size-11 p-0 md:size-9",
        "icon-sm": "size-11 p-0 md:size-8",
        "icon-lg": "size-11 p-0 md:size-10",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  },
)
export type ButtonVariants = VariantProps<typeof buttonVariants>
