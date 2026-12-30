import { cva, type VariantProps } from 'class-variance-authority';
import type { HTMLAttributes } from 'react';
import { cx } from '../cx';

const card = cva('rounded-lg', {
  variants: {
    tone: {
      solid: 'bg-surface text-fg shadow-sm ring-1 ring-border',
      glass: 'glass text-fg ring-1 ring-border',
      raised: 'bg-surface-raised text-fg',
      /** Something waits for an answer: orange, as the notices are. */
      warning: 'ch-warn text-fg',
      /** iOS inset grouped list: rows on hairlines inside one rounded panel. */
      list: 'divide-y divide-border overflow-hidden bg-surface text-fg ring-1 ring-border',
    },
    padding: { none: '', md: 'p-5', lg: 'p-6' },
  },
  defaultVariants: { tone: 'solid', padding: 'md' },
});

export interface CardProps extends HTMLAttributes<HTMLDivElement>, VariantProps<typeof card> {}

export function Card({ tone, padding, className, ...rest }: CardProps) {
  return <div className={cx(card({ tone, padding }), className)} {...rest} />;
}
