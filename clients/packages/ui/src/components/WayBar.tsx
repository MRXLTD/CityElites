import { cx } from '../cx';

/** From one name to the next, without a number (user decision 2026-12-30): `share` is 0 to 100. */
export function WayBar({ from, to, share, label, className }: { from: string; to: string; share: number; /** For screen readers: "On your way to Club". */ label: string; className?: string }) {
  return (
    <div className={cx('flex flex-col gap-2.5', className)}>
      <div aria-hidden="true" className="ch-caps flex justify-between gap-3 text-2xs">
        <span className="text-fg">{from}</span>
        <span className="text-fg-muted">{to}</span>
      </div>
      <div role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={share} className="ch-way rounded-pill" style={{ '--ch-way': `${share}%` } as React.CSSProperties}>
        <span className="rounded-pill bg-action" />
      </div>
    </div>
  );
}
