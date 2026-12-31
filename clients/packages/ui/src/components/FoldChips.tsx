import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { cx } from '../cx';
import { useGlide } from '../useGlide';
import { Icon } from './Icon';
import { Chip } from './FilterChips';

export interface FoldChipsProps<T extends string> {
  /** Names the row. */
  label: string;
  value: T;
  onValueChange: (value: T) => void;
  options: readonly { value: T; label: string }[];
  /** The button that slides the rest open, and shut again. */
  moreLabel: string;
  lessLabel: string;
}

/**
 * Pills in one line that scrolls sideways; where they are wider than the screen a
 * round button slides all of them open. When there are others they glide to their
 * places and the new ones fade in (Discover's niches; user decision 2026-12-30).
 */
export function FoldChips<T extends string>({ label, value, onValueChange, options, moreLabel, lessLabel }: FoldChipsProps<T>) {
  const row = useRef<HTMLDivElement>(null);
  const [open, setOpen] = useState(false);
  const [wider, setWider] = useState(false);
  const [height, setHeight] = useState<number>();
  useGlide(row);

  useLayoutEffect(() => {
    const el = row.current;
    if (!el) return;
    const measure = () => {
      const chips = [...el.children] as HTMLElement[];
      const gap = parseFloat(getComputedStyle(el).columnGap) || 0;
      setWider(chips.reduce((sum, c) => sum + c.offsetWidth + gap, -gap) > el.clientWidth + 1);
      setHeight(el.offsetHeight);
      fades();
    };
    // How much is hidden on each side: the fade grows with it and is gone at either end.
    const fades = () => {
      const left = el.scrollWidth - el.clientWidth - el.scrollLeft;
      el.style.setProperty('--ch-before', Math.min(1, Math.max(0, el.scrollLeft) / 44).toFixed(2));
      el.style.setProperty('--ch-after', Math.min(1, Math.max(0, left) / 44).toFixed(2));
    };
    measure();
    el.addEventListener('scroll', fades, { passive: true });
    const ro = new ResizeObserver(measure);
    ro.observe(el);
    return () => { ro.disconnect(); el.removeEventListener('scroll', fades); };
  }, [options, open]);

  // The chosen one stays in sight (only the row moves, never the page).
  useEffect(() => {
    const el = row.current;
    const on = el?.querySelector<HTMLElement>('[aria-pressed=true]');
    if (!el || !on || open) return;
    if (on.offsetLeft < el.scrollLeft || on.offsetLeft + on.offsetWidth > el.scrollLeft + el.clientWidth) el.scrollTo({ left: on.offsetLeft - (el.clientWidth - on.offsetWidth) / 2 });
  }, [value, open]);

  const unfolded = open && wider;
  return (
    <div className="flex items-start gap-2">
      <div className="ch-fold-chips min-w-0 flex-1" style={{ height }}>
        <div ref={row} role="group" aria-label={label} className={cx('tap no-scrollbar relative flex gap-2 py-px', unfolded ? 'flex-wrap' : 'overflow-x-auto overscroll-x-contain', wider && !open && 'ch-fold-more')}>
          {options.map((o) => (
            <Chip key={o.value} on={value === o.value} onClick={() => onValueChange(o.value)}>{o.label}</Chip>
          ))}
        </div>
      </div>
      {wider ? (
        <button type="button" aria-expanded={open} aria-label={open ? lessLabel : moreLabel} onClick={() => setOpen(!open)} className="ch-chip tap mt-px flex size-8 shrink-0 items-center justify-center rounded-round outline-focus transition-base active:scale-95 focus-visible:outline-2">
          <Icon name="chevron" size="sm" className={cx('transition-transform transition-base', open ? '-rotate-90' : 'rotate-90')} />
        </button>
      ) : null}
    </div>
  );
}
