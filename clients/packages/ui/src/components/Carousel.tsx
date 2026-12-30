import { useRef, useState } from 'react';
import { cx } from '../cx';
import { PhotoDots } from './PhotoDots';

export interface CarouselProps {
  images: string[];
  /** Names the photo set, for example the invitation's title. */
  label: string;
  /** Names the way to each photo, for example "Photo 2". */
  photoLabel?: (n: number) => string;
  /** Greyscale photos (an invitation the member is not eligible for). */
  muted?: boolean;
  className?: string;
}

/**
 * Swipe through photos: native horizontal scrolling with snap points, so a
 * finger or a trackpad moves it. The small round photos show where you are and
 * jump to one; a single photo has none. Every photo is loaded as soon as the first
 * one is (user decision 2026-12-18: no empty slide while swiping).
 */
export function Carousel({ images, label, photoLabel, muted, className }: CarouselProps) {
  const track = useRef<HTMLDivElement>(null);
  const [index, setIndex] = useState(0);
  // Once the first photo has loaded (the card is on screen), the others load
  // too, so a swipe never shows an empty slide.
  const [warm, setWarm] = useState(false);
  const many = images.length > 1;

  const go = (i: number) => {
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
      {/* The same small round photos as on profiles and bookings, the one way to say which is open (user decision 2026-12-30). */}
      {photoLabel ? <span className="pointer-events-none absolute inset-y-0 right-3 flex items-center"><PhotoDots kind="photos" photos={images} index={index} onIndex={go} photoLabel={photoLabel} /></span> : null}
    </div>
  );
}
