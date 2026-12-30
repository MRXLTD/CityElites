import { cx } from '../cx';
import { playsAsPicture, useStill } from './Film';

export interface MarqueeProps {
  /** The phrases, in order; they scroll past endlessly. */
  items: readonly string[];
  /** Muted looping clip behind the words (optional; black without one). */
  videoSrc?: string;
  className?: string;
}

/**
 * A full-width strip of uppercase phrases scrolling right to left over a
 * looping video (the Rawtracks "text marquee, video background" section).
 * The track holds the phrases four times and slides by one copy, so the
 * loop has no seam even on very wide screens. Screen readers get the phrases once, as a list; with
 * reduced motion nothing moves and the video stays on its first frame.
 */
export function Marquee({ items, videoSrc, className }: MarqueeProps) {
  const still = useStill();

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

  const picture = playsAsPicture();
  return (
    <div className={cx('ch-marquee', still && 'is-still', className)}>
      {/* Held still there: the strip's own colour, for a picture cannot be stopped. */}
      {videoSrc && picture && !still ? <img className="ch-marquee-video" src={videoSrc} alt="" draggable={false} /> : null}
      {videoSrc && !picture ? (
        <video
          className="ch-marquee-video"
          src={videoSrc}
          autoPlay={!still}
          muted
          loop
          playsInline
          disablePictureInPicture
          disableRemotePlayback
          preload="metadata"
          aria-hidden="true"
          tabIndex={-1}
        />
      ) : null}
      <div className="ch-marquee-track">{[0, 1, 2, 3].map(run)}</div>
    </div>
  );
}
