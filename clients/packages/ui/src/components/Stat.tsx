import { cx } from '../cx';

export interface StatProps {
  value: string | number;
  label: string;
  /** Show the number in the accent colour. */
  highlight?: boolean;
  onClick?: () => void;
  /** Smaller (Home's four tiles, user decision 2026-12-18). */
  size?: 'sm';
}

/** A dashboard tile: a big light number on a rounded panel. */
export function Stat({ value, label, highlight, onClick, size }: StatProps) {
  const body = (
    <>
      <span className="ch-caps block text-2xs text-fg-muted">{label}</span>
      <span className={cx(size === 'sm' ? 'mt-1.5 text-2xl md:text-3xl' : 'mt-3 text-4xl', 'block font-display ch-head leading-none tracking-tight', highlight ? 'text-accent' : 'text-fg')}>{value}</span>
    </>
  );
  const cls = cx('tap block w-full rounded-lg bg-surface text-left ring-1 ring-border', size === 'sm' ? 'px-4 py-3' : 'p-4');
  return onClick ? (
    <button type="button" onClick={onClick} className={cx(cls, 'outline-focus transition-transform transition-base active:scale-95 focus-visible:outline-2')}>
      {body}
    </button>
  ) : (
    <div className={cls}>{body}</div>
  );
}
