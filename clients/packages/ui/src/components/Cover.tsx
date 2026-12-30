import type { ReactNode } from 'react';
import { Carousel } from './Carousel';

export interface CoverProps {
  src?: string | null;
  /** Several photos to swipe through (the cover first); overrides `src`. */
  images?: string[];
  /** Describes the photo; leave empty when the title already says it. */
  alt?: string;
  /** Names a photo set (needed with several `images`). */
  label?: string;
  /** Names the way to each photo, for example "Photo 2". */
  photoLabel?: (n: number) => string;
  /** Greyscale photos. */
  muted?: boolean;
  /** How it stands (a Pill), at the top left (user decision 2026-12-30). */
  tag?: ReactNode;
  /** Words on the photo, at its foot, as on a PhotoCard. */
  children?: ReactNode;
  className?: string;
}

/** A wide hero photograph for detail pages and sheets, always a card with room around it (user decision 2026-12-30); swipe when there are several. */
export function Cover({ src, images, alt = '', label = '', photoLabel, muted, tag, children, className }: CoverProps) {
  const photos = images?.length ? images : src ? [src] : [];
  // On phones the strip of small photos needs its height, below the drawer's own button.
  const several = !!children && photos.length > 1;
  return (
    <div className={`group relative flex w-full flex-col justify-end overflow-hidden ${several ? 'min-h-60 md:min-h-fit md:aspect-cover' : 'min-h-fit aspect-cover'} rounded-lg bg-surface-raised ring-1 ring-border ${className ?? ''}`}>
      {photos.length > 1 ? (
        <div className="absolute inset-0"><Carousel images={photos} label={label} photoLabel={photoLabel} muted={muted} /></div>
      ) : photos[0] ? (
        <img src={photos[0]} alt={alt} className={`absolute inset-0 size-full object-cover ${muted ? 'grayscale' : ''}`} />
      ) : null}
      {tag ? <span className="pointer-events-none absolute top-4 left-4 flex">{tag}</span> : null}
      {children ? (
        <>
          <span aria-hidden="true" className="ch-card-shade pointer-events-none absolute inset-0" />
          <div className={`ch-photo-words pointer-events-none relative flex flex-col justify-end gap-1.5 p-4 text-on-photo ${tag ? 'pt-14' : ''} ${photos.length > 1 ? 'pr-16' : ''}`}>{children}</div>
        </>
      ) : null}
    </div>
  );
}
