import { useId, useState, type ReactNode } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';

export interface FoldRow {
  key: string;
  title: string;
  /** The short answer, at the end of the line. */
  value?: string;
  /** What unfolds below it; without it the row only says its value. */
  body?: ReactNode;
}

/** The smaller things, one line each on one surface; what has more to say unfolds in place. */
export function FoldRows({ rows }: { rows: readonly FoldRow[] }) {
  const id = useId();
  const [open, setOpen] = useState<ReadonlySet<string>>(new Set());
  if (!rows.length) return null;
  const flip = (key: string) => setOpen((had) => { const next = new Set(had); if (!next.delete(key)) next.add(key); return next; });
  return (
    <div className="divide-y divide-border rounded-lg bg-surface px-4 ring-1 ring-border">
      {rows.map(({ key, title, value, body }) => {
        const shown = open.has(key);
        const line = (
          <>
            <span className="text-base text-fg">{title}</span>
            <span className="min-w-0 flex-1 text-right text-sm text-fg-muted">{value}</span>
            {body ? <Icon name="chevron" size="sm" className={cx('shrink-0 text-fg-muted transition-transform transition-base', shown ? '-rotate-90' : 'rotate-90')} /> : null}
          </>
        );
        const cls = 'flex min-h-14 w-full items-center gap-3 py-3 text-left';
        return (
          <div key={key}>
            {body ? (
              <>
                <button type="button" id={`${id}-${key}-q`} aria-expanded={shown} aria-controls={`${id}-${key}-a`} onClick={() => flip(key)} className={cx(cls, 'tap outline-focus focus-visible:outline-2')}>
                  {line}
                </button>
                {/* Closed: unreachable by keyboard and unread. */}
                <div id={`${id}-${key}-a`} role="region" aria-labelledby={`${id}-${key}-q`} inert={!shown} data-open={shown || undefined} className="ch-fold">
                  <div>
                    <div className="pb-4 leading-relaxed text-fg-muted">{body}</div>
                  </div>
                </div>
              </>
            ) : (
              <div className={cls}>{line}</div>
            )}
          </div>
        );
      })}
    </div>
  );
}
