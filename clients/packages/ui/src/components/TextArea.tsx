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
    <div className={cx('flex flex-col gap-1.5', className)}>
      <label htmlFor={id} className="ch-caps px-1 text-2xs text-fg-muted">
        {label}
      </label>
      <textarea
        id={id}
        rows={rows}
        aria-invalid={error ? true : undefined}
        aria-describedby={message ? hintId : undefined}
        className="w-full resize-none rounded-lg bg-surface p-4 text-base text-fg ring-1 ring-inset ring-border outline-none transition-colors transition-base placeholder:text-fg-subtle focus:ring-2 focus:ring-focus"
        {...rest}
      />
      {message ? (
        <p id={hintId} className={cx('mt-1 px-1 text-xs', error ? 'text-negative' : 'text-fg-muted')}>
          {message}
        </p>
      ) : null}
    </div>
  );
}
