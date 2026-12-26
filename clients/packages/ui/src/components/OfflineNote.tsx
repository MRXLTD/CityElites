import type { ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Icon } from './Icon';

/** Stays in the middle of the screen while a page has nothing to show without internet. */
export function OfflineNote({ children }: { children: ReactNode }) {
  return createPortal(
    <div role="status" className="pointer-events-none fixed inset-0 z-30 flex items-center justify-center p-5">
      <span className="flex max-w-sm flex-col items-center gap-3 rounded-lg bg-surface p-5 text-center text-sm text-fg shadow-lg ring-1 ring-border">
        <Icon name="globe" />
        {children}
      </span>
    </div>,
    document.body,
  );
}
