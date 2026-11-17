export interface ProgressProps {
  /** 0 to 100. */
  value: number;
  /** Accessible name. */
  label: string;
}

export function Progress({ value, label }: ProgressProps) {
  const v = Math.min(100, Math.max(0, value));
  return (
    <div
      role="progressbar"
      aria-label={label}
      aria-valuemin={0}
      aria-valuemax={100}
      aria-valuenow={v}
      className="h-1.5 w-full overflow-hidden rounded-pill bg-surface-raised"
    >
      <div className="h-full rounded-pill bg-action-gradient" style={{ width: `${v}%` }} />
    </div>
  );
}
