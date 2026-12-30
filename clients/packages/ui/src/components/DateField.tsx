import { useEffect, useRef, useState } from 'react';
import { isoToTyped, typeDate, typedToIso } from '../typedDate';
import { TextField, type TextFieldProps } from './TextField';

export interface DateFieldProps extends Omit<TextFieldProps, 'value' | 'onChange' | 'type' | 'icon' | 'min' | 'max' | 'children'> {
  /** yyyy-mm-dd, or "" */
  value: string;
  onChange: (iso: string) => void;
  min?: string;
  max?: string;
  /** Said when what was typed is no date, or outside `min` and `max`. */
  wrong: string;
}

/**
 * A date, always dd.mm.yyyy (user decision 2026-12-26): the browser's own field
 * writes it the way the computer is set. A tap or a click anywhere in it opens the browser's
 * calendar, so nobody has to type (user decision 2026-12-30); whoever comes by the keyboard still can.
 */
export function DateField({ value, onChange, min, max, wrong, error, disabled, ...rest }: DateFieldProps) {
  const [typed, setTyped] = useState(() => isoToTyped(value));
  const [left, setLeft] = useState(false);
  const input = useRef<HTMLInputElement>(null);
  // Changed from outside, or emptied after it was sent.
  const outside = isoToTyped(value);
  if (typedToIso(typed) !== typedToIso(outside)) setTyped(outside);
  const iso = typedToIso(typed);
  const isWrong = typed !== '' && (iso === '' || (min !== undefined && iso < min) || (max !== undefined && iso > max));
  useEffect(() => { input.current?.setCustomValidity(isWrong ? wrong : ''); }, [isWrong, wrong]);

  const change = (next: string) => {
    setTyped(next);
    onChange(typedToIso(next));
  };

  return (
    <TextField
      {...rest}
      ref={input}
      icon="calendar"
      inputMode="numeric"
      placeholder="dd.mm.yyyy"
      value={typed}
      disabled={disabled}
      error={error ?? (left && isWrong ? wrong : undefined)}
      onChange={(e) => { setLeft(false); change(typeDate(e.target.value)); }}
      onBlur={() => setLeft(true)}
    >
      <input
        type="date"
        aria-hidden="true"
        tabIndex={-1}
        value={iso}
        min={min}
        max={max}
        disabled={disabled}
        onChange={(e) => change(isoToTyped(e.target.value))}
        onClick={(e) => { try { e.currentTarget.showPicker(); } catch { /* It opens by itself. */ } }}
        className="absolute inset-0 w-full cursor-pointer opacity-0 disabled:cursor-default"
      />
    </TextField>
  );
}
