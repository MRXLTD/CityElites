import { useId, type ComponentProps, type MouseEvent, type ReactNode } from 'react';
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
  /** Laid over the field (`DateField`'s calendar). */
  children?: ReactNode;
}

/** A time: a tap or a click anywhere opens the browser's own selector (user decision 2026-12-30), where it has one. */
const openSelector = (e: MouseEvent<HTMLInputElement>) => { try { e.currentTarget.showPicker(); } catch { /* It is typed there. */ } };

/** A filled field with a leading icon, as in the original app. With a least it counts what is typed. */
export function TextField({ label, icon, hint, error, hideLabel, className, children, ...rest }: TextFieldProps) {
  const id = useId();
  const hintId = `${id}-hint`;
  const message = error ?? hint;
  const isTime = rest.type === 'time';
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
          onClick={isTime ? openSelector : undefined}
          className={cx(
            'min-w-0 flex-1 bg-transparent text-base text-fg outline-none placeholder:text-fg-subtle',
            // Over the icon and to the field's edges, so that all of it can be tapped.
            isTime && cx('-mr-4 cursor-pointer self-stretch pr-4 disabled:cursor-default', icon ? '-ml-11 pl-11' : '-ml-4 pl-4'),
          )}
          {...rest}
        />
        {children}
      </div>
      <FieldFoot id={hintId} message={message} error={Boolean(error)} count={(rest.minLength ?? 0) > 3 ? { value: String(rest.value ?? ''), min: rest.minLength, max: rest.maxLength } : null} />
    </div>
  );
}
