import { useRef, useState, type MouseEvent } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';

export interface CarouselProps {
  images: string[];
  /** Names the photo set, for example the invitation's title. */
  label: string;
  /** Previous / next labels; when given, arrow buttons show on pointer devices. */
  prevLabel?: string;
  nextLabel?: string;
  /** Greyscale photos (an invitation the member is not eligible for). */
  muted?: boolean;
  /** Extra classes for each photo, for example a hover zoom. */
  imageClassName?: string;
  className?: string;
}

/**
 * Swipe through photos: native horizontal scrolling with snap points, so a
 * finger, a trackpad or the arrow buttons all move it. Dots show where you
 * are; one photo shows no dots.
 */
export function Carousel({ images, label, prevLabel, nextLabel, muted, imageClassName, className }: CarouselProps) {
  const track = useRef<HTMLDivElement>(null);
  const [index, setIndex] = useState(0);
  const many = images.length > 1;

  const go = (e: MouseEvent, step: number) => {
    e.stopPropagation();
    const el = track.current;
    if (!el) return;
    const next = (index + step + images.length) % images.length;
    el.scrollTo({ left: next * el.clientWidth, behavior: 'smooth' });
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
        <>
          {/* Dots are circles; the current one stretches into a rounded bar. */}
          <span className="pointer-events-none absolute inset-x-0 bottom-2.5 flex justify-center gap-1.5" aria-hidden="true">
            {images.map((_, i) => (
              <span key={i} className={cx('h-1.5 rounded-round bg-on-photo shadow-sm transition-all transition-base', i === index ? 'w-4 opacity-100' : 'w-1.5 opacity-60')} />
            ))}
          </span>
          {prevLabel && nextLabel ? (
            <>
              <button
                type="button"
                aria-label={prevLabel}
                onClick={(e) => go(e, -1)}
                className="glass absolute top-1/2 left-2 hidden size-9 -translate-y-1/2 items-center justify-center rounded-round text-fg opacity-0 shadow-md outline-focus transition-opacity transition-base group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-2 pointer-fine:flex"
              >
                <Icon name="back" size="sm" />
              </button>
              <button
                type="button"
                aria-label={nextLabel}
                onClick={(e) => go(e, 1)}
                className="glass absolute top-1/2 right-2 hidden size-9 -translate-y-1/2 items-center justify-center rounded-round text-fg opacity-0 shadow-md outline-focus transition-opacity transition-base group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-2 pointer-fine:flex"
              >
                <Icon name="chevron" size="sm" />
              </button>
            </>
          ) : null}
        </>
      ) : null}
    </div>
  );
}
