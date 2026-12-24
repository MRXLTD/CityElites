import { useEffect, useLayoutEffect, useRef, type RefObject } from 'react';

const EASE = 'cubic-bezier(0.2, 0.8, 0.2, 1)';

/**
 * A list's children glide to their new places when their order changes, and
 * new ones fade in (Discover's cards; user decision 2026-12-24). Give every
 * child a stable React key. Nothing moves for members who asked their device
 * for less motion, nor on the first paint.
 */
export function useGlide(list: RefObject<HTMLElement | null>) {
  const places = useRef(new Map<Element, { x: number; y: number }>());
  const gliding = useRef(new Map<Element, Animation>());

  // After every render: from where each child stood to where it stands now.
  useLayoutEffect(() => {
    const before = places.current;
    places.current = placesOf(list.current);
    if (!before.size || typeof matchMedia === 'undefined' || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    for (const [child, now] of places.current) {
      const old = before.get(child);
      if (!old) {
        child.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 300, easing: 'ease-out' });
        continue;
      }
      // Still on its way from the last change: on from where it is seen.
      const running = gliding.current.get(child);
      const shown = running?.playState === 'running' ? new DOMMatrixReadOnly(getComputedStyle(child).transform) : null;
      const x = old.x + (shown?.e ?? 0) - now.x;
      const y = old.y + (shown?.f ?? 0) - now.y;
      if (old.x === now.x && old.y === now.y) continue;
      running?.cancel();
      gliding.current.set(child, child.animate([{ transform: `translate(${x}px, ${y}px)` }, { transform: 'none' }], { duration: 400, easing: EASE }));
    }
  });

  // A window made wider or narrower moves them as well, without a glide.
  useEffect(() => {
    const el = list.current;
    if (!el || typeof ResizeObserver === 'undefined') return;
    const watch = new ResizeObserver(() => {
      places.current = placesOf(el);
    });
    watch.observe(el);
    return () => watch.disconnect();
  }, [list]);
}

/** Where the children lie in the page's layout: scrolling and a running glide do not change it. */
function placesOf(el: HTMLElement | null) {
  const found = new Map<Element, { x: number; y: number }>();
  for (const child of el?.children ?? []) if (child instanceof HTMLElement) found.set(child, { x: child.offsetLeft, y: child.offsetTop });
  return found;
}
