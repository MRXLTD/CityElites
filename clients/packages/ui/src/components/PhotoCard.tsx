import type { ReactNode } from 'react';
import { cx } from '../cx';
import { Carousel } from './Carousel';
import { Icon } from './Icon';
import type { IconName } from './icons';
import { glassTones, type StatusTone } from './Pill';

/** Solid enough to read on any photo. */
const tagTones = {
  accent: 'bg-action-gradient text-action-fg',
  neutral: 'glass text-fg ring-1 ring-border',
} as const;

export interface PhotoCardProps {
  /** Cover photo. When missing, a neutral surface is used. */
  src?: string | null;
  /** Several photos to swipe through (the cover first); overrides `src`. Tall cards show the cover alone. */
  images?: string[];
  /**
   * `wide`: one in a row on phones, the words large on it. `low`: the same for what is
   * booked. `tall`: two in a row, where more must fit (user decision 2026-12-30).
   */
  shape?: 'wide' | 'low' | 'tall';
  /** A short line above the title, for example the brand; below it on tall cards. */
  eyebrow?: string;
  title: string;
  /** The card's name for screen readers, when the title alone is not enough to tell cards apart (start with the title). */
  label?: string;
  /** What else there is to know, each with its icon (tall cards: a line each, without). */
  facts?: { icon: IconName; text: string }[];
  /** A label on the photo, for example "New". */
  tag?: string;
  tagIcon?: IconName;
  /** `neutral`: glass, for a quiet label. */
  tagTone?: keyof typeof tagTones;
  /** How a booking or invitation stands: glass in its colour (user decision 2026-12-26). */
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

/**
 * An invitation or a booking as a photo with its words on it (user decision
 * 2026-12-30). The whole card opens it; the title is the button keyboards and
 * screen readers use, so the photo track can scroll freely (a button cannot
 * hold a scrolling area reliably).
 */
export function PhotoCard({ src, images, shape = 'wide', eyebrow, title, label, facts = [], tag, tagIcon, tagTone = 'accent', tagState, person, corner, muted, photoLabel, onClick, className }: PhotoCardProps) {
  const tall = shape === 'tall';
  const all = images?.length ? images : src ? [src] : [];
  const photos = tall ? all.slice(0, 1) : all;
  const name = cx('block w-full text-left font-display leading-tight tracking-tight text-on-photo', tall ? 'line-clamp-3 text-lg md:text-xl' : 'line-clamp-2 text-2xl');
  return (
    // The title button below is the keyboard path; this only widens the pointer target.
    // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
    <div
      onClick={onClick}
      className={cx(
        'group tap relative block w-full overflow-hidden rounded-lg bg-surface-raised text-left ring-1 ring-border transition-transform transition-base active:scale-98 has-focus-visible:outline-2 has-focus-visible:outline-focus has-focus-visible:outline-offset-2',
        `ch-card-${shape}`,
        onClick && 'cursor-pointer',
        className,
      )}
    >
      {/* The same element, tall or wide: a card that changes its shape keeps its photo. */}
      {all.length > 1 ? (
        <Carousel images={photos} label={title} muted={muted} photoLabel={photoLabel} dots="top" className="absolute inset-0" />
      ) : photos[0] ? (
        <img src={photos[0]} alt="" loading="lazy" className={cx('absolute inset-0 size-full object-cover', muted && 'grayscale')} />
      ) : null}
      <span aria-hidden="true" className="ch-card-shade pointer-events-none absolute inset-0" />
      {person ? <span className={cx('pointer-events-none absolute flex', tall ? 'left-3 top-3 md:left-4 md:top-4' : 'left-4 top-4 md:left-5 md:top-5')}>{person}</span> : null}
      {tag ? (
        <span
          className={cx(
            'ch-photo-tag ch-caps pointer-events-none absolute flex items-center gap-1.5 rounded-pill py-1 text-2xs',
            // Tighter on a narrow card: its longest words stand beside the heart.
            tall ? 'ch-caps-tight top-3 px-2 md:top-4' : 'top-4 px-2.5 md:top-5',
            person ? (tall ? 'right-3 md:right-4' : 'right-4 md:right-5') : tall ? 'left-3 md:left-4' : 'left-4 md:left-5',
            tagState ? glassTones[tagState] : tagTones[tagTone],
          )}
        >
          {tagIcon ? <Icon name={tagIcon} size="xs" /> : null}
          {tag}
        </span>
      ) : null}
      {corner ? (
        // Its own button: a tap on it does not open the card.
        // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
        <span onClick={(e) => e.stopPropagation()} className={cx('absolute z-10 flex', tall ? 'right-1 top-1' : 'right-2 top-2')}>
          {corner}
        </span>
      ) : null}
      <span className={cx('pointer-events-none absolute inset-x-0 bottom-0 flex flex-col text-on-photo', tall ? 'gap-0.5 p-3 md:p-4' : 'gap-1.5 p-4 md:p-5')}>
        {eyebrow && !tall ? <span className="ch-caps truncate text-2xs opacity-85">{eyebrow}</span> : null}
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
        {eyebrow && tall ? <span className="mt-0.5 truncate text-sm opacity-85">{eyebrow}</span> : null}
        {facts.length ? (
          tall ? (
            facts.map((f) => <span key={f.icon} className="truncate text-sm opacity-85">{f.text}</span>)
          ) : (
            <span className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
              {facts.map((f) => (
                <span key={f.icon} className="flex min-w-0 items-center gap-1.5">
                  <Icon name={f.icon} size="sm" />
                  <span className="truncate">{f.text}</span>
                </span>
              ))}
            </span>
          )
        ) : null}
      </span>
    </div>
  );
}
