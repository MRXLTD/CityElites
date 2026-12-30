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
  /** Names each photo dot, for example "Photo 2". */
  photoLabel?: (n: number) => string;
  /** Greyscale photos. */
  muted?: boolean;
  /** Words on the photo, at its foot, as on a PhotoCard. */
  children?: ReactNode;
  className?: string;
}

/** A wide hero photograph for detail pages and sheets, always a card with room around it (user decision 2026-12-30); swipe when there are several. */
export function Cover({ src, images, alt = '', label = '', photoLabel, muted, children, className }: CoverProps) {
  const photos = images?.length ? images : src ? [src] : [];
  return (
    <div className={`group relative w-full overflow-hidden aspect-cover rounded-lg bg-surface-raised ring-1 ring-border ${className ?? ''}`}>
      {photos.length > 1 ? (
        <Carousel images={photos} label={label} photoLabel={photoLabel} muted={muted} marks={children ? 'line' : 'dots'} className="absolute inset-0" />
      ) : photos[0] ? (
        <img src={photos[0]} alt={alt} className={`absolute inset-0 size-full object-cover ${muted ? 'grayscale' : ''}`} />
      ) : null}
      {children ? (
        <>
          <span aria-hidden="true" className="ch-card-shade pointer-events-none absolute inset-0" />
          <div className="ch-photo-words pointer-events-none absolute inset-x-0 bottom-0 flex flex-col gap-1 p-4 text-on-photo">{children}</div>
        </>
      ) : null}
    </div>
  );
}
