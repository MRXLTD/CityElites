import { useEffect } from 'react';

/** The address of one block of a settings page: Home's notices lead there. */
export const blockId = (name: string) => `block-${name}`;

/** Opened with `?show=languages`: the page scrolls to that block, which lights up twice (user decision 2026-12-30). */
export function useBlink(ready: boolean) {
  useEffect(() => {
    const name = new URLSearchParams(window.location.search).get('show');
    if (!ready || !name) return;
    const el = document.getElementById(blockId(name));
    if (!el) return;
    // Once: a reload or Back must not do it again.
    window.history.replaceState(window.history.state, '', window.location.pathname);
    const start = window.setTimeout(() => {
      el.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      el.classList.add('ch-blink');
    }, 250);
    const end = window.setTimeout(() => el.classList.remove('ch-blink'), 3000);
    return () => { window.clearTimeout(start); window.clearTimeout(end); };
  }, [ready]);
}
