import { Slot } from '@radix-ui/react-slot';
import { cva, type VariantProps } from 'class-variance-authority';
import type { ButtonHTMLAttributes } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';

const button = cva(
  'ch-caps tap inline-flex items-center gap-3 rounded-control transition-colors transition-base outline-focus active:opacity-80 focus-visible:outline-2 focus-visible:outline-offset-2 disabled:pointer-events-none',
  {
    variants: {
      variant: {
        /** Not yet usable: solid, a darker shade of the accent (never see-through). */
        primary: 'bg-action-gradient text-action-fg shadow-glow disabled:shadow-none disabled:brightness-50',
        secondary: 'bg-transparent text-fg ring-1 ring-inset ring-border-strong hover:ring-accent disabled:text-fg-muted',
        quiet: 'bg-surface-raised text-fg disabled:text-fg-muted',
      },
      size: {
        sm: 'justify-center px-3.5 py-2 text-2xs',
        /** Top-bar buttons: the same 48px height as the bar's icon buttons. */
        bar: 'h-12 justify-center px-5 text-xs',
        /** The website's menu bar: as tall as the round menu button, wide, with small words (user decision 2026-12-26). */
        site: 'h-12 justify-center px-8 text-2xs',
        md: 'justify-center px-6 py-3.5 text-xs', lg: 'w-full justify-between px-6 py-4 text-xs' },
    },
    defaultVariants: { variant: 'primary', size: 'md' },
  },
);

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof button> {
  /** Render the child element (for example a link) with button styling. */
  asChild?: boolean;
  /** The trailing arrow. On by default for large buttons. */
  arrow?: boolean;
}

export function Button({ variant, size, asChild, arrow, className, type = 'button', children, ...rest }: ButtonProps) {
  const cls = cx(button({ variant, size }), className);
  if (asChild) return <Slot className={cls} {...rest}>{children}</Slot>;
  const showArrow = arrow ?? size === 'lg';
  return (
    <button className={cls} type={type} {...rest}>
      {children}
      {showArrow ? <Icon name="arrowUpRight" size="sm" className={variant === 'secondary' ? 'text-accent' : undefined} /> : null}
    </button>
  );
}
