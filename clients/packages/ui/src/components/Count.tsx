import { cx } from '../cx';
import { Icon } from './Icon';

/**
 * How much is typed (user decision 2026-12-30): of the least that is needed,
 * "12/30", with a tick once it is enough, or of the most there may be. So
 * nobody learns at the end of a form that something is too short.
 */
export function Count({ value, min = 0, max }: { value: string; min?: number; max?: number }) {
  // As the server counts: without spaces at either end when it has to be enough.
  const typed = min ? value.trim().length : value.length;
  // Near the most, that is what matters.
  const full = max !== undefined && value.length >= max * 0.9;
  const enough = min > 0 && typed >= min;
  return (
    <span aria-hidden="true" className="flex shrink-0 items-center gap-1 text-xs tabular-nums text-fg-muted">
      {enough && !full ? <Icon name="check" size="xs" className="text-accent" /> : null}
      {full || !min ? `${value.length}/${max}` : `${typed}/${min}`}
    </span>
  );
}

/** Below a field: what to know about it, and how much is typed. */
export function FieldFoot({ id, message, error, count, className }: { id: string; message?: string; error?: boolean; count?: { value: string; min?: number; max?: number } | null; className?: string }) {
  if (!message && !count) return null;
  return (
    <div className={cx('flex justify-between gap-3 px-1', className)}>
      {message ? <p id={id} className={cx('min-w-0 text-xs', error ? 'text-negative' : 'text-fg-muted')}>{message}</p> : <span />}
      {count ? <Count {...count} /> : null}
    </div>
  );
}
