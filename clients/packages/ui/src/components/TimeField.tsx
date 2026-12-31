import { useEffect, useRef, useState } from 'react';
import { typeTime, typedToTime, wholeTime } from '../typedDate';
import { PickerCell, PickerField, type PickerFieldProps } from './PickerField';

export interface TimeFieldProps extends Omit<PickerFieldProps, 'value' | 'onType' | 'picker' | 'onChange'> {
  /** hh:mm, or "" */
  value: string;
  onChange: (time: string) => void;
  /** Said when what was typed is no time. */
  wrong: string;
}

const HOURS = Array.from({ length: 24 }, (_, i) => String(i).padStart(2, '0'));
const MINUTES = Array.from({ length: 12 }, (_, i) => String(i * 5).padStart(2, '0'));

/** A time, always hh:mm: typed to the minute, or picked on the clock that opens with it (user decision 2026-12-31). */
export function TimeField({ value, onChange, wrong, error, onBlur, ...rest }: TimeFieldProps) {
  const [typed, setTyped] = useState(value);
  const [left, setLeft] = useState(false);
  const input = useRef<HTMLInputElement>(null);
  if (typedToTime(typed) !== typedToTime(value)) setTyped(value);
  const time = typedToTime(typed);
  const isWrong = typed !== '' && time === '';
  useEffect(() => { input.current?.setCustomValidity(isWrong ? wrong : ''); }, [isWrong, wrong]);

  const change = (next: string) => {
    setTyped(next);
    onChange(typedToTime(next));
  };
  const [hour, minute] = [time.slice(0, 2), time.slice(3)];

  return (
    <PickerField
      {...rest}
      ref={input}
      placeholder="hh:mm"
      value={typed}
      error={error ?? (left && isWrong ? wrong : undefined)}
      onType={(raw) => { const next = typeTime(raw); setLeft(false); change(next); return typedToTime(next) !== ''; }}
      onBlur={(e) => { setLeft(true); if (isWrong && wholeTime(typed) !== typed) change(wholeTime(typed)); onBlur?.(e); }}
      picker={(close) => (
        <div className="flex flex-col gap-3">
          <div className="grid grid-cols-6 gap-1">{HOURS.map((h) => <PickerCell key={h} on={h === hour} onPick={() => change(`${h}:${minute || '00'}`)}>{h}</PickerCell>)}</div>
          <div className="grid grid-cols-6 gap-1 border-t border-border pt-3">{MINUTES.map((m) => <PickerCell key={m} on={m === minute} onPick={() => { change(`${hour || '12'}:${m}`); close(); }}>:{m}</PickerCell>)}</div>
        </div>
      )}
    />
  );
}
