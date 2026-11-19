import type { ReactNode } from 'react';
import { cx } from '../cx';

export interface ListRowProps {
  title: string;
  subtitle?: string;
  leading?: ReactNode;
  trailing?: ReactNode;
  /** Makes the whole row a button. */
  onClick?: () => void;
  className?: string;
}

export function ListRow({ title, subtitle, leading, trailing, onClick, className }: ListRowProps) {
  const body = (
    <>
      {leading}
      <span className="min-w-0 flex-1 text-left">
        <span className="block truncate font-display text-base text-fg">{title}</span>
        {subtitle ? <span className="mt-0.5 block truncate text-sm text-fg-muted">{subtitle}</span> : null}
      </span>
      {trailing}
    </>
  );
  const cls = cx('flex min-h-14 w-full items-center gap-3 px-4 py-3 text-fg', className);
  return onClick ? (
    <button type="button" onClick={onClick} className={cx(cls, 'tap outline-focus transition-colors transition-base hover:bg-surface-raised active:bg-surface-raised focus-visible:outline-2')}>
      {body}
    </button>
  ) : (
    <div className={cls}>{body}</div>
  );
}
