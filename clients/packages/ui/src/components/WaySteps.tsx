import { cx } from '../cx';

/**
 * The whole way from the first name to the last (user decision 2026-12-30), without a number:
 * what is behind is full, the one ahead (`to`) as full as they have come, 0 to 100 (`share`).
 */
export function WaySteps({ steps, from, to, share, label, className }: { steps: readonly string[]; from: string; to: string; share: number; /** For screen readers: "On your way to Club". */ label: string; className?: string }) {
  const next = steps.indexOf(to);
  return (
    <div role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={share} className={cx('grid grid-cols-4 gap-1.5', className)}>
      {steps.map((name, i) => {
        const full = i < next ? 100 : i === next ? share : 0;
        return (
          <div key={name} aria-hidden="true" className="flex min-w-0 flex-col gap-2">
            <span className="ch-way rounded-pill" style={{ '--ch-way': `${full}%` } as React.CSSProperties}>
              {full ? <span className="rounded-pill bg-action" /> : null}
            </span>
            <span className={cx('ch-caps ch-caps-tight whitespace-nowrap text-2xs', name === from ? 'text-fg' : 'text-fg-muted')}>{name}</span>
          </div>
        );
      })}
    </div>
  );
}
