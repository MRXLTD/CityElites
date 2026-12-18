import { useEffect, useRef, type ClipboardEvent } from 'react';
import { cx } from '../cx';

export interface CodeInputProps {
  /** Screen-reader name, e.g. "Login code". */
  label: string;
  value: string;
  onChange: (value: string) => void;
  /** Called once all digits are in (typed, pasted or filled by the phone). */
  onComplete?: (value: string) => void;
  length?: number;
  disabled?: boolean;
  /** Shakes once when it changes to true (a wrong code). */
  invalid?: boolean;
  /** Puts the cursor in the first box when it appears. */
  focusOnMount?: boolean;
}

/**
 * A one-time code as separate boxes. One real input sits over the boxes, so
 * the phone's keyboard can offer the code from Messages or Mail
 * (autocomplete="one-time-code"), pasting fills every box, and Delete steps
 * back; the boxes only draw what it holds.
 */
export function CodeInput({ label, value, onChange, onComplete, length = 6, disabled, invalid, focusOnMount }: CodeInputProps) {
  const ref = useRef<HTMLInputElement>(null);
  const done = useRef('');

  useEffect(() => {
    if (focusOnMount) ref.current?.focus();
  }, [focusOnMount]);

  useEffect(() => {
    if (value.length === length && done.current !== value) {
      done.current = value;
      onComplete?.(value);
    }
    if (value.length < length) done.current = '';
  }, [value, length, onComplete]);

  const set = (raw: string) => onChange(raw.replace(/\D/g, '').slice(0, length));
  const paste = (e: ClipboardEvent<HTMLInputElement>) => {
    e.preventDefault();
    set(e.clipboardData.getData('text'));
  };
  const active = Math.min(value.length, length - 1);

  return (
    <div className={cx('relative', invalid && 'ch-shake')}>
      <div className="flex gap-2" aria-hidden="true">
        {Array.from({ length }, (_, i) => (
          <div
            key={i}
            className={cx(
              'ch-code-box flex h-16 flex-1 items-center justify-center rounded-md bg-surface font-display text-3xl text-fg ring-1 ring-inset transition-colors',
              invalid ? 'ring-negative' : 'ring-border',
            )}
            data-active={!disabled && i === active ? '' : undefined}
          >
            {value[i] ?? ''}
          </div>
        ))}
      </div>
      <input
        ref={ref}
        aria-label={label}
        value={value}
        onChange={(e) => set(e.target.value)}
        onPaste={paste}
        inputMode="numeric"
        autoComplete="one-time-code"
        pattern="[0-9]*"
        maxLength={length}
        disabled={disabled}
        className="ch-code-input absolute inset-0 h-full w-full bg-transparent text-transparent caret-transparent outline-none"
      />
    </div>
  );
}
