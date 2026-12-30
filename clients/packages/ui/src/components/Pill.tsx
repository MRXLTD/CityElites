import { cva, type VariantProps } from 'class-variance-authority';
import type { HTMLAttributes } from 'react';
import { cx } from '../cx';

/** How something stands, always on glass (user decision 2026-12-30): waits = orange, agreed = green, accent = delivered, `bright` = done, off = red, `neutral` = over, faded, `brand` = our own lime whatever the accent (New). */
export const glassTones = {
  warning: 'glass glass-tone-warning',
  accent: 'glass glass-tone-accent',
  positive: 'glass glass-tone-positive',
  negative: 'glass glass-tone-negative',
  /** Why it is here, on Home: no status, so no colour. */
  plain: 'glass text-fg ring-1 ring-border',
  neutral: 'glass text-fg/65 ring-1 ring-border',
  brand: 'glass glass-tone-brand',
} as const;

export type StatusTone = keyof typeof glassTones;

const pill = cva('ch-caps inline-flex items-center whitespace-nowrap rounded-control', {
  variants: {
    /** `bar` matches the top bar's 48px buttons: a status there never has a colour, only small tags do (user decision 2026-12-30). */
    size: { sm: 'px-2.5 py-1 text-2xs', bar: 'h-12 px-4 text-xs' },
    tone: {
      neutral: 'bg-surface-raised text-fg',
      accent: 'bg-accent-soft text-accent',
      /** Something off a price: it has to be seen. */
      solid: 'bg-action text-action-fg',
      /** Brighter than the neutral pills (a status beside niche tags). */
      muted: 'bg-fg/20 text-fg',
      /** How something stands (a booking, an invitation): the same glass as a photo's quiet label (user decision 2026-12-26). */
      status: 'glass text-fg ring-1 ring-border',
      /** The same for City Elite alone, with the crown: our own lime. */
      eliteQuiet: 'bg-surface-raised text-elite',
      /** On glass. */
      elite: 'glass text-elite ring-1 ring-border',
      positive: 'bg-surface-raised text-positive',
      negative: 'bg-surface-raised text-negative',
      warning: 'bg-surface-raised text-warning',
    },
  },
  defaultVariants: { tone: 'neutral', size: 'sm' },
});

export interface PillProps extends HTMLAttributes<HTMLSpanElement>, VariantProps<typeof pill> {
  /** With `tone="status"`: in which colour. */
  state?: StatusTone;
}

export function Pill({ tone, size, state, className, ...rest }: PillProps) {
  return <span className={cx(pill({ tone: state ? null : tone, size }), state && glassTones[state], className)} {...rest} />;
}
