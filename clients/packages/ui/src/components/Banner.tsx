import type { ReactNode } from 'react';
import { cx } from '../cx';

export interface BannerProps {
  tone?: 'negative' | 'warning' | 'positive' | 'accent' | 'neutral';
  children: ReactNode;
  className?: string;
}

/** An inline, persistent message. Toasts disappear; this does not. */
export function Banner({ tone = 'negative', children, className }: BannerProps) {
  return (
    <div
      role={tone === 'negative' ? 'alert' : 'status'}
      className={cx(
        'rounded-md px-4 py-3 text-sm font-medium',
        tone === 'negative' && 'bg-surface-raised text-negative',
        tone === 'warning' && 'bg-surface-raised text-warning',
        tone === 'positive' && 'bg-surface-raised text-positive',
        tone === 'neutral' && 'bg-surface-raised text-fg-muted',
        tone === 'accent' && 'bg-accent-soft text-accent',
        className,
      )}
    >
      {children}
    </div>
  );
}
