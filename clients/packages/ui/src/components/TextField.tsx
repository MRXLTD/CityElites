import { useId, type InputHTMLAttributes } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';
import type { IconName } from './icons';

export interface TextFieldProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'id'> {
  label: string;
  icon?: IconName;
  hint?: string;
  error?: string;
}

export function TextField({ label, icon, hint, error, className, ...rest }: TextFieldProps) {
  const id = useId();
  const hintId = `${id}-hint`;
  const message = error ?? hint;
  return (
    <div className={cx('flex flex-col gap-2', className)}>
      <label htmlFor={id} className="text-xs font-semibold uppercase tracking-widest text-fg-muted">
        {label}
      </label>
      <div className="flex h-14 items-center gap-3 rounded-md bg-surface px-4 ring-1 ring-inset ring-border-strong focus-within:ring-2 focus-within:ring-focus">
        {icon ? <Icon name={icon} size="sm" className="text-accent" /> : null}
        <input
          id={id}
          aria-invalid={error ? true : undefined}
          aria-describedby={message ? hintId : undefined}
          className="min-w-0 flex-1 bg-transparent text-base text-fg outline-none placeholder:text-fg-subtle"
          {...rest}
        />
      </div>
      {message ? (
        <p id={hintId} className={cx('text-xs', error ? 'text-negative' : 'text-fg-muted')}>
          {message}
        </p>
      ) : null}
    </div>
  );
}
