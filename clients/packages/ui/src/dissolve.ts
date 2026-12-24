import { flushSync } from 'react-dom';

/** Browsers without view transitions, and people who asked their device for less motion, get the change at once. */
function canDissolve(): boolean {
  return typeof document !== 'undefined' && typeof document.startViewTransition === 'function' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/** The new page's opening photos, loaded, though never waited for longer than a third of a second. */
function photosLoaded(): Promise<unknown> {
  const missing = [...document.images].filter((img) => !img.complete && img.loading !== 'lazy');
  if (!missing.length) return Promise.resolve();
  const loaded = missing.map(
    (img) =>
      new Promise<void>((done) => {
        img.addEventListener('load', () => done(), { once: true });
        img.addEventListener('error', () => done(), { once: true });
      }),
  );
  return Promise.race([Promise.all(loaded), new Promise<void>((done) => setTimeout(done, 350))]);
}

/**
 * A change of the whole screen that dissolves instead of being cut: the screen
 * keeps its old picture until the change is drawn, then the one fades into the
 * other. What is the same in both seems to stay; nothing slides or zooms.
 * Used for the public site's pages and its phone menu (user decision 2026-12-24).
 */
export function dissolve(change: () => void): void {
  if (!canDissolve()) {
    change();
    return;
  }
  const fade = document.startViewTransition(async () => {
    flushSync(change);
    await photosLoaded();
  });
  // A second change cuts the first one's fade short: no error.
  fade.ready.catch(() => undefined);
}
