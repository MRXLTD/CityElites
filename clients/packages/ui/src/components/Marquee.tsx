import { useEffect, useState } from 'react';
import { cx } from '../cx';

export interface MarqueeProps {
  /** The phrases, in order; they scroll past endlessly. */
  items: readonly string[];
  /** Muted looping clip behind the words (optional; black without one). */
  videoSrc?: string;
  className?: string;
}

const reducedMotion = () => typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

/**
 * A full-width strip of uppercase phrases scrolling right to left over a
 * looping video (the Rawtracks "text marquee, video background" section).
 * The track holds the phrases four times and slides by one copy, so the
 * loop has no seam even on very wide screens. Screen readers get the phrases once, as a list; with
 * reduced motion nothing moves and the video stays on its first frame.
 */
export function Marquee({ items, videoSrc, className }: MarqueeProps) {
  const [still, setStill] = useState(reducedMotion);
  useEffect(() => {
    const q = window.matchMedia?.('(prefers-reduced-motion: reduce)');
    if (!q) return;
    const on = () => setStill(q.matches);
    q.addEventListener('change', on);
    return () => q.removeEventListener('change', on);
  }, []);

  const run = (copy: number) => (
    <ul key={copy} className="ch-marquee-run" aria-hidden={copy > 0 || undefined}>
      {items.map((text, i) => (
        <li key={i} className="ch-marquee-item">
          <span className="ch-marquee-dot" aria-hidden="true" />
          {text}
        </li>
      ))}
    </ul>
  );

  return (
    <div className={cx('ch-marquee', still && 'is-still', className)}>
      {videoSrc ? (
        <video
          className="ch-marquee-video"
          src={videoSrc}
          autoPlay={!still}
          muted
          loop
          playsInline
          preload="metadata"
          aria-hidden="true"
          tabIndex={-1}
        />
      ) : null}
      <div className="ch-marquee-track">{[0, 1, 2, 3].map(run)}</div>
    </div>
  );
}
