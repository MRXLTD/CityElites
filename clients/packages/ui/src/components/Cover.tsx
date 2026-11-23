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
  /** Edge to edge, no rounding (top of a sheet). */
  flush?: boolean;
  className?: string;
}

/** A wide hero photograph for detail pages and sheets; swipe when there are several. */
export function Cover({ src, images, alt = '', label = '', photoLabel, muted, flush, className }: CoverProps) {
  const shape = flush ? 'aspect-video' : 'aspect-video rounded-lg ring-1 ring-border lg:aspect-21/9';
  const photos = images?.length ? images : src ? [src] : [];
  return (
    <div className={`group relative w-full overflow-hidden bg-surface-raised ${shape} ${className ?? ''}`}>
      {photos.length > 1 ? (
        <Carousel images={photos} label={label} photoLabel={photoLabel} muted={muted} className="absolute inset-0" />
      ) : photos[0] ? (
        <img src={photos[0]} alt={alt} className={`absolute inset-0 size-full object-cover ${muted ? 'grayscale' : ''}`} />
      ) : null}
    </div>
  );
}
