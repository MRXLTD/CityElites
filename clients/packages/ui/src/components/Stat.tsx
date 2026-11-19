import { cx } from '../cx';

export interface StatProps {
  value: string | number;
  label: string;
  /** Show the number in the accent colour. */
  highlight?: boolean;
  onClick?: () => void;
}

/** A dashboard tile: a big light number on a rounded panel. */
export function Stat({ value, label, highlight, onClick }: StatProps) {
  const body = (
    <>
      <span className="ch-caps block text-2xs text-fg-muted">{label}</span>
      <span className={cx('mt-3 block font-display text-4xl ch-head leading-none tracking-tight', highlight ? 'text-accent' : 'text-fg')}>{value}</span>
    </>
  );
  const cls = 'tap block w-full rounded-lg bg-surface p-4 text-left ring-1 ring-border';
  return onClick ? (
    <button type="button" onClick={onClick} className={cx(cls, 'outline-focus transition-transform transition-base active:scale-95 focus-visible:outline-2')}>
      {body}
    </button>
  ) : (
    <div className={cls}>{body}</div>
  );
}
