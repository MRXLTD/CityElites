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
  /** How it shows that there are more: dots, or a thin line along the foot with a piece for each photo, where words stand on the photo (user decision 2026-12-30). */
  marks?: 'dots' | 'line';
  className?: string;
}

/**
 * Swipe through photos: native horizontal scrolling with snap points, so a
 * finger or a trackpad moves it. The dots show where you are and jump to a
 * photo; one photo shows no dots. Every photo is loaded as soon as the first
 * one is (user decision 2026-12-18: no empty slide while swiping).
 */
export function Carousel({ images, label, photoLabel, muted, marks = 'dots', className }: CarouselProps) {
  const track = useRef<HTMLDivElement>(null);
  const [index, setIndex] = useState(0);
  // Once the first photo has loaded (the card is on screen), the others load
  // too, so a swipe never shows an empty slide.
  const [warm, setWarm] = useState(false);
  const many = images.length > 1;
  const line = marks === 'line';

  const go = (e: MouseEvent, i: number) => {
    e.stopPropagation();
    const el = track.current;
    el?.scrollTo({ left: i * el.clientWidth, behavior: 'smooth' });
  };

  return (
    <div className={cx('relative size-full', className)} {...(many ? { role: 'group', 'aria-roledescription': 'carousel', 'aria-label': label } : {})}>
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
            loading={many && (i === 0 || warm) ? 'eager' : 'lazy'}
            onLoad={i === 0 && many ? () => setWarm(true) : undefined}
            draggable={false}
            className={cx('size-full shrink-0 snap-center object-cover transition-[filter] transition-base', muted && 'grayscale')}
          />
        ))}
      </div>
      {many ? (
        // Dots are circles; the current one stretches into a rounded bar. Each mark sits in a button.
        <span className={cx('pointer-events-none absolute bottom-0 flex', line ? 'inset-x-4 gap-1' : 'inset-x-0 justify-center')}>
          {images.map((_, i) => {
            const dot = line ? <span aria-hidden="true" className={cx('block h-0.5 w-full rounded-pill bg-on-photo transition-opacity transition-base', i === index ? 'opacity-100' : 'opacity-35')} /> : <span aria-hidden="true" className={cx('block h-1.5 rounded-round bg-on-photo shadow-sm transition-all transition-base', i === index ? 'w-4 opacity-100' : 'w-1.5 opacity-60')} />;
            return photoLabel ? (
              <button
                key={i}
                type="button"
                aria-label={photoLabel(i + 1)}
                aria-current={i === index ? 'true' : undefined}
                onClick={(e) => go(e, i)}
                className={cx('tap pointer-events-auto flex items-center justify-center outline-focus focus-visible:outline-2', line ? 'h-6 flex-1' : 'h-7 min-w-6')}
              >
                {dot}
              </button>
            ) : (
              <span key={i} className={cx('flex items-center justify-center', line ? 'h-6 flex-1' : 'h-7 min-w-3')}>
                {dot}
              </span>
            );
          })}
        </span>
      ) : null}
    </div>
  );
}
