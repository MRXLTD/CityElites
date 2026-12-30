import { cx } from '../cx';
import { Icon } from './Icon';

/** One of several things that can be ticked (the kinds of notices). A single yes or no is a `Switch`. */
export function Checkbox({ checked, onCheckedChange, label, disabled }: { checked: boolean; onCheckedChange: (checked: boolean) => void; /** Accessible name. */ label: string; disabled?: boolean }) {
  return (
    <button
      type="button"
      role="checkbox"
      aria-checked={checked}
      aria-label={label}
      disabled={disabled}
      onClick={() => onCheckedChange(!checked)}
      className="tap group flex size-11 shrink-0 items-center justify-center rounded-md outline-focus focus-visible:outline-2 disabled:opacity-50"
    >
      <span className={cx('flex size-6 items-center justify-center rounded-sm transition-colors transition-base', checked ? 'bg-action-gradient text-action-fg' : 'ring-1 ring-inset ring-border-strong')}>
        {checked ? <Icon name="check" size="sm" /> : null}
      </span>
    </button>
  );
}
