import * as Dialog from '@radix-ui/react-dialog';
import type { ReactNode } from 'react';
import { Icon } from './Icon';

export interface SheetProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  description?: string;
  /** Accessible name for the close button. */
  closeLabel: string;
  children: ReactNode;
}

/**
 * One sheet pattern: a bottom drawer on phones, a centred dialog from the
 * md breakpoint up. Radix supplies focus trapping, Escape and screen-reader roles.
 */
export function Sheet({ open, onOpenChange, title, description, closeLabel, children }: SheetProps) {
  return (
    <Dialog.Root open={open} onOpenChange={onOpenChange}>
      <Dialog.Portal>
        <Dialog.Overlay className="ch-overlay fixed inset-0 z-40 bg-overlay" />
        <Dialog.Content
          className="ch-sheet glass fixed inset-x-0 bottom-0 z-50 max-h-dvh overflow-y-auto rounded-t-xl p-6 text-fg shadow-lg ring-1 ring-border md:inset-auto md:left-1/2 md:top-1/2 md:w-full md:max-w-xl md:-translate-x-1/2 md:-translate-y-1/2 md:rounded-xl"
        >
          <div className="mb-4 flex items-start justify-between gap-4">
            <div>
              <Dialog.Title className="font-display text-xl font-bold">{title}</Dialog.Title>
              {description ? (
                <Dialog.Description className="mt-1 text-sm text-fg-muted">{description}</Dialog.Description>
              ) : null}
            </div>
            <Dialog.Close
              aria-label={closeLabel}
              className="flex size-10 items-center justify-center rounded-pill bg-surface-raised text-fg outline-focus focus-visible:outline-2"
            >
              <Icon name="close" size="sm" />
            </Dialog.Close>
          </div>
          {children}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
