import { useId, type InputHTMLAttributes } from 'react';
import { cx } from '../cx';

export interface FileFieldProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'id' | 'type' | 'value'> {
  label: string;
  hint?: string;
}

/** A native file picker with the kit's look. Keeps the browser's own accessible control. */
export function FileField({ label, hint, className, ...rest }: FileFieldProps) {
  const id = useId();
  const hintId = `${id}-hint`;
  return (
    <div className={cx('flex flex-col gap-2', className)}>
      <label htmlFor={id} className="text-xs font-semibold uppercase tracking-widest text-fg-muted">
        {label}
      </label>
      <input
        id={id}
        type="file"
        aria-describedby={hint ? hintId : undefined}
        className="w-full rounded-md bg-surface p-3 text-sm text-fg ring-1 ring-inset ring-border-strong file:mr-4 file:rounded-control file:border-0 file:bg-surface-raised file:px-4 file:py-2 file:text-sm file:font-semibold file:text-fg focus-visible:outline-2 focus-visible:outline-focus"
        {...rest}
      />
      {hint ? (
        <p id={hintId} className="text-xs text-fg-muted">
          {hint}
        </p>
      ) : null}
    </div>
  );
}
