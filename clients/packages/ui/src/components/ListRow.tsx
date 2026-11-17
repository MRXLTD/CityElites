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
        <span className="block truncate text-sm font-semibold text-fg">{title}</span>
        {subtitle ? <span className="block truncate text-xs text-fg-muted">{subtitle}</span> : null}
      </span>
      {trailing}
    </>
  );
  const cls = cx('flex w-full items-center gap-3 rounded-md px-4 py-3 text-fg', className);
  return onClick ? (
    <button type="button" onClick={onClick} className={cx(cls, 'outline-focus focus-visible:outline-2')}>
      {body}
    </button>
  ) : (
    <div className={cls}>{body}</div>
  );
}
