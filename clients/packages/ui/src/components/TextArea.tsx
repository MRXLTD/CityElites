import { useId, type TextareaHTMLAttributes } from 'react';
import { cx } from '../cx';
import { FieldFoot } from './Count';

export interface TextAreaProps extends Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'id'> {
  label: string;
  hint?: string;
  error?: string;
}

/** Counts what is typed whenever there is a least or a most (user decision 2026-12-30). */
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
      <FieldFoot id={hintId} message={message} error={Boolean(error)} count={rest.minLength || rest.maxLength ? { value: String(rest.value ?? ''), min: rest.minLength, max: rest.maxLength } : null} className="mt-1" />
    </div>
  );
}
