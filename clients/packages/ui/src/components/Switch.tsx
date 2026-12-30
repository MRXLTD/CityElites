import * as RadixSwitch from '@radix-ui/react-switch';

export interface SwitchProps {
  checked: boolean;
  onCheckedChange: (checked: boolean) => void;
  /** Accessible name. */
  label: string;
  id?: string;
  disabled?: boolean;
}

/** The iOS switch, in the system's green whatever the accent (user decision 2026-12-30). */
export function Switch({ checked, onCheckedChange, label, id, disabled }: SwitchProps) {
  return (
    <RadixSwitch.Root
      id={id}
      aria-label={label}
      checked={checked}
      onCheckedChange={onCheckedChange}
      disabled={disabled}
      className="tap relative inline-flex h-6 w-12 shrink-0 items-center rounded-pill bg-surface-raised px-1 ring-1 ring-inset ring-border-strong outline-focus disabled:opacity-50 transition-colors transition-base focus-visible:outline-2 focus-visible:outline-offset-2 data-[state=checked]:bg-switch-on data-[state=checked]:ring-transparent"
    >
      {/* An even 4px inset all round; the thumb travels the inner width (40px track − 20px thumb). */}
      <RadixSwitch.Thumb className="block h-4 w-5 rounded-pill bg-fg-muted transition-transform transition-base data-[state=checked]:translate-x-5 data-[state=checked]:bg-on-photo" />
    </RadixSwitch.Root>
  );
}
