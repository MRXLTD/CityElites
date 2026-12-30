import type { ReactNode } from 'react';
import { cx } from '../cx';

export interface ListRowProps {
  title: string;
  subtitle?: string;
  /** A second fact, for example the date: see `RowLines`. */
  detail?: string;
  /** A status or a day at the end of the title's line, so the lines below keep the full width. */
  tag?: ReactNode;
  leading?: ReactNode;
  trailing?: ReactNode;
  /** Makes the whole row a button. */
  onClick?: () => void;
  className?: string;
  /** A notice rather than a list's entry: every word shows, on as many lines as it takes. */
  whole?: boolean;
}

/**
 * What stands under a row's title. Phones give both facts a line of their own,
 * so a date is never cut off; wider screens join them with a dot.
 */
export function RowLines({ subtitle, detail }: Pick<ListRowProps, 'subtitle' | 'detail'>) {
  if (!subtitle && !detail) return null;
  return (
    <span className="mt-0.5 block text-sm text-fg-muted md:truncate">
      {subtitle ? <span className="block truncate md:inline">{subtitle}</span> : null}
      {subtitle && detail ? <span className="max-md:hidden"> · </span> : null}
      {detail ? <span className="block truncate md:inline">{detail}</span> : null}
    </span>
  );
}

export function ListRow({ title, subtitle, detail, tag, leading, trailing, onClick, className, whole }: ListRowProps) {
  const body = (
    <>
      {leading}
      <span className="min-w-0 flex-1 text-left">
        <span className="flex items-center gap-2">
          <span className={cx('min-w-0 flex-1 font-display text-base text-fg', whole ? 'leading-snug' : 'truncate')}>{title}</span>
          {tag}
        </span>
        {whole ? <span className="mt-1 block text-sm leading-snug text-fg-muted">{subtitle}</span> : <RowLines subtitle={subtitle} detail={detail} />}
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
