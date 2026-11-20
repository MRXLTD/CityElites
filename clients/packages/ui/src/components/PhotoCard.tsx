import type { ReactNode } from 'react';
import { cx } from '../cx';
import { Carousel } from './Carousel';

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
  /** Accent line under the title, for example the value and date. */
  meta?: ReactNode;
  /** Top-left label on the photo, for example "New". */
  tag?: string;
  /** `neutral` for a quiet label, for example "Ineligible". */
  tagTone?: 'accent' | 'neutral';
  /** Greyscale photo, for something the member cannot take up. */
  muted?: boolean;
  /** Bottom row, for example spots left. */
  footer?: ReactNode;
  /** Previous / next photo labels (arrow buttons on pointer devices). */
  prevLabel?: string;
  nextLabel?: string;
  onClick?: () => void;
  className?: string;
}

/**
 * The poster card: a tall photograph (swipe for more), the words underneath.
 * The whole card opens it; the title is the button keyboards and screen
 * readers use, so the photo track can scroll freely (a button cannot hold a
 * scrolling area reliably).
 */
export function PhotoCard({ src, images, alt = '', eyebrow, title, meta, tag, tagTone = 'accent', muted, footer, prevLabel, nextLabel, onClick, className }: PhotoCardProps) {
  const photos = images?.length ? images : src ? [src] : [];
  return (
    // The title button below is the keyboard path; this only widens the pointer target.
    // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
    <div onClick={onClick} className={cx('group tap flex w-full flex-col text-left', onClick && 'cursor-pointer', className)}>
      <span className="relative block aspect-video w-full overflow-hidden rounded-lg bg-surface-raised ring-1 ring-border transition-transform transition-base group-active:scale-98">
        {photos.length > 1 ? (
          <Carousel images={photos} label={title} muted={muted} prevLabel={prevLabel} nextLabel={nextLabel} imageClassName="transition-transform transition-slow group-hover:scale-105" />
        ) : photos[0] ? (
          <img
            src={photos[0]}
            alt={alt}
            loading="lazy"
            className={cx('absolute inset-0 size-full object-cover transition-transform transition-slow group-hover:scale-105', muted && 'grayscale')}
          />
        ) : null}
        {tag ? (
          <span
            className={cx(
              'ch-caps pointer-events-none absolute left-3 top-3 rounded-pill px-2.5 py-1 text-2xs shadow-sm',
              tagTone === 'neutral' ? 'glass text-fg' : 'bg-action-gradient text-action-fg',
            )}
          >
            {tag}
          </span>
        ) : null}
      </span>
      {onClick ? (
        <button
          type="button"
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
