import { cardFinishBackground, cardFinishes, cardStatuses, statusAllows, type CardStatus } from '@collabhub/tokens';
import { useCallback, useEffect, useRef, useState } from 'react';
import { cx } from '../cx';
import { Card } from './Card';

export interface CardFinishGroup {
  /** The status's name, e.g. "Insider". */
  title: string;
  /** Said while its finishes are in front: "Your status" or "Reach Insider"; empty for a status already passed. */
  note: string;
}

const statusOf = (finish: string): CardStatus => cardFinishes.find((f) => f.name === finish)?.status ?? 'member';
const sectionsOf = (strip: HTMLElement | null) => [...(strip?.querySelectorAll<HTMLElement>('[data-status]') ?? [])];

/**
 * The member card's finishes on one strip that scrolls sideways, under the
 * statuses that unlock them (Card settings; user decision 2026-12-24). A status
 * brings its finishes to the front, and scrolling lights the status of the
 * finishes in front. Those above the member's own status are greyed out and
 * cannot be picked (no lock icons: user decision 2026-12-18). Desktop has room
 * for all of them: each status stands over its own.
 */
export function CardFinishPicker({
  label,
  value,
  status,
  groups,
  onChange,
}: {
  label: string;
  value: string;
  /** The member's status. */
  status: string;
  groups: Record<CardStatus, CardFinishGroup>;
  onChange: (name: string) => void;
}) {
  const strip = useRef<HTMLDivElement>(null);
  const [front, setFront] = useState<CardStatus>(statusOf(value));

  const bring = useCallback((wanted: CardStatus, behavior: ScrollBehavior) => {
    const sections = sectionsOf(strip.current);
    const section = sections.find((el) => el.dataset.status === wanted);
    // The strip's own margin stays before the first card.
    if (section) strip.current?.scrollTo?.({ left: section.offsetLeft - sections[0]!.offsetLeft, behavior });
    setFront(wanted);
  }, []);

  // Opens at the finish in use and follows a new one.
  const opened = useRef(false);
  useEffect(() => {
    bring(statusOf(value), opened.current ? 'smooth' : 'instant');
    opened.current = true;
  }, [value, bring]);

  const follow = () => {
    const el = strip.current;
    if (!el) return;
    const sections = sectionsOf(el);
    // In front: past the strip's edge by less than half a card.
    const line = el.scrollLeft + (sections[0]?.offsetLeft ?? 0) + 40;
    const inFront = sections.filter((s) => s.offsetLeft <= line).pop();
    if (inFront) setFront(inFront.dataset.status as CardStatus);
  };

  const note = (s: CardStatus, className?: string) => (
    <span className={cx('text-xs', s === status ? 'text-accent' : 'text-fg-muted', className)}>{groups[s].note}</span>
  );

  return (
    <div className="flex flex-col gap-2">
      <div className="flex items-baseline justify-between gap-3 px-4">
        <h2 className="ch-caps text-2xs text-fg-muted">{label}</h2>
        <span aria-live="polite" className="lg:hidden">
          {note(front)}
        </span>
      </div>
      <Card tone="list" padding="none">
        {/* One row of the list, so no line between the words and the cards. */}
        <div>
        <div className="flex gap-5 px-4 pt-1 lg:hidden">
          {cardStatuses.map((s) => (
            <button
              key={s}
              type="button"
              aria-pressed={s === front}
              onClick={() => bring(s, 'smooth')}
              className={cx(
                'tap h-11 rounded-sm font-display text-sm whitespace-nowrap outline-focus transition-colors transition-base focus-visible:outline-2',
                s === front ? 'text-accent' : 'text-fg-muted',
              )}
            >
              {groups[s].title}
            </button>
          ))}
        </div>
        <div ref={strip} role="radiogroup" aria-label={label} onScroll={follow} className="ch-finishes no-scrollbar">
          {cardStatuses.map((s) => {
            const open = statusAllows(status, s);
            return (
              <div key={s} data-status={s} className="flex flex-col gap-3">
                <div className="max-lg:hidden">
                  <h3 className="font-display text-sm whitespace-nowrap">{groups[s].title}</h3>
                  {note(s, 'block h-5 whitespace-nowrap')}
                </div>
                <div className="ch-finish-group">
                  {cardFinishes
                    .filter((f) => f.status === s)
                    .map((f) => {
                      const on = f.name === value;
                      return (
                        <button
                          key={f.name}
                          type="button"
                          role="radio"
                          aria-checked={on}
                          aria-disabled={!open}
                          disabled={!open}
                          aria-label={open ? f.label : `${f.label}, ${groups[s].note}`}
                          onClick={() => open && onChange(f.name)}
                          className="tap group flex flex-col items-center gap-2 rounded-md outline-focus focus-visible:outline-2 disabled:cursor-not-allowed"
                        >
                          {/* Greyed out inside a clearer edge: even a black one is still seen on a black page. */}
                          <span
                            className={cx(
                              'relative aspect-card w-full rounded-md transition-transform transition-base',
                              on ? 'shadow-sm ring-2 ring-fg ring-offset-2 ring-offset-surface' : 'scale-90 ring-1',
                              !on && (open ? 'ring-border' : 'ring-border-strong'),
                              open && 'group-active:scale-95',
                            )}
                          >
                            <span style={{ backgroundImage: cardFinishBackground(f) }} className={cx('absolute inset-0 rounded-md', !open && 'ch-greyed')} />
                          </span>
                          <span className={cx('text-xs whitespace-nowrap', on ? 'text-fg' : open ? 'text-fg-muted' : 'text-fg-subtle')}>{f.label}</span>
                        </button>
                      );
                    })}
                </div>
              </div>
            );
          })}
        </div>
        </div>
      </Card>
    </div>
  );
}
