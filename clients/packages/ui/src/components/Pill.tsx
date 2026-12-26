import { cva, type VariantProps } from 'class-variance-authority';
import type { HTMLAttributes } from 'react';
import { cx } from '../cx';

const pill = cva('ch-caps inline-flex items-center whitespace-nowrap rounded-control', {
  variants: {
    /** `bar` matches the top bar's 48px buttons (status pills there). */
    size: { sm: 'px-2.5 py-1 text-2xs', bar: 'h-12 px-4 text-xs' },
    tone: {
      neutral: 'bg-surface-raised text-fg',
      accent: 'bg-accent-soft text-accent',
      /** Brighter than the neutral pills (a status beside niche tags). */
      muted: 'bg-fg/20 text-fg',
      /** How something stands (a booking, an invitation): the same glass as a photo's quiet label (user decision 2026-12-26). */
      status: 'glass text-fg ring-1 ring-border',
      /** The same for City Elite alone, with the crown. */
      elite: 'glass text-accent ring-1 ring-border',
      positive: 'bg-surface-raised text-positive',
      negative: 'bg-surface-raised text-negative',
      warning: 'bg-surface-raised text-warning',
    },
  },
  defaultVariants: { tone: 'neutral', size: 'sm' },
});

export interface PillProps extends HTMLAttributes<HTMLSpanElement>, VariantProps<typeof pill> {}

export function Pill({ tone, size, className, ...rest }: PillProps) {
  return <span className={cx(pill({ tone, size }), className)} {...rest} />;
}
