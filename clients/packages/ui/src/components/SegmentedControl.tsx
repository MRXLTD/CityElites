import * as ToggleGroup from '@radix-ui/react-toggle-group';
import { cx } from '../cx';
import { Icon } from './Icon';
import type { IconName } from './icons';

export interface SegmentedOption<T extends string> {
  value: T;
  label: string;
  icon?: IconName;
}

export interface SegmentedControlProps<T extends string> {
  value: T;
  onValueChange: (value: T) => void;
  options: readonly SegmentedOption<T>[];
  /** Accessible name for the group. */
  label: string;
  /** Stretch the segments to the full width. */
  block?: boolean;
}

/** The iOS segmented control; scrolls sideways when the options do not fit. */
export function SegmentedControl<T extends string>({ value, onValueChange, options, label, block }: SegmentedControlProps<T>) {
  return (
    <ToggleGroup.Root
      type="single"
      value={value}
      onValueChange={(v) => v && onValueChange(v as T)}
      aria-label={label}
      className={cx('tap max-w-full gap-1 overflow-x-auto rounded-pill bg-surface p-1 ring-1 ring-border', block ? 'flex' : 'inline-flex')}
    >
      {options.map((o) => (
        <ToggleGroup.Item
          key={o.value}
          value={o.value}
          className={cx(
            'ch-caps flex shrink-0 items-center justify-center gap-1.5 whitespace-nowrap rounded-pill px-4 py-2 text-2xs text-fg-muted outline-focus transition-colors transition-base hover:text-fg focus-visible:outline-2 data-[state=on]:bg-action-gradient data-[state=on]:text-action-fg data-[state=on]:shadow-sm',
            block && 'flex-1',
          )}
        >
          {o.icon ? <Icon name={o.icon} size="sm" /> : null}
          {o.label}
        </ToggleGroup.Item>
      ))}
    </ToggleGroup.Root>
  );
}
