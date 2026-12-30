import type { ReactNode } from 'react';
import { cx } from '../cx';

/** Cards in one row (or two) to swipe, the next one peeking in; four side by side on a desktop (user decision 2026-12-30). Each child is a list item. */
export function SwipeCards({ two, onScroll, children }: { two?: boolean; onScroll?: (el: HTMLElement) => void; children: ReactNode }) {
  return (
    <ul
      onScroll={onScroll ? (e) => onScroll(e.currentTarget) : undefined}
      className={cx('ch-work tap no-scrollbar -mx-5 snap-x scroll-px-5 overflow-x-auto overscroll-x-contain px-5 py-px md:-mx-8 md:scroll-px-8 md:px-8', two && 'ch-work-two')}
    >
      {children}
    </ul>
  );
}
