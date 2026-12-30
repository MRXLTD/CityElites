import type { ReactNode } from 'react';
import { cx } from '../cx';
import { initials } from './Avatar';
import { Icon } from './Icon';
import type { IconName } from './icons';
import { glassTones, type StatusTone } from './Pill';

export interface PhotoCardProps {
  /** Cover photo. When missing, a neutral surface is used. */
  src?: string | null;
  /** All its photos, the cover first; overrides `src`. The cover fills the card, the others are small round previews at its foot, however many there are (user decision 2026-12-30). */
  images?: string[];
  /**
   * `large`: one in a row on phones, twice as wide as high, its words on the photo.
   * `small`: two in a row, where more must fit: a photo in a bank card's
   * proportions with the words below it (user decisions 2026-12-30).
   */
  shape?: 'large' | 'small';
  /** Without a photo: this person's initials. */
  initialsOf?: string;
  /** A short line above the title, for example the brand; below it on small cards. */
  eyebrow?: string;
  title: string;
  /** The card's name for screen readers, when the title alone is not enough to tell cards apart (start with the title). */
  label?: string;
  /** What else there is to know, each with its icon (small cards: one line, without). */
  facts?: { icon: IconName; text: string }[];
  /** A label on the photo, for example "New". */
  tag?: string;
  tagIcon?: IconName;
  /** Always glass, in the colour of what it says (user decision 2026-12-30). */
  tagState?: StatusTone;
  /** Whose it is (an Avatar), at the top left; the label moves to the right. */
  person?: ReactNode;
  /** The label at the right, also without anybody's photo. */
  tagRight?: boolean;
  /** A round button of its own at the top right (the heart). */
  corner?: ReactNode;
  /** Greyscale photo, for something the member cannot take up. */
  muted?: boolean;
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

/** Only to look at: a card has nothing to swipe, all its photos are there after opening. */
function Previews({ photos, small, muted }: { photos: string[]; small: boolean; muted?: boolean }) {
  if (!photos.length) return null;
  const size = small ? 'size-5' : 'size-7';
  const more = photos.length - 2;
  return (
    <span aria-hidden="true" className="ch-photo-tag flex gap-1 rounded-pill p-1 ring-1 ring-border">
      {photos.slice(0, more === 1 ? 3 : 2).map((x) => <img key={x} src={x} alt="" loading="lazy" className={cx(size, 'rounded-round object-cover', muted && 'grayscale')} />)}
      {more > 1 ? <span className={cx(size, 'flex items-center justify-center rounded-round bg-on-photo/15 text-2xs text-on-photo')}>+{more}</span> : null}
    </span>
  );
}

/**
 * An invitation or a booking as a photo with its words (user decision 2026-12-30).
 * The whole card opens it; the title is the button keyboards and screen readers use,
 * as the heart is a button of its own.
 */
export function PhotoCard({ src, images, shape = 'large', initialsOf, eyebrow, title, label, facts = [], tag, tagIcon, tagState = 'accent', person, tagRight = !!person, corner, muted, onClick, className }: PhotoCardProps) {
  const small = shape === 'small';
  const photos = images?.length ? images : src ? [src] : [];
  const previews = <Previews photos={photos.slice(1)} small={small} muted={muted} />;
  const name = cx('block w-full text-left font-display tracking-tight line-clamp-2', small ? 'ch-card-title' : 'text-xl leading-tight text-on-photo');
  const heading = onClick ? (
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
  );
  return (
    // The title button below is the keyboard path; this only widens the pointer target.
    // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
    <div
      onClick={onClick}
      className={cx('group tap block w-full min-w-0 rounded-lg text-left transition-transform transition-base active:scale-98 has-focus-visible:outline-2 has-focus-visible:outline-focus has-focus-visible:outline-offset-2', onClick && 'cursor-pointer', className)}
    >
      <div className={cx('ch-card-photo relative overflow-hidden rounded-lg bg-surface-raised ring-1 ring-border', !small && 'ch-card-wide')}>
        {/* The same element, small or large: a card that changes its size keeps its photo. */}
        {photos[0] ? (
          <img src={photos[0]} alt="" loading="lazy" className={cx('absolute inset-0 size-full object-cover', muted && 'grayscale')} />
        ) : initialsOf ? (
          <span aria-hidden="true" className="ch-head absolute inset-x-0 top-1/4 text-center font-display text-6xl text-fg-subtle">{initials(initialsOf)}</span>
        ) : null}
        {small ? null : <span aria-hidden="true" className="ch-card-shade pointer-events-none absolute inset-0" />}
        {person ? <span className={cx('pointer-events-none absolute flex', small ? 'left-2.5 top-2.5' : 'left-4 top-3')}>{person}</span> : null}
        {tag ? (
          <span
            className={cx(
              'ch-photo-tag ch-caps pointer-events-none absolute flex items-center gap-1.5 rounded-pill text-2xs',
              // Tighter on a narrow card: its longest words stand beside the heart.
              small ? 'ch-caps-tight top-2.5 px-2 py-0.5' : 'top-3 px-2.5 py-1',
              tagRight ? (small ? 'right-2.5' : 'right-4') : small ? 'left-2.5' : 'left-4',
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
        {small ? <span className="pointer-events-none absolute right-2 bottom-2 flex">{previews}</span> : (
          <span className="pointer-events-none absolute inset-x-0 bottom-0 flex items-end gap-3 p-4 text-on-photo">
            <span className="flex min-w-0 flex-1 flex-col gap-1">
              {eyebrow ? <span className="ch-caps truncate text-2xs opacity-85">{eyebrow}</span> : null}
              {heading}
              {facts.length ? <PhotoFacts facts={facts} line /> : null}
            </span>
            <span className="-mr-1 flex shrink-0">{previews}</span>
          </span>
        )}
      </div>
      {small ? (
        // Half a phone is too narrow for words on a photo: they stand below it, the photo stays clear (user decision 2026-12-30).
        <div className="flex min-w-0 flex-col pt-2">
          {heading}
          {eyebrow ? <span className="mt-0.5 truncate text-sm text-fg-muted">{eyebrow}</span> : null}
          {facts.length ? <span className="truncate text-sm text-fg-muted">{facts.map((x) => x.text).join(' · ')}</span> : null}
        </div>
      ) : null}
    </div>
  );
}
