import { useCallback, useEffect, useRef, useState, type CSSProperties, type KeyboardEvent, type PointerEvent } from 'react';

/** How long a finger rests on something before it can be moved, in milliseconds, and how far it may slip meanwhile (px). */
const HOLD = 350;
const SLIP = 8;

/**
 * Pictures put in another order (user decision 2026-12-30): held, then
 * dragged; the others make room. With a mouse it begins with the pull itself,
 * with a keyboard the arrow keys move the chosen one.
 */
export function useReorder<K extends string | number>(ids: readonly K[], onOrder: (ids: K[]) => void, disabled: boolean) {
  const items = useRef(new Map<K, HTMLElement>());
  const held = useRef<{ id: K; from: number; to: number; x: number; y: number; rects: DOMRect[]; pointer: number; lifted: boolean; mouse: boolean; el: HTMLElement } | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
  const [drag, setDrag] = useState<{ from: number; to: number; dx: number; dy: number; rects: DOMRect[] } | null>(null);
  const moved = useRef(false);

  // While something is held, the page must not scroll under the finger: only a listener that may say no can do that.
  useEffect(() => {
    const stop = (e: TouchEvent) => { if (held.current?.lifted) e.preventDefault(); };
    document.addEventListener('touchmove', stop, { passive: false });
    return () => {
      document.removeEventListener('touchmove', stop);
      clearTimeout(timer.current);
    };
  }, []);
  // The new order is there: everything stands where it belongs.
  const key = ids.join();
  useEffect(() => setDrag(null), [key]);

  const lift = useCallback(() => {
    const h = held.current;
    if (!h) return;
    h.lifted = true;
    moved.current = true;
    h.el.setPointerCapture(h.pointer);
    navigator.vibrate?.(10);
    setDrag({ from: h.from, to: h.from, dx: 0, dy: 0, rects: h.rects });
  }, []);

  const end = (drop: boolean) => {
    clearTimeout(timer.current);
    const h = held.current;
    held.current = null;
    if (!h?.lifted) return;
    if (!drop || h.to === h.from) return setDrag(null);
    const next = [...ids];
    next.splice(h.to, 0, ...next.splice(h.from, 1));
    const a = h.rects[h.from]!;
    const b = h.rects[h.to]!;
    setDrag({ from: h.from, to: h.to, dx: b.left - a.left, dy: b.top - a.top, rects: h.rects });
    onOrder(next);
  };

  const bind = (id: K, i: number) => {
    let style: CSSProperties | undefined;
    if (drag) {
      const { from, to, rects } = drag;
      const at = i === from ? null : from < i && i <= to ? i - 1 : to <= i && i < from ? i + 1 : i;
      const a = rects[i];
      const b = at === null ? null : rects[at];
      style = at === null
        ? { transform: `translate(${drag.dx}px, ${drag.dy}px) scale(1.08)`, zIndex: 1, position: 'relative' }
        : a && b ? { transform: `translate(${b.left - a.left}px, ${b.top - a.top}px)` } : undefined;
    }
    return {
      ref: (el: HTMLElement | null) => { if (el) items.current.set(id, el); else items.current.delete(id); },
      style,
      className: drag ? (i === drag.from && held.current ? 'ch-held' : 'ch-makes-room') : undefined,
      onPointerDown: (e: PointerEvent<HTMLElement>) => {
        moved.current = false;
        if (disabled || ids.length < 2 || e.button !== 0) return;
        held.current = { id, from: i, to: i, x: e.clientX, y: e.clientY, rects: ids.map((n) => items.current.get(n)!.getBoundingClientRect()), pointer: e.pointerId, lifted: false, mouse: e.pointerType === 'mouse', el: e.currentTarget };
        clearTimeout(timer.current);
        if (e.pointerType !== 'mouse') timer.current = setTimeout(lift, HOLD);
      },
      onPointerMove: (e: PointerEvent<HTMLElement>) => {
        const h = held.current;
        if (!h || h.pointer !== e.pointerId) return;
        const dx = e.clientX - h.x;
        const dy = e.clientY - h.y;
        if (!h.lifted) {
          if (Math.hypot(dx, dy) < SLIP) return;
          // A finger that moves first is scrolling.
          if (!h.mouse) return end(false);
          lift();
        }
        const a = h.rects[h.from]!;
        const x = a.left + a.width / 2 + dx;
        const y = a.top + a.height / 2 + dy;
        const far = (r: DOMRect) => Math.hypot(r.left + r.width / 2 - x, r.top + r.height / 2 - y);
        h.to = h.rects.reduce((best, r, n) => (far(r) < far(h.rects[best]!) ? n : best), h.to);
        setDrag({ from: h.from, to: h.to, dx, dy, rects: h.rects });
      },
      onPointerUp: () => end(true),
      onPointerCancel: () => end(false),
      onContextMenu: (e: { preventDefault: () => void }) => { if (held.current) e.preventDefault(); },
      onClickCapture: (e: { preventDefault: () => void; stopPropagation: () => void }) => {
        // The end of a drag is no tap.
        if (moved.current) { e.preventDefault(); e.stopPropagation(); }
        moved.current = false;
      },
      onKeyDown: (e: KeyboardEvent<HTMLElement>) => {
        const step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
        const to = i + step;
        if (!step || disabled || to < 0 || to >= ids.length) return;
        e.preventDefault();
        const next = [...ids];
        next.splice(to, 0, ...next.splice(i, 1));
        onOrder(next);
      },
    };
  };
  return { bind, reset: () => setDrag(null) };
}
