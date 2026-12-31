import * as ToggleGroup from '@radix-ui/react-toggle-group';
import { useEffect, useRef } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';
import { RedCount } from './RedCount';
import type { IconName } from './icons';

export interface SegmentedOption<T extends string> {
  value: T;
  label: string;
  /** What phones show in its place, a sign; its name stays for screen readers. */
  short?: string;
  icon?: IconName;
  /** Shown as a round bubble when above zero. */
  count?: number;
  /** The count waits for the member: red, as everywhere (user decision 2026-12-30). */
  alert?: boolean;
  /** Accessible wording of the count, e.g. "3 waiting". */
  countLabel?: string;
  /** Dimmed and not selectable (not unlocked yet). */
  locked?: boolean;
}

export interface SegmentedControlProps<T extends string> {
  value: T;
  onValueChange: (value: T) => void;
  options: readonly SegmentedOption<T>[];
  /** Accessible name for the group. */
  label: string;
  /** Stretch the segments to the full width. */
  block?: boolean;
  /** Phones show only the icons (the label stays for screen readers); labels from tablets up. */
  iconsOnPhones?: boolean;
}

/** The iOS segmented control, 2rem high everywhere (user decision 2026-12-26); scrolls sideways when the options do not fit. Neutral like Apple's own at every size, never the accent (user decision 2026-12-30). */
export function SegmentedControl<T extends string>({ value, onValueChange, options, label, block, iconsOnPhones }: SegmentedControlProps<T>) {
  const root = useRef<HTMLDivElement>(null);
  // The open segment stays in sight when the options scroll (only the control moves, never the page).
  useEffect(() => {
    const el = root.current;
    const on = el?.querySelector<HTMLElement>('[data-state=on]');
    if (el && on) el.scrollTo({ left: on.offsetLeft - (el.clientWidth - on.offsetWidth) / 2 });
  }, [value]);

  return (
    <ToggleGroup.Root
      ref={root}
      type="single"
      value={value}
      onValueChange={(v) => v && onValueChange(v as T)}
      aria-label={label}
      className={cx('tap no-scrollbar relative max-w-full gap-1 overflow-x-auto rounded-control ch-slider p-1', block ? 'flex' : 'inline-flex')}
    >
      {options.map((o) => (
        <ToggleGroup.Item
          key={o.value}
          value={o.value}
          disabled={o.locked}
          className={cx(
            'flex shrink-0 items-center justify-center gap-1.5 whitespace-nowrap rounded-control py-0.5 text-sm font-medium text-fg outline-focus transition-colors transition-base focus-visible:outline-2 ch-thumb',
            // Shared across the width, but never narrower than the words: then the control scrolls.
            block ? 'min-w-fit flex-1 px-2' : 'px-4',
            iconsOnPhones && 'max-md:px-0',
            o.short && 'max-md:min-w-10 max-md:px-2',
            o.locked && 'cursor-not-allowed opacity-45',
          )}
        >
          {o.icon ? <Icon name={o.icon} size="sm" /> : null}
          {o.short ? <span aria-hidden="true" className="md:hidden">{o.short}</span> : null}
          {(iconsOnPhones && o.icon) || o.short ? <span className="max-md:sr-only">{o.label}</span> : o.label}
          {o.count && o.alert ? (
            <RedCount count={o.count} label={o.countLabel} className="-my-1 ml-0.5" />
          ) : o.count && o.count > 0 ? (
            <span
              aria-label={o.countLabel}
              className="ch-count -my-1 ml-0.5 flex h-5 min-w-5 items-center justify-center rounded-round px-1.5 text-2xs leading-none"
            >
              {o.count > 99 ? '99+' : o.count}
            </span>
          ) : null}
        </ToggleGroup.Item>
      ))}
    </ToggleGroup.Root>
  );
}
