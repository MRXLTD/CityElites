import { useCallback, useEffect, useState } from 'react';

/** How long a photo stays, in milliseconds. */
const STAYS = 5000;

/**
 * A profile's photos slide on by themselves until somebody moves them by hand
 * (user decision 2026-12-26). They wait while the page is out of sight or
 * scrolled away, and never move for whoever asked for less motion.
 */
export function useSlideshow(who: string | undefined, count: number, paused: boolean) {
  const [index, setIndex] = useState(0);
  const [stopped, setStopped] = useState(false);
  useEffect(() => {
    setIndex(0);
    setStopped(false);
  }, [who]);
  useEffect(() => {
    if (count < 2 || stopped || paused || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const id = setInterval(() => {
      if (!document.hidden && window.scrollY < window.innerHeight / 2) setIndex((i) => (i + 1) % count);
    }, STAYS);
    return () => clearInterval(id);
  }, [count, stopped, paused]);
  const stop = useCallback(() => setStopped(true), []);
  return { index: Math.min(index, Math.max(0, count - 1)), setIndex, stop };
}
