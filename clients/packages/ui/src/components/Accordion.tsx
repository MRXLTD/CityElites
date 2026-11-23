import { useId, useState, type ReactNode } from 'react';
import { cx } from '../cx';

export interface AccordionItem {
  key: string;
  title: string;
  body: ReactNode;
}

export interface AccordionProps {
  items: readonly AccordionItem[];
  className?: string;
}

/**
 * Questions that open in place: the answer unfolds to its own height and fades
 * in, the plus turns into a minus, and opening one folds the other away.
 * Instant for reduced-motion users.
 */
export function Accordion({ items, className }: AccordionProps) {
  const id = useId();
  const [open, setOpen] = useState<string | null>(null);
  return (
    <div className={cx('divide-y divide-border border-y border-border', className)}>
      {items.map((item) => {
        const shown = open === item.key;
        return (
          <div key={item.key}>
            <h3>
              <button
                type="button"
                id={`${id}-${item.key}-q`}
                aria-expanded={shown}
                aria-controls={`${id}-${item.key}-a`}
                onClick={() => setOpen(shown ? null : item.key)}
                className="tap group flex w-full items-center justify-between gap-6 py-6 text-left outline-focus focus-visible:outline-2"
              >
                <span className={cx('font-display text-lg transition-colors transition-base md:text-xl', shown ? 'text-accent' : 'text-fg group-hover:text-accent')}>{item.title}</span>
                <span aria-hidden="true" data-open={shown || undefined} className="ch-plus text-accent" />
              </button>
            </h3>
            {/* Closed answers are inert: unreachable by keyboard and unread. */}
            <div id={`${id}-${item.key}-a`} role="region" aria-labelledby={`${id}-${item.key}-q`} inert={!shown} data-open={shown || undefined} className="ch-fold">
              <div>
                <div className="max-w-3xl pb-7 leading-relaxed text-fg-muted">{item.body}</div>
              </div>
            </div>
          </div>
        );
      })}
    </div>
  );
}
