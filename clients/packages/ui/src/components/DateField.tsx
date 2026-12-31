import { useEffect, useRef, useState } from 'react';
import { isoToTyped, monthDays, monthOn, typeDate, typedToIso } from '../typedDate';
import { Icon } from './Icon';
import { PickerCell, PickerField, type PickerFieldProps } from './PickerField';

export interface DateFieldProps extends Omit<PickerFieldProps, 'value' | 'onType' | 'picker' | 'icon' | 'min' | 'max' | 'onChange'> {
  /** yyyy-mm-dd, or "" */
  value: string;
  onChange: (iso: string) => void;
  min?: string;
  max?: string;
  /** Said when what was typed is no date, or outside `min` and `max`. */
  wrong: string;
  /** Monday to Sunday, in two or three letters. */
  days: readonly string[];
}

/** A date, always dd.mm.yyyy (user decision 2026-12-26): typed, or picked in the calendar that opens with it (user decision 2026-12-31). */
export function DateField({ value, onChange, min, max, wrong, days, error, onBlur, ...rest }: DateFieldProps) {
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
    <PickerField
      {...rest}
      ref={input}
      icon="calendar"
      placeholder="dd.mm.yyyy"
      value={typed}
      error={error ?? (left && isWrong ? wrong : undefined)}
      onType={(raw) => { const next = typeDate(raw); setLeft(false); change(next); return typedToIso(next) !== ''; }}
      onBlur={(e) => { setLeft(true); onBlur?.(e); }}
      // Another day begins anew at its own month.
      picker={(close) => <Calendar key={iso} iso={iso} min={min} max={max} days={days} onPick={(day) => { change(isoToTyped(day)); close(); }} />}
    />
  );
}

const today = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const MONTHS = Array.from({ length: 12 }, (_, i) => String(i + 1).padStart(2, '0'));

/** The days of a month; its title leads to the years and their months. */
function Calendar({ iso, min, max, days, onPick }: { iso: string; min?: string; max?: string; days: readonly string[]; onPick: (iso: string) => void }) {
  const now = today();
  const near = min !== undefined && now < min ? min : max !== undefined && now > max ? max : now;
  const [month, setMonth] = useState((iso || near).slice(0, 7));
  const first = min ? Number(min.slice(0, 4)) : Number(now.slice(0, 4));
  const last = max ? Number(max.slice(0, 4)) : Number(now.slice(0, 4)) + 5;
  // A date of birth is far away: it begins with the year.
  const [view, setView] = useState<'days' | 'months' | 'years'>(!iso && last - first > 20 ? 'years' : 'days');
  const year = month.slice(0, 4);
  const out = (from: string, to: string) => (min !== undefined && to < min) || (max !== undefined && from > max);

  if (view === 'years') {
    return (
      <div className="ch-picker-years overflow-y-auto overscroll-contain">
        <div className="grid grid-cols-4 gap-1">
          {Array.from({ length: Math.max(last - first + 1, 1) }, (_, i) => String(last - i)).map((y) => (
            <PickerCell key={y} on={y === iso.slice(0, 4)} onPick={() => { setMonth(`${y}-${month.slice(5)}`); setView('months'); }}>{y}</PickerCell>
          ))}
        </div>
      </div>
    );
  }
  const step = (by: number, icon: 'back' | 'chevron') => {
    const to = view === 'days' ? monthOn(month, by) : `${Number(year) + by}-${month.slice(5)}`;
    const none = view === 'days' ? out(`${to}-01`, `${to}-31`) : out(`${to.slice(0, 4)}-01-01`, `${to.slice(0, 4)}-12-31`);
    return <button type="button" tabIndex={-1} disabled={none} onClick={() => setMonth(to)} className="tap flex size-9 items-center justify-center rounded-round hover:bg-surface disabled:opacity-30"><Icon name={icon} size="sm" /></button>;
  };
  return (
    <>
      <div className="flex items-center justify-between pb-2">
        {step(-1, 'back')}
        <button type="button" tabIndex={-1} onClick={() => setView('years')} className="tap rounded-control px-3 py-1 font-display tabular-nums hover:bg-surface">{view === 'days' ? `${month.slice(5)}.${year}` : year}</button>
        {step(1, 'chevron')}
      </div>
      {view === 'months' ? (
        <div className="grid grid-cols-4 gap-1">
          {MONTHS.map((m) => <PickerCell key={m} on={`${year}-${m}` === iso.slice(0, 7)} disabled={out(`${year}-${m}-01`, `${year}-${m}-31`)} onPick={() => { setMonth(`${year}-${m}`); setView('days'); }}>{m}</PickerCell>)}
        </div>
      ) : (
        <div className="grid grid-cols-7">
          {days.map((d) => <span key={d} className="pb-1 text-center text-2xs text-fg-muted">{d}</span>)}
          {monthDays(month).map((d, i) => (d ? <PickerCell key={d} on={d === iso} disabled={out(d, d)} onPick={() => onPick(d)}><span className={d === now && d !== iso ? 'text-accent' : undefined}>{Number(d.slice(8))}</span></PickerCell> : <span key={i} />))}
        </div>
      )}
    </>
  );
}
