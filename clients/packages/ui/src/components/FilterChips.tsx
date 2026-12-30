import { useEffect, useRef, type ReactNode } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';

export interface FilterChipsProps<T extends string> {
  /** Names the row. */
  label: string;
  value: T;
  onValueChange: (value: T) => void;
  options: readonly { value: T; label: string }[];
  /** Something that stands before them in the same row (the order in Discover). */
  before?: ReactNode;
  /** From desktop up they wrap instead of scrolling. */
  wraps?: boolean;
  className?: string;
}

/** One of several, as a row of pills as high as the tabs; phones swipe along it, from edge to edge. */
export function FilterChips<T extends string>({ label, value, onValueChange, options, before, wraps, className }: FilterChipsProps<T>) {
  const row = useRef<HTMLDivElement>(null);
  // The chosen one stays in sight (only the row moves, never the page).
  useEffect(() => {
    const el = row.current;
    const on = el?.querySelector<HTMLElement>('[aria-pressed=true]');
    if (!el || !on) return;
    if (on.offsetLeft < el.scrollLeft || on.offsetLeft + on.offsetWidth > el.scrollLeft + el.clientWidth) el.scrollTo({ left: on.offsetLeft - (el.clientWidth - on.offsetWidth) / 2 });
  }, [value]);
  return (
    <div ref={row} role="group" aria-label={label} className={cx('tap no-scrollbar relative -mx-5 flex gap-2 overflow-x-auto px-5 py-px md:-mx-8 md:px-8', wraps && 'lg:mx-0 lg:flex-wrap lg:px-0', className)}>
      {before}
      {options.map((o) => (
        <button
          key={o.value}
          type="button"
          aria-pressed={value === o.value}
          onClick={() => onValueChange(o.value)}
          className={cx(
            'ch-caps h-8 shrink-0 rounded-control px-4 text-2xs outline-focus ring-1 transition-colors transition-base active:scale-95 focus-visible:outline-2',
            value === o.value ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border',
          )}
        >
          {o.label}
        </button>
      ))}
    </div>
  );
}

/** One of a few, as a pill that says which and opens the device's own small menu (the order in Discover). */
export function ChipSelect<T extends string>({ label, value, onValueChange, options }: { label: string; value: T; onValueChange: (value: T) => void; options: readonly { value: T; label: string }[] }) {
  return (
    <span className="relative flex h-8 shrink-0 items-center rounded-control bg-fg text-bg has-focus-visible:outline-2 has-focus-visible:outline-focus has-focus-visible:outline-offset-2">
      <span aria-hidden="true" className="ch-caps flex items-center gap-1.5 pl-4 pr-3 text-2xs">
        {options.find((o) => o.value === value)?.label}
        <Icon name="chevron" size="xs" className="rotate-90" />
      </span>
      <select aria-label={label} value={value} onChange={(e) => onValueChange(e.target.value as T)} className="absolute inset-0 w-full cursor-pointer appearance-none bg-surface text-base text-fg opacity-0">
        {options.map((o) => (
          <option key={o.value} value={o.value}>{o.label}</option>
        ))}
      </select>
    </span>
  );
}
