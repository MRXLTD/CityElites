import type { ReactNode } from 'react';
import { cx } from '../cx';
import { Carousel } from './Carousel';
import { glassTones, type StatusTone } from './Pill';

/** Solid enough to read on any photo. */
const tagTones = {
  accent: 'bg-action-gradient text-action-fg',
  neutral: 'glass text-fg',
} as const;

export interface PhotoCardProps {
  /** Cover photo. When missing, a neutral surface is used. */
  src?: string | null;
  /** Several photos to swipe through (the cover first); overrides `src`. */
  images?: string[];
  /** Describes the photo; leave empty when the title already says it. */
  alt?: string;
  /** A short line under the title, for example the brand. */
  eyebrow?: string;
  title: string;
  /** The card's name for screen readers, when the title alone is not enough to tell cards apart (start with the title). */
  label?: string;
  /** Accent line under the title, for example the value and date. */
  meta?: ReactNode;
  /** Top-left label on the photo, for example "New". */
  tag?: string;
  /** `neutral`: glass, for a quiet label. */
  tagTone?: keyof typeof tagTones;
  /** How a booking or invitation stands: glass in its colour (user decision 2026-12-26). */
  tagState?: StatusTone;
  /** Bottom-left on the photo: whose it is (an Avatar). */
  person?: ReactNode;
  /** Greyscale photo, for something the member cannot take up. */
  muted?: boolean;
  /** Bottom row, for example spots left. */
  footer?: ReactNode;
  /** Names each photo dot, for example "Photo 2". */
  photoLabel?: (n: number) => string;
  onClick?: () => void;
  className?: string;
}

/**
 * The poster card: a tall photograph (swipe for more), the words underneath.
 * The whole card opens it; the title is the button keyboards and screen
 * readers use, so the photo track can scroll freely (a button cannot hold a
 * scrolling area reliably).
 */
export function PhotoCard({ src, images, alt = '', eyebrow, title, label, meta, tag, tagTone = 'accent', tagState, person, muted, footer, photoLabel, onClick, className }: PhotoCardProps) {
  const photos = images?.length ? images : src ? [src] : [];
  return (
    // The title button below is the keyboard path; this only widens the pointer target.
    // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
    <div onClick={onClick} className={cx('group tap flex w-full flex-col text-left', onClick && 'cursor-pointer', className)}>
      <span className="relative block aspect-video w-full overflow-hidden rounded-lg bg-surface-raised ring-1 ring-border transition-transform transition-base group-active:scale-98">
        {photos.length > 1 ? (
          <Carousel images={photos} label={title} muted={muted} photoLabel={photoLabel} />
        ) : photos[0] ? (
          <img
            src={photos[0]}
            alt={alt}
            loading="lazy"
            className={cx('absolute inset-0 size-full object-cover', muted && 'grayscale')}
          />
        ) : null}
        {tag ? (
          <span
            className={cx(
              'ch-caps pointer-events-none absolute left-3 top-3 rounded-pill px-2.5 py-1 text-2xs',
              tagState ? glassTones[tagState] : cx('shadow-sm', tagTones[tagTone]),
            )}
          >
            {tag}
          </span>
        ) : null}
        {person ? <span className="pointer-events-none absolute bottom-2 left-2 flex md:bottom-3 md:left-3">{person}</span> : null}
      </span>
      {onClick ? (
        <button
          type="button"
          aria-label={label}
          onClick={(e) => {
            e.stopPropagation();
            onClick();
          }}
          className="mt-3 block text-left font-display text-base leading-snug tracking-tight text-fg outline-focus transition-colors transition-base group-hover:text-accent focus-visible:outline-2 focus-visible:outline-offset-4 md:text-lg"
        >
          {title}
        </button>
      ) : (
        <span className="mt-3 block font-display text-base leading-snug tracking-tight text-fg md:text-lg">{title}</span>
      )}
      {meta ? <span className="mt-1.5 flex flex-wrap gap-x-3 gap-y-0.5 text-sm text-fg-muted">{meta}</span> : null}
      {eyebrow ? <span className="mt-0.5 block truncate text-sm text-fg-muted">{eyebrow}</span> : null}
      {footer ? <span className="mt-1 flex flex-wrap items-center justify-between gap-2 text-sm text-fg-muted">{footer}</span> : null}
    </div>
  );
}
