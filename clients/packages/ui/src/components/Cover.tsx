export interface CoverProps {
  src?: string | null;
  /** Describes the photo; leave empty when the title already says it. */
  alt?: string;
  /** Edge to edge, no rounding (top of a sheet). */
  flush?: boolean;
  className?: string;
}

/** A wide hero photograph for detail pages and sheets. */
export function Cover({ src, alt = '', flush, className }: CoverProps) {
  const shape = flush ? 'aspect-video' : 'aspect-video rounded-lg ring-1 ring-border lg:aspect-21/9';
  return (
    <div className={`relative w-full overflow-hidden bg-surface-raised ${shape} ${className ?? ''}`}>
      {src ? <img src={src} alt={alt} className="absolute inset-0 size-full object-cover" /> : null}
    </div>
  );
}
