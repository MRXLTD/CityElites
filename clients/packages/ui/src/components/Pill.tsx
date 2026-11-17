import { cva, type VariantProps } from 'class-variance-authority';
import type { HTMLAttributes } from 'react';
import { cx } from '../cx';

const pill = cva('inline-flex items-center rounded-pill px-3 py-1 text-xs font-semibold', {
  variants: {
    tone: {
      neutral: 'bg-surface-raised text-fg',
      accent: 'bg-accent-soft text-accent',
      positive: 'bg-surface-raised text-positive',
      negative: 'bg-surface-raised text-negative',
      warning: 'bg-surface-raised text-warning',
    },
  },
  defaultVariants: { tone: 'neutral' },
});

export interface PillProps extends HTMLAttributes<HTMLSpanElement>, VariantProps<typeof pill> {}

export function Pill({ tone, className, ...rest }: PillProps) {
  return <span className={cx(pill({ tone }), className)} {...rest} />;
}
