import { useId, type ComponentProps, type ReactNode } from 'react';
import { cx } from '../cx';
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

/** A filled field with a leading icon, as in the original app. */
export function TextField({ label, icon, hint, error, hideLabel, className, children, ...rest }: TextFieldProps) {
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
          className="min-w-0 flex-1 bg-transparent text-base text-fg outline-none placeholder:text-fg-subtle"
          {...rest}
        />
        {children}
      </div>
      {message ? (
        <p id={hintId} className={cx('px-1 text-xs', error ? 'text-negative' : 'text-fg-muted')}>
          {message}
        </p>
      ) : null}
    </div>
  );
}
