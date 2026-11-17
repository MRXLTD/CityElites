import * as ToggleGroup from '@radix-ui/react-toggle-group';

export interface SegmentedOption<T extends string> {
  value: T;
  label: string;
}

export interface SegmentedControlProps<T extends string> {
  value: T;
  onValueChange: (value: T) => void;
  options: readonly SegmentedOption<T>[];
  /** Accessible name for the group. */
  label: string;
}

export function SegmentedControl<T extends string>({ value, onValueChange, options, label }: SegmentedControlProps<T>) {
  return (
    <ToggleGroup.Root
      type="single"
      value={value}
      onValueChange={(v) => v && onValueChange(v as T)}
      aria-label={label}
      className="inline-flex gap-1 rounded-pill bg-surface-raised p-1"
    >
      {options.map((o) => (
        <ToggleGroup.Item
          key={o.value}
          value={o.value}
          className="rounded-pill px-4 py-2 text-sm font-semibold text-fg-muted outline-focus transition-colors transition-base focus-visible:outline-2 data-[state=on]:bg-fg data-[state=on]:text-bg"
        >
          {o.label}
        </ToggleGroup.Item>
      ))}
    </ToggleGroup.Root>
  );
}
