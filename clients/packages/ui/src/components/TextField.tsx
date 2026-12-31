import { useId, type ComponentProps } from 'react';
import { cx } from '../cx';
import { FieldFoot } from './Count';
import { Icon } from './Icon';
import type { IconName } from './icons';

export interface TextFieldProps extends Omit<ComponentProps<'input'>, 'id' | 'children'> {
  label: string;
  icon?: IconName;
  hint?: string;
  error?: string;
  /** Keep the label for screen readers only (search fields). */
  hideLabel?: boolean;
  /** A tap anywhere in it opens something (`PickerField`): its input reaches to the field's edges, over the icon. */
  opens?: boolean;
}

/** A filled field with a leading icon, as in the original app. With a least it counts what is typed. */
export function TextField({ label, icon, hint, error, hideLabel, className, opens, ...rest }: TextFieldProps) {
  const id = useId();
  const hintId = `${id}-hint`;
  const message = error ?? hint;
  return (
    <div className={cx('flex flex-col gap-1.5', className)}>
      <label htmlFor={id} className={hideLabel ? 'sr-only' : 'ch-caps px-1 text-2xs text-fg-muted'}>
        {label}
      </label>
      <div
        className={cx(
          'relative flex h-12 items-center gap-3 rounded-control bg-surface px-4 ring-1 ring-inset transition-colors transition-base focus-within:ring-2 focus-within:ring-focus',
          error ? 'ring-negative' : 'ring-border',
        )}
      >
        {icon ? <Icon name={icon} size="sm" className="text-accent" /> : null}
        <input
          id={id}
          aria-invalid={error ? true : undefined}
          aria-describedby={message ? hintId : undefined}
          placeholder={hideLabel ? label : undefined}
          className={cx(
            'min-w-0 flex-1 bg-transparent text-base text-fg outline-none placeholder:text-fg-subtle',
            opens && cx('-mr-4 self-stretch pr-4', icon ? '-ml-11 pl-11' : '-ml-4 pl-4'),
          )}
          {...rest}
        />
      </div>
      <FieldFoot id={hintId} message={message} error={Boolean(error)} count={(rest.minLength ?? 0) > 3 ? { value: String(rest.value ?? ''), min: rest.minLength, max: rest.maxLength } : null} />
    </div>
  );
}
