import * as ToggleGroup from '@radix-ui/react-toggle-group';
import { useEffect, useRef } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';
import type { IconName } from './icons';

export interface SegmentedOption<T extends string> {
  value: T;
  label: string;
  icon?: IconName;
  /** Shown as a round bubble when above zero. */
  count?: number;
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

/** The iOS segmented control, 2rem high everywhere (user decision 2026-12-26); scrolls sideways when the options do not fit. */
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
      className={cx('tap no-scrollbar relative max-w-full gap-1 overflow-x-auto rounded-control bg-surface p-1 ring-1 ring-border', block ? 'flex' : 'inline-flex')}
    >
      {options.map((o) => (
        <ToggleGroup.Item
          key={o.value}
          value={o.value}
          disabled={o.locked}
          className={cx(
            'group ch-caps flex shrink-0 items-center justify-center gap-1.5 whitespace-nowrap rounded-control py-1 text-2xs text-fg-muted outline-focus transition-colors transition-base hover:text-fg focus-visible:outline-2 data-[state=on]:bg-action-gradient data-[state=on]:text-action-fg data-[state=on]:shadow-sm',
            // Shared across the width, but never narrower than the words: then the control scrolls.
            block ? 'min-w-fit flex-1 px-2' : 'px-4',
            iconsOnPhones && 'max-md:px-0',
            o.locked && 'cursor-not-allowed opacity-45 hover:text-fg-muted',
          )}
        >
          {o.icon ? <Icon name={o.icon} size="sm" /> : null}
          {iconsOnPhones && o.icon ? <span className="max-md:sr-only">{o.label}</span> : o.label}
          {o.count && o.count > 0 ? (
            <span
              aria-label={o.countLabel}
              className="-my-1 ml-0.5 flex h-5 min-w-5 items-center justify-center rounded-round bg-action-gradient px-1.5 text-2xs leading-none tracking-normal text-action-fg group-data-[state=on]:bg-none group-data-[state=on]:bg-action-fg group-data-[state=on]:text-action"
            >
              {o.count > 99 ? '99+' : o.count}
            </span>
          ) : null}
        </ToggleGroup.Item>
      ))}
    </ToggleGroup.Root>
  );
}
