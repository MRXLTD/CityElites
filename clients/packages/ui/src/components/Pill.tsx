import { cva, type VariantProps } from 'class-variance-authority';
import type { HTMLAttributes } from 'react';
import { cx } from '../cx';

const pill = cva('ch-caps inline-flex items-center whitespace-nowrap rounded-control px-2.5 py-1 text-2xs', {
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
