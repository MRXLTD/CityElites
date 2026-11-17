import * as RadixSwitch from '@radix-ui/react-switch';

export interface SwitchProps {
  checked: boolean;
  onCheckedChange: (checked: boolean) => void;
  /** Accessible name. */
  label: string;
  id?: string;
}

export function Switch({ checked, onCheckedChange, label, id }: SwitchProps) {
  return (
    <RadixSwitch.Root
      id={id}
      aria-label={label}
      checked={checked}
      onCheckedChange={onCheckedChange}
      className="relative h-7 w-12 shrink-0 rounded-pill bg-surface-raised outline-focus transition-colors transition-base focus-visible:outline-2 focus-visible:outline-offset-2 data-[state=checked]:bg-action-gradient"
    >
      <RadixSwitch.Thumb className="block size-5 translate-x-1 rounded-pill bg-fg transition-transform transition-base data-[state=checked]:translate-x-6 data-[state=checked]:bg-action-fg" />
    </RadixSwitch.Root>
  );
}
