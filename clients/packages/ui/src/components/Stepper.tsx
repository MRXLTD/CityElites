import { Icon } from './Icon';

/** How many, with a minus and a plus: 0 to `max`. */
export function Stepper({ value, onChange, label, min = 0, max = 10, more, less }: { value: number; onChange: (value: number) => void; /** Names what is counted. */ label: string; min?: number; max?: number; /** Name the two buttons. */ more: string; less: string }) {
  const button = 'tap flex size-9 items-center justify-center rounded-round bg-surface-raised text-fg ring-1 ring-border outline-focus transition-colors transition-base active:scale-95 focus-visible:outline-2 disabled:opacity-35';
  return (
    <div role="group" aria-label={label} className="flex shrink-0 items-center gap-1">
      <button type="button" aria-label={less} disabled={value <= min} onClick={() => onChange(value - 1)} className={button}><Icon name="minus" size="sm" /></button>
      <output aria-live="polite" className="min-w-8 text-center font-display text-lg tabular-nums">{value}</output>
      <button type="button" aria-label={more} disabled={value >= max} onClick={() => onChange(value + 1)} className={button}><Icon name="plus" size="sm" /></button>
    </div>
  );
}

/** How far one is in a form of several steps: a bar for each. */
export function StepBars({ step, of, label }: { step: number; of: number; label: string }) {
  return (
    <div role="progressbar" aria-label={label} aria-valuemin={1} aria-valuemax={of} aria-valuenow={step} aria-valuetext={label} className="flex gap-1.5">
      {Array.from({ length: of }, (_, i) => (
        <span key={i} aria-hidden="true" className={i < step ? 'h-1 flex-1 rounded-round bg-action' : 'h-1 flex-1 rounded-round bg-border-strong'} />
      ))}
    </div>
  );
}
