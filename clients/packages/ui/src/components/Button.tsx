import { Slot } from '@radix-ui/react-slot';
import { cva, type VariantProps } from 'class-variance-authority';
import type { ButtonHTMLAttributes } from 'react';
import { cx } from '../cx';

const button = cva(
  'inline-flex items-center justify-center gap-2 rounded-pill font-semibold transition-colors transition-base outline-focus focus-visible:outline-2 focus-visible:outline-offset-2 disabled:pointer-events-none disabled:opacity-50',
  {
    variants: {
      variant: {
        primary: 'bg-action-gradient text-action-fg shadow-glow',
        secondary: 'bg-transparent text-fg ring-1 ring-inset ring-border-strong',
        quiet: 'bg-surface-raised text-fg',
      },
      size: { sm: 'px-4 py-2 text-xs', md: 'px-5 py-3 text-sm', lg: 'w-full px-5 py-4 text-base' },
    },
    defaultVariants: { variant: 'primary', size: 'md' },
  },
);

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof button> {
  /** Render the child element (for example a link) with button styling. */
  asChild?: boolean;
}

export function Button({ variant, size, asChild, className, type = 'button', ...rest }: ButtonProps) {
  const Comp = asChild ? Slot : 'button';
  return <Comp className={cx(button({ variant, size }), className)} type={asChild ? undefined : type} {...rest} />;
}
