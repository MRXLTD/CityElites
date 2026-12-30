import type { ReactNode } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';
import type { IconName } from './icons';

/** The same four answers at the top of every invitation and booking: when, where, what they receive, what they create (user decision 2026-12-30). Two in a row. */
export function FactTiles({ children }: { children: ReactNode }) {
  return <dl className="ch-facts">{children}</dl>;
}

export interface FactTileProps {
  icon: IconName;
  label: string;
  value: ReactNode;
  /** Quieter, below the value. */
  detail?: string | null;
  /** Its own small button (Calendar, Directions), at the tile's foot. */
  action?: ReactNode;
}

export function FactTile({ icon, label, value, detail, action }: FactTileProps) {
  return (
    <div className="flex min-w-0 flex-col rounded-lg bg-surface p-4 ring-1 ring-border">
      <dt className="ch-caps flex items-center gap-2 text-2xs text-fg-muted">
        <Icon name={icon} size="sm" className="shrink-0 text-accent" />
        <span className="min-w-0 truncate">{label}</span>
      </dt>
      <dd className="mt-2.5 flex min-w-0 flex-1 flex-col">
        <span className="font-display text-lg leading-snug wrap-break-word text-fg">{value}</span>
        {detail ? <span className="mt-0.5 text-sm leading-snug wrap-break-word text-fg-muted">{detail}</span> : null}
        {action ? <span className="mt-auto pt-3 [&>*]:w-full [&>*]:justify-center">{action}</span> : null}
      </dd>
    </div>
  );
}

/** Whose it is, in one line that opens their profile; what they have earned (a brand's stars) at its end. */
export function PersonLine({ photo, name, detail, end, onOpen }: { photo: ReactNode; name: string; /** A small line below the name. */ detail?: ReactNode; end?: ReactNode; onOpen?: () => void }) {
  const body = (
    <>
      {photo}
      <span className="flex min-w-0 flex-col">
        <span className="flex min-w-0 items-center gap-3">
          <span className="truncate font-display text-lg">{name}</span>
          {onOpen ? <Icon name="chevron" size="sm" className="shrink-0 text-fg-muted" /> : null}
        </span>
        {detail ? <span className="truncate text-sm text-fg-muted">{detail}</span> : null}
      </span>
      {end ? <span className="ml-auto flex shrink-0 items-center gap-1.5 pl-3 text-sm text-fg-muted">{end}</span> : null}
    </>
  );
  const cls = 'flex w-full items-center gap-3 text-left';
  return onOpen ? <button type="button" onClick={onOpen} className={cx(cls, 'tap rounded-md outline-focus focus-visible:outline-2')}>{body}</button> : <div className={cls}>{body}</div>;
}
