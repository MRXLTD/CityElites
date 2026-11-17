import { useId, type TextareaHTMLAttributes } from 'react';
import { cx } from '../cx';

export interface TextAreaProps extends Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'id'> {
  label: string;
  hint?: string;
  error?: string;
}

export function TextArea({ label, hint, error, className, rows = 4, ...rest }: TextAreaProps) {
  const id = useId();
  const hintId = `${id}-hint`;
  const message = error ?? hint;
  return (
    <div className={cx('flex flex-col gap-2', className)}>
      <label htmlFor={id} className="text-xs font-semibold uppercase tracking-widest text-fg-muted">
        {label}
      </label>
      <textarea
        id={id}
        rows={rows}
        aria-invalid={error ? true : undefined}
        aria-describedby={message ? hintId : undefined}
        className="w-full resize-none rounded-md bg-surface p-4 text-base text-fg ring-1 ring-inset ring-border-strong outline-none placeholder:text-fg-subtle focus:ring-2 focus:ring-focus"
        {...rest}
      />
      {message ? (
        <p id={hintId} className={cx('text-xs', error ? 'text-negative' : 'text-fg-muted')}>
          {message}
        </p>
      ) : null}
    </div>
  );
}
