import { useEffect, useLayoutEffect, useRef, useState, type ReactNode, type Ref } from 'react';
import { TextField, type TextFieldProps } from './TextField';

export interface PickerFieldProps extends Omit<TextFieldProps, 'value' | 'onChange' | 'type' | 'children' | 'ref'> {
  ref?: Ref<HTMLInputElement>;
  value: string;
  /** Says whether it is whole now: then the picker closes, so that nothing below stays covered. */
  onType: (raw: string) => boolean;
  /** What opens below the field. `close` once something is chosen for good. */
  picker: (close: () => void) => ReactNode;
}

const GAP = 6;

/** Below the field, or above it where there is more room (a phone's keyboard takes a part of the screen). */
function place(field: HTMLElement, panel: HTMLElement) {
  const at = field.getBoundingClientRect();
  const seen = window.visualViewport;
  const top = seen?.offsetTop ?? 0;
  const bottom = top + (seen?.height ?? window.innerHeight);
  const below = bottom - at.bottom - GAP * 2;
  const above = at.top - top - GAP * 2;
  // Its content's own height, whatever it is cut to at the moment.
  const high = (panel.firstElementChild as HTMLElement).offsetHeight;
  const under = below >= high || below >= above;
  const height = Math.min(high, Math.max(under ? below : above, 0));
  panel.style.maxHeight = `${Math.max(under ? below : above, 0)}px`;
  panel.style.top = `${under ? at.bottom + GAP : at.top - GAP - height}px`;
  panel.style.left = `${Math.max(GAP, Math.min(at.left, window.innerWidth - panel.offsetWidth - GAP))}px`;
}

/**
 * A field to type in that always opens its calendar or clock as well (user decision 2026-12-31).
 * The browser's own ones take the keyboard for themselves while they are open, so these are ours:
 * the caret stays in the field, whatever is tapped. Screen readers and the keyboard have the field.
 */
export function PickerField({ ref, value, onType, picker, disabled, onBlur, onKeyDown, ...rest }: PickerFieldProps) {
  const [open, setOpen] = useState(false);
  const field = useRef<HTMLDivElement>(null);
  const panel = useRef<HTMLDivElement>(null);
  const shown = open && !disabled;

  useLayoutEffect(() => {
    const [f, p] = [field.current, panel.current];
    if (!shown || !f || !p) return;
    // Over everything, a drawer's edges too.
    if (typeof p.showPopover === 'function') p.showPopover();
    // It follows its field: a drawer still sliding in, a keyboard coming up, a line that appears above.
    let frame = 0;
    const follow = () => { place(f, p); frame = requestAnimationFrame(follow); };
    follow();
    return () => cancelAnimationFrame(frame);
  }, [shown]);

  useEffect(() => {
    if (!shown) return;
    const outside = (e: PointerEvent) => { if (!field.current?.contains(e.target as Node)) setOpen(false); };
    // Before the drawer hears it, which would close as well.
    const escape = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); setOpen(false); } };
    window.addEventListener('pointerdown', outside, true);
    window.addEventListener('keydown', escape, true);
    return () => {
      window.removeEventListener('pointerdown', outside, true);
      window.removeEventListener('keydown', escape, true);
    };
  }, [shown]);

  const close = () => {
    setOpen(false);
    // A phone's keyboard goes with it.
    if (window.matchMedia('(pointer: coarse)').matches) (document.activeElement as HTMLElement | null)?.blur();
  };

  return (
    <div ref={field} className="min-w-0">
      <TextField
        {...rest}
        ref={ref}
        inputMode="numeric"
        autoComplete={rest.autoComplete ?? 'off'}
        value={value}
        disabled={disabled}
        opens
        onChange={(e) => setOpen(!onType(e.target.value))}
        onClick={() => setOpen(true)}
        // Come to with Tab; a drawer that only sets the caret there opens nothing.
        onKeyUp={(e) => { if (e.key === 'Tab' || e.key === 'ArrowDown') setOpen(true); }}
        onKeyDown={(e) => { if (e.key === 'Enter') setOpen(false); onKeyDown?.(e); }}
        onBlur={(e) => { setOpen(false); onBlur?.(e); }}
      />
      {shown ? (
        <div ref={panel} popover="manual" aria-hidden="true" data-picker className="ch-picker overflow-y-auto overscroll-contain rounded-lg bg-surface-raised text-fg shadow-lg ring-1 ring-inset ring-border" onPointerDown={(e) => e.preventDefault()} onMouseDown={(e) => e.preventDefault()}>
          <div className="p-3">{picker(close)}</div>
        </div>
      ) : null}
    </div>
  );
}

/** One of the picker's things to tap. */
export function PickerCell({ on, disabled, onPick, children }: { on: boolean; disabled?: boolean; onPick: () => void; children: ReactNode }) {
  return (
    <button type="button" tabIndex={-1} aria-pressed={on} disabled={disabled} onClick={onPick} className="ch-picker-cell tap flex items-center justify-center rounded-control text-sm tabular-nums">
      {children}
    </button>
  );
}
