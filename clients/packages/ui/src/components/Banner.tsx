import type { ReactNode } from 'react';
import { cx } from '../cx';

export interface BannerProps {
  /**
   * A card in the colour of what it says (user decision 2026-12-30). `notice`: good news, in our
   * own lime whatever the accent. `warning`, orange: something to answer or to know before going
   * on. `neutral`, grey: how it is. `negative`, red: an error.
   */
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
        'rounded-lg px-4 py-3.5 text-sm font-medium',
        tone === 'negative' && 'ch-tint text-negative',
        tone === 'warning' && 'ch-tint text-warning',
        tone === 'neutral' && 'bg-surface-raised text-fg-muted',
        tone === 'notice' && 'ch-notice',
        className,
      )}
    >
      {children}
    </div>
  );
}
