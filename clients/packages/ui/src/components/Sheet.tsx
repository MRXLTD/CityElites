import * as Dialog from '@radix-ui/react-dialog';
import { useRef, useState, type PointerEvent, type ReactNode } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';

export interface SheetProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description?: string;
  /** Accessible name for the close button. */
  closeLabel: string;
  /** Hide the visible title (the content brings its own, e.g. a cover). */
  bare?: boolean;
  /** Room for two columns on desktops, where pages have them too (`useWide`). */
  wide?: boolean;
  /** A narrow window of glass over a page that is blurred more than usual: logging in. */
  glass?: boolean;
  /** Pinned under the content: the primary action. */
  footer?: ReactNode;
  children: ReactNode;
}

/**
 * One sheet pattern: a drawer with a grab handle on phones and tablets
 * (drag it down to dismiss) and a centred dialog on desktop. Radix supplies
 * focus trapping, Escape and screen-reader roles.
 */
export function Sheet({ open, onOpenChange, title, description, closeLabel, bare, wide, glass, footer, children }: SheetProps) {
  const start = useRef<number | null>(null);
  const [drag, setDrag] = useState(0);

  const down = (e: PointerEvent) => {
    start.current = e.clientY;
    (e.target as HTMLElement).setPointerCapture?.(e.pointerId);
  };
  const move = (e: PointerEvent) => {
    if (start.current !== null) setDrag(Math.max(0, e.clientY - start.current));
  };
  const up = () => {
    if (drag > 90) onOpenChange(false);
    start.current = null;
    setDrag(0);
  };

  return (
    <Dialog.Root open={open} onOpenChange={onOpenChange}>
      <Dialog.Portal>
        <Dialog.Overlay className={cx(glass && 'ch-overlay-deep', 'ch-overlay fixed inset-0 z-40 bg-overlay')} />
        <Dialog.Content
          style={drag ? { transform: `translateY(${drag}px)`, transition: 'none' } : undefined}
          className={cx(wide && 'ch-sheet-wide', glass ? 'ch-sheet-glass glass' : 'bg-bg', 'ch-sheet max-h-sheet fixed inset-x-0 bottom-0 z-50 flex flex-col overflow-hidden rounded-t-xl text-fg shadow-lg ring-1 ring-border md:inset-x-auto md:left-1/2 md:w-full md:max-w-3xl md:-translate-x-1/2 lg:bottom-auto lg:top-1/2 lg:max-w-2xl lg:-translate-y-1/2 lg:rounded-xl')}
          aria-describedby={description ? undefined : undefined}
        >
          <div onPointerDown={down} onPointerMove={move} onPointerUp={up} onPointerCancel={up} className="tap flex shrink-0 cursor-grab justify-center pb-1 pt-2.5 lg:hidden">
            <span aria-hidden="true" className="h-1.5 w-10 rounded-pill bg-border-strong" />
          </div>
          <div className={cx('flex shrink-0 items-start justify-between gap-4 px-5 pb-3 pt-1 lg:pt-5', bare && 'ch-sheet-over')}>
            <div className={bare ? 'sr-only' : 'min-w-0'}>
              <Dialog.Title className="font-display text-2xl ch-head tracking-tight">{title}</Dialog.Title>
              {description ? <Dialog.Description className="mt-1 text-sm text-fg-muted">{description}</Dialog.Description> : null}
            </div>
            <Dialog.Close
              aria-label={closeLabel}
              className="tap ml-auto flex size-9 shrink-0 items-center justify-center rounded-round bg-surface-raised text-fg outline-focus active:scale-95 focus-visible:outline-2"
            >
              <Icon name="close" size="sm" />
            </Dialog.Close>
          </div>
          <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-6">{children}</div>
          {footer ? <div className="shrink-0 border-t border-border px-5 pb-safe pt-3"><div className="pb-4">{footer}</div></div> : null}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
