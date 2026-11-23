import { useRef, useState, type MouseEvent } from 'react';
import { cx } from '../cx';

export interface CarouselProps {
  images: string[];
  /** Names the photo set, for example the invitation's title. */
  label: string;
  /** Names each dot, for example "Photo 2"; when given, the dots are buttons. */
  photoLabel?: (n: number) => string;
  /** Greyscale photos (an invitation the member is not eligible for). */
  muted?: boolean;
  /** Extra classes for each photo, for example a hover zoom. */
  imageClassName?: string;
  className?: string;
}

/**
 * Swipe through photos: native horizontal scrolling with snap points, so a
 * finger or a trackpad moves it. The dots show where you are and jump to a
 * photo; one photo shows no dots.
 */
export function Carousel({ images, label, photoLabel, muted, imageClassName, className }: CarouselProps) {
  const track = useRef<HTMLDivElement>(null);
  const [index, setIndex] = useState(0);
  const many = images.length > 1;

  const go = (e: MouseEvent, i: number) => {
    e.stopPropagation();
    const el = track.current;
    el?.scrollTo({ left: i * el.clientWidth, behavior: 'smooth' });
  };

  return (
    <div className={cx('relative size-full', className)} role="group" aria-roledescription="carousel" aria-label={label}>
      <div
        ref={track}
        onScroll={(e) => {
          const el = e.currentTarget;
          setIndex(Math.round(el.scrollLeft / Math.max(1, el.clientWidth)));
        }}
        className={cx('no-scrollbar flex size-full', many && 'snap-x snap-mandatory overflow-x-auto overscroll-x-contain')}
      >
        {images.map((src, i) => (
          <img
            key={`${src}-${i}`}
            src={src}
            alt=""
            loading={i === 0 ? undefined : 'lazy'}
            draggable={false}
            className={cx('size-full shrink-0 snap-center object-cover transition-[filter] transition-base', muted && 'grayscale', imageClassName)}
          />
        ))}
      </div>
      {many ? (
        // Dots are circles; the current one stretches into a rounded bar. Each sits in a finger-sized button.
        <span className="pointer-events-none absolute inset-x-0 bottom-0 flex justify-center">
          {images.map((_, i) => {
            const dot = <span aria-hidden="true" className={cx('block h-1.5 rounded-round bg-on-photo shadow-sm transition-all transition-base', i === index ? 'w-4 opacity-100' : 'w-1.5 opacity-60')} />;
            return photoLabel ? (
              <button
                key={i}
                type="button"
                aria-label={photoLabel(i + 1)}
                aria-current={i === index ? 'true' : undefined}
                onClick={(e) => go(e, i)}
                className="tap pointer-events-auto flex h-7 min-w-6 items-center justify-center outline-focus focus-visible:outline-2"
              >
                {dot}
              </button>
            ) : (
              <span key={i} className="flex h-7 min-w-3 items-center justify-center">
                {dot}
              </span>
            );
          })}
        </span>
      ) : null}
    </div>
  );
}
