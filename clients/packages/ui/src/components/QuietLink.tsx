import type { ReactNode } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';

/** A small way out at the foot of a page (Log out, Leave, Report): in the middle, with a small arrow, all alike (user decision 2026-12-30). `className` puts it elsewhere. */
export function QuietLink({ onClick, disabled, className, children }: { onClick: () => void; disabled?: boolean; className?: string; children: ReactNode }) {
  return (
    <button type="button" onClick={onClick} disabled={disabled} className={cx('tap inline-flex items-center gap-1.5 py-2 text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2', className ?? 'self-center')}>
      {children}
      <Icon name="chevron" size="xs" />
    </button>
  );
}
