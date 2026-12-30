import type { ReactNode } from 'react';
import { cx } from '../cx';

export interface ColumnsProps {
  children: ReactNode;
  /** `aside`: a wide column and one as wide as a phone beside it, for a page about one thing. `stack`: never beside each other (where there is no room beside them). */
  layout?: 'even' | 'aside' | 'stack';
  /** `close`: the parts of one page; `far`: its sections. */
  gap?: 'close' | 'far';
  className?: string;
}

/**
 * Columns side by side where a row across the whole page would mostly be empty
 * (user decision 2026-12-30); one below the other on narrower screens (`useWide`).
 * A column alone takes the whole width.
 */
export function Columns({ children, layout = 'even', gap = 'far', className }: ColumnsProps) {
  return <div className={cx(layout === 'stack' ? 'flex flex-col' : 'ch-columns', layout === 'aside' && 'ch-columns-aside', gap === 'close' ? 'gap-5' : 'gap-8', className)}>{children}</div>;
}

export interface ColumnProps {
  children: ReactNode;
  /** In an `aside` layout: `aside` is the narrow one, `rest` goes on below the wide one. `across`: below all, the whole width. */
  place?: 'aside' | 'rest' | 'across';
}

export function Column({ children, place }: ColumnProps) {
  return <div className={cx('ch-column', place && `ch-column-${place}`)}>{children}</div>;
}
