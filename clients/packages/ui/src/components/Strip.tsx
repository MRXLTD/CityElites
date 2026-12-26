import { Children, forwardRef, useCallback, useEffect, useImperativeHandle, useLayoutEffect, useRef, useState, type KeyboardEvent, type PointerEvent, type ReactNode } from 'react';
import { cx } from '../cx';

export interface StripHandle {
  /** `now` = without the slide. */
  go: (index: number, now?: boolean) => void;
}

export interface StripProps {
  /** One page each, side by side. */
  children: ReactNode;
  index: number;
  onIndex: (index: number) => void;
  /** Where it is, between the pages too (0 to the last one). Called on every step: no state here. */
  onMove?: (at: number) => void;
  /** Moved by hand: finger, mouse, trackpad or keys. */
  onHand?: () => void;
  label?: string;
  /** A mouse can pull it, and the arrow keys move it (photos). Words stay selectable without it. */
  pull?: boolean;
  /** As high as the open page (tabs with lists), not as the highest one. */
  fit?: boolean;
  className?: string;
}

/** Less than this is a tap, not a pull (px). */
const TAP = 6;

/**
 * Pages side by side, swiped with a finger or a trackpad: the browser's own
 * scrolling with snap points, so it feels like the phone's. The open page is
 * the owner's (`index`); changing it slides there. Pages out of sight are inert.
 */
export const Strip = forwardRef<StripHandle, StripProps>(function Strip({ children, index, onIndex, onMove, onHand, label, pull, fit, className }, ref) {
  const pages = Children.toArray(children);
  const last = pages.length - 1;
  const track = useRef<HTMLDivElement>(null);
  const target = useRef<number | null>(null);
  const mouse = useRef<{ id: number; x: number; left: number; moved: boolean } | null>(null);
  const pulled = useRef(false);
  const [height, setHeight] = useState<number>();
  const now = useRef({ index, onIndex, onMove });
  now.current = { index, onIndex, onMove };

  const at = (el: HTMLElement) => el.scrollLeft / Math.max(1, el.clientWidth);
  const go = useCallback((i: number, instantly?: boolean) => {
    const el = track.current;
    if (!el?.clientWidth || Math.abs(at(el) - i) < 0.01) return;
    const still = instantly || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    target.current = still ? null : i;
    el.scrollTo({ left: i * el.clientWidth, behavior: still ? 'instant' : 'smooth' });
  }, []);
  useImperativeHandle(ref, () => ({ go }), [go]);

  // Chosen from outside (a tab, a dot): it slides there. Moved by hand it is there already.
  useEffect(() => {
    const el = track.current;
    if (el && target.current !== index && Math.round(at(el)) !== index) go(index);
  }, [index, go]);

  // It keeps its page when it gets another width, and when it comes into sight.
  useLayoutEffect(() => {
    const el = track.current;
    if (!el) return;
    let width = -1;
    const ro = new ResizeObserver(() => {
      if (!el.clientWidth || el.clientWidth === width) return;
      width = el.clientWidth;
      target.current = null;
      el.scrollTo({ left: now.current.index * el.clientWidth, behavior: 'instant' });
      now.current.onMove?.(now.current.index);
    });
    ro.observe(el);
    return () => ro.disconnect();
  }, []);

  useLayoutEffect(() => {
    if (!fit) return;
    const page = track.current?.children[index];
    if (!(page instanceof HTMLElement)) return;
    const measure = () => setHeight(page.offsetHeight);
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(page);
    return () => ro.disconnect();
  }, [fit, index, pages.length]);

  const byHand = () => {
    target.current = null;
    onHand?.();
  };
  const down = (e: PointerEvent<HTMLDivElement>) => {
    pulled.current = false;
    if (e.pointerType !== 'mouse') return byHand();
    if (pull && last > 0 && e.button === 0) mouse.current = { id: e.pointerId, x: e.clientX, left: e.currentTarget.scrollLeft, moved: false };
  };
  const move = (e: PointerEvent<HTMLDivElement>) => {
    const m = mouse.current;
    if (!m || m.id !== e.pointerId) return;
    const el = e.currentTarget;
    if (!m.moved) {
      if (Math.abs(e.clientX - m.x) < TAP) return;
      m.moved = true;
      byHand();
      el.setPointerCapture(e.pointerId);
      el.style.scrollSnapType = 'none';
    }
    el.scrollLeft = m.left - (e.clientX - m.x);
  };
  const up = (e: PointerEvent<HTMLDivElement>) => {
    const m = mouse.current;
    mouse.current = null;
    if (!m?.moved) return;
    const el = e.currentTarget;
    pulled.current = true;
    const from = Math.round(m.left / el.clientWidth);
    const by = (m.x - e.clientX) / el.clientWidth;
    const next = Math.min(last, Math.max(0, Math.abs(by) > 0.15 ? from + Math.sign(by) : from));
    go(next);
    onIndex(next);
    // The snapping comes back once it is there, or it would jump.
    const settle = () => { el.style.scrollSnapType = ''; };
    if ('onscrollend' in el) el.addEventListener('scrollend', settle, { once: true });
    setTimeout(settle, 700);
  };
  const keys = (e: KeyboardEvent<HTMLDivElement>) => {
    const step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
    if (!pull || !step || last < 1) return;
    e.preventDefault();
    onHand?.();
    onIndex(Math.min(last, Math.max(0, index + step)));
  };

  return (
    // The pages' own buttons are what the keyboard reaches; the arrow keys bubble up from them.
     
    <div
      ref={track}
      role={label ? 'group' : undefined}
      aria-label={label}
      onPointerDown={down}
      onPointerMove={move}
      onPointerUp={up}
      onPointerCancel={up}
      onClickCapture={(e) => {
        // The end of a pull is no tap.
        if (pulled.current) { e.preventDefault(); e.stopPropagation(); }
        pulled.current = false;
      }}
      onWheel={(e) => { if (Math.abs(e.deltaX) > Math.abs(e.deltaY)) byHand(); }}
      onKeyDown={keys}
      onScroll={(e) => {
        const here = at(e.currentTarget);
        onMove?.(here);
        if (target.current !== null) {
          if (Math.abs(here - target.current) < 0.02) target.current = null;
          return;
        }
        const i = Math.min(last, Math.max(0, Math.round(here)));
        if (i !== index && !mouse.current?.moved) onIndex(i);
      }}
      style={fit && height ? { height } : undefined}
      className={cx('ch-strip no-scrollbar flex overscroll-x-contain', last > 0 ? 'snap-x snap-mandatory overflow-x-auto overflow-y-hidden' : 'overflow-hidden', fit && 'ch-strip-fit items-start', className)}
    >
      {pages.map((page, i) => (
        <div key={i} inert={i !== index} className={cx('w-full shrink-0 snap-center snap-always', !fit && 'h-full')}>
          {page}
        </div>
      ))}
    </div>
  );
});
