import * as RadixSwitch from '@radix-ui/react-switch';

export interface SwitchProps {
  checked: boolean;
  onCheckedChange: (checked: boolean) => void;
  /** Accessible name. */
  label: string;
  id?: string;
  disabled?: boolean;
}

/** The iOS switch. */
export function Switch({ checked, onCheckedChange, label, id, disabled }: SwitchProps) {
  return (
    <RadixSwitch.Root
      id={id}
      aria-label={label}
      checked={checked}
      onCheckedChange={onCheckedChange}
      disabled={disabled}
      className="tap relative h-6 w-12 shrink-0 rounded-pill bg-surface-raised ring-1 ring-inset ring-border outline-focus disabled:opacity-50 transition-colors transition-base focus-visible:outline-2 focus-visible:outline-offset-2 data-[state=checked]:bg-action-gradient"
    >
      <RadixSwitch.Thumb className="block h-5 w-6 translate-x-0.5 translate-y-0.5 rounded-pill bg-fg shadow-md transition-transform transition-base data-[state=checked]:translate-x-5.5 data-[state=checked]:bg-action-fg" />
    </RadixSwitch.Root>
  );
}
