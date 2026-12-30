import * as ToggleGroup from '@radix-ui/react-toggle-group';
import { Icon } from './Icon';
import type { IconName } from './icons';

export interface ViewSwitchProps<T extends string> {
  value: T;
  onValueChange: (value: T) => void;
  /** The label is for screen readers and the pointer's hint: only the icon is seen. */
  options: readonly { value: T; label: string; icon: IconName }[];
  /** Accessible name for the group. */
  label: string;
}

/** Ways to show the same list, as round icon buttons beside a title (Discover's grid and list, user decision 2026-12-30). */
export function ViewSwitch<T extends string>({ value, onValueChange, options, label }: ViewSwitchProps<T>) {
  return (
    <ToggleGroup.Root type="single" value={value} onValueChange={(v) => v && onValueChange(v as T)} aria-label={label} className="flex shrink-0 gap-2">
      {options.map((o) => (
        <ToggleGroup.Item
          key={o.value}
          value={o.value}
          aria-label={o.label}
          title={o.label}
          className="tap flex size-10 items-center justify-center rounded-round bg-surface text-fg ring-1 ring-border outline-focus transition-all transition-base active:scale-95 focus-visible:outline-2 data-[state=on]:bg-action data-[state=on]:text-action-fg data-[state=on]:ring-transparent"
        >
          <Icon name={o.icon} />
        </ToggleGroup.Item>
      ))}
    </ToggleGroup.Root>
  );
}
