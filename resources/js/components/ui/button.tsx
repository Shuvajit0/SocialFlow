import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg text-sm font-semibold transition-[color,background-color,box-shadow] disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 [&_svg]:shrink-0 focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-ring aria-invalid:outline-destructive",
  {
    variants: {
      variant: {
        // Navy (yellow in dark mode): the main action.
        default:
          "bg-primary text-primary-foreground hover:bg-primary/90",
        // Blue: the one loud call to action on a page.
        accent: "bg-blue text-white hover:bg-blue/90",
        // Yellow highlight: a secondary action that should stand out.
        highlight: "bg-yellow text-navy hover:bg-yellow-deep",
        destructive:
          "bg-destructive text-on-destructive hover:bg-destructive/90",
        // White with a 1.5px ink edge.
        outline:
          "bg-card text-foreground shadow-[inset_0_0_0_1.5px_var(--foreground)] hover:bg-accent hover:text-accent-foreground",
        secondary:
          "bg-muted text-foreground hover:bg-accent hover:text-accent-foreground",
        ghost: "hover:bg-muted hover:text-foreground",
        link: "text-foreground underline underline-offset-[5px] hover:text-link-hover",
      },
      size: {
        default: "min-h-11 px-5 py-2 has-[>svg]:px-4",
        sm: "min-h-9 px-3.5 has-[>svg]:px-3",
        lg: "min-h-12 px-[22px] text-base has-[>svg]:px-5",
        xl: "min-h-[54px] px-[26px] text-base font-bold",
        icon: "size-10",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

function Button({
  className,
  variant,
  size,
  asChild = false,
  ...props
}: React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
  }) {
  const Comp = asChild ? Slot : "button"

  return (
    <Comp
      data-slot="button"
      className={cn(buttonVariants({ variant, size, className }))}
      {...props}
    />
  )
}

export { Button, buttonVariants }
