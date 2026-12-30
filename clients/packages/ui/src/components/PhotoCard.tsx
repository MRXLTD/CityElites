import type { ReactNode } from 'react';
import { cx } from '../cx';
import { Carousel } from './Carousel';
import { Icon } from './Icon';
import type { IconName } from './icons';
import { glassTones, type StatusTone } from './Pill';

export interface PhotoCardProps {
  /** Cover photo. When missing, a neutral surface is used. */
  src?: string | null;
  /** Several photos to swipe through (the cover first); overrides `src`. Small cards show the cover alone. */
  images?: string[];
  /**
   * `large`: one in a row on phones, twice as wide as high. `small`: two in a row,
   * where more must fit, in a bank card's proportions. None is ever higher than it
   * is wide (user decisions 2026-12-30).
   */
  shape?: 'large' | 'small';
  /** A short line above the title, for example the brand; below it on small cards. */
  eyebrow?: string;
  title: string;
  /** The card's name for screen readers, when the title alone is not enough to tell cards apart (start with the title). */
  label?: string;
  /** What else there is to know, each with its icon (small cards: a line each, without). */
  facts?: { icon: IconName; text: string }[];
  /** A label on the photo, for example "New". */
  tag?: string;
  tagIcon?: IconName;
  /** Always glass, in the colour of what it says (user decision 2026-12-30). */
  tagState?: StatusTone;
  /** Whose it is (an Avatar), at the top left; the label moves to the right. */
  person?: ReactNode;
  /** A round button of its own at the top right (the heart). */
  corner?: ReactNode;
  /** Greyscale photo, for something the member cannot take up. */
  muted?: boolean;
  /** Names each photo dot, for example "Photo 2". */
  photoLabel?: (n: number) => string;
  onClick?: () => void;
  className?: string;
}

/** Dates, places and rewards on a photo. `line`: one line, what does not fit beside the others is left out; the first ones matter most. */
export function PhotoFacts({ facts, line }: { facts: { icon: IconName; text: string }[]; line?: boolean }) {
  return (
    <span className={cx('flex flex-wrap gap-x-4 text-sm', line ? 'h-5 overflow-hidden' : 'gap-y-1')}>
      {facts.map((f) => (
        <span key={f.icon} className="flex min-w-0 items-center gap-1.5">
          <Icon name={f.icon} size="sm" />
          <span className="truncate">{f.text}</span>
        </span>
      ))}
    </span>
  );
}

/**
 * An invitation or a booking as a photo with its words on it (user decision
 * 2026-12-30). The whole card opens it; the title is the button keyboards and
 * screen readers use, so the photo track can scroll freely (a button cannot
 * hold a scrolling area reliably).
 */
export function PhotoCard({ src, images, shape = 'large', eyebrow, title, label, facts = [], tag, tagIcon, tagState = 'accent', person, corner, muted, photoLabel, onClick, className }: PhotoCardProps) {
  const small = shape === 'small';
  const all = images?.length ? images : src ? [src] : [];
  const photos = small ? all.slice(0, 1) : all;
  const name = cx('block w-full text-left font-display tracking-tight text-on-photo line-clamp-2', small ? 'ch-card-title' : 'text-xl leading-tight');
  return (
    // The title button below is the keyboard path; this only widens the pointer target.
    // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
    <div
      onClick={onClick}
      className={cx(
        'group tap relative block w-full overflow-hidden rounded-lg bg-surface-raised text-left ring-1 ring-border transition-transform transition-base active:scale-98 has-focus-visible:outline-2 has-focus-visible:outline-focus has-focus-visible:outline-offset-2',
        'ch-card-photo',
        !small && 'ch-card-wide',
        onClick && 'cursor-pointer',
        className,
      )}
    >
      {/* The same element, small or wide: a card that changes its size keeps its photo. */}
      {all.length > 1 ? (
        <Carousel images={photos} label={title} muted={muted} photoLabel={photoLabel} dots="top" className="absolute inset-0" />
      ) : photos[0] ? (
        <img src={photos[0]} alt="" loading="lazy" className={cx('absolute inset-0 size-full object-cover', muted && 'grayscale')} />
      ) : null}
      <span aria-hidden="true" className="ch-card-shade pointer-events-none absolute inset-0" />
      {person ? <span className={cx('pointer-events-none absolute flex', small ? 'left-2.5 top-2.5' : 'left-4 top-3')}>{person}</span> : null}
      {tag ? (
        <span
          className={cx(
            'ch-photo-tag ch-caps pointer-events-none absolute flex items-center gap-1.5 rounded-pill text-2xs',
            // Tighter on a narrow card: its longest words stand beside the heart.
            small ? 'ch-caps-tight top-2.5 px-2 py-0.5' : 'top-3 px-2.5 py-1',
            person ? (small ? 'right-2.5' : 'right-4') : small ? 'left-2.5' : 'left-4',
            glassTones[tagState],
          )}
        >
          {tagIcon ? <Icon name={tagIcon} size="xs" /> : null}
          {tag}
        </span>
      ) : null}
      {corner ? (
        // Its own button: a tap on it does not open the card.
        // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
        <span onClick={(e) => e.stopPropagation()} className={cx('absolute z-10 flex', small ? 'right-1 top-1' : 'right-2 top-2')}>
          {corner}
        </span>
      ) : null}
      <span className={cx('pointer-events-none absolute inset-x-0 bottom-0 flex flex-col text-on-photo', small ? 'p-2.5' : 'gap-1 p-4')}>
        {eyebrow && !small ? <span className="ch-caps truncate text-2xs opacity-85">{eyebrow}</span> : null}
        {onClick ? (
          <button
            type="button"
            aria-label={label}
            onClick={(e) => {
              e.stopPropagation();
              onClick();
            }}
            className={cx(name, 'pointer-events-auto outline-none')}
          >
            {title}
          </button>
        ) : (
          <span className={name}>{title}</span>
        )}
        {eyebrow && small ? <span className="mt-px truncate text-xs leading-tight opacity-85">{eyebrow}</span> : null}
        {facts.length ? (
          small ? (
            facts.map((f) => <span key={f.icon} className="truncate text-xs leading-tight opacity-85">{f.text}</span>)
          ) : (
            <PhotoFacts facts={facts} line />
          )
        ) : null}
      </span>
    </div>
  );
}
