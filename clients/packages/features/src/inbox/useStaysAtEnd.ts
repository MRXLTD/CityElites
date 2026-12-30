import { useEffect, type RefObject } from 'react';

/** Whoever reads the newest message goes on seeing it while pictures arrive and the page grows; whoever has scrolled up stays there. */
export function useStaysAtEnd(end: RefObject<HTMLElement | null>) {
  useEffect(() => {
    const page = end.current?.parentElement;
    let box = page ?? null;
    while (box && getComputedStyle(box).overflowY !== 'auto') box = box.parentElement;
    if (!page || !box) return;
    const scroller = box;
    let atEnd = true;
    const look = () => { atEnd = scroller.scrollHeight - scroller.scrollTop - scroller.clientHeight < 48; };
    const grows = new ResizeObserver(() => { if (atEnd) scroller.scrollTop = scroller.scrollHeight; });
    scroller.addEventListener('scroll', look, { passive: true });
    grows.observe(page);
    return () => { scroller.removeEventListener('scroll', look); grows.disconnect(); };
  }, [end]);
}
