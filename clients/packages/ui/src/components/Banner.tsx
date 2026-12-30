import type { ReactNode } from 'react';
import { cx } from '../cx';

export interface BannerProps {
  /** `notice`: good news and whatever is no problem, in our own lime whatever the accent. */
  tone?: 'negative' | 'warning' | 'notice' | 'neutral';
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
        tone === 'neutral' && 'bg-surface-raised text-fg-muted',
        tone === 'notice' && 'ch-notice',
        className,
      )}
    >
      {children}
    </div>
  );
}
