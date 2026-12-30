import { cx } from '../cx';

/** How many are new or wait: white digits in a red bubble, the same everywhere (user decisions 2026-12-26 and 30). */
export function RedCount({ count, label, className }: { count: number; /** Said in words where nothing else says it. */ label?: string; className?: string }) {
  if (count <= 0) return null;
  return (
    <span
      role={label ? 'img' : undefined}
      aria-label={label}
      aria-hidden={label ? undefined : true}
      className={cx('flex h-5 min-w-5 shrink-0 items-center justify-center rounded-round bg-badge px-1.5 font-sans text-2xs font-semibold leading-none tracking-normal tabular-nums text-on-photo', className)}
    >
      {count > 99 ? '99+' : count}
    </span>
  );
}
