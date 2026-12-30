import { useSyncExternalStore } from 'react';

const QUERY = '(prefers-reduced-motion: reduce)';
const watch = (on: () => void) => {
  const q = window.matchMedia?.(QUERY);
  q?.addEventListener('change', on);
  return () => q?.removeEventListener('change', on);
};

/** Whether the member asked their device for less movement. */
export const useStill = () => useSyncExternalStore(watch, () => !!window.matchMedia?.(QUERY).matches, () => false);

/**
 * iPhones and iPads (every browser there is Safari's engine) may lay their own
 * player over a video that never asked for controls. The same clip as a picture
 * plays there too, silent and endless, and has no player (user report 2026-12-24).
 */
export const playsAsPicture = () => typeof navigator !== 'undefined' && navigator.vendor.startsWith('Apple') && navigator.maxTouchPoints > 0;

/** A silent film behind a whole page, endless, darker towards its foot where the words stand. Its first frame is there at once, and all there is with reduced motion. */
export function Film({ src, poster }: { src: string; poster: string }) {
  const still = useStill();
  return (
    <div className="ch-film" aria-hidden="true">
      <img src={poster} alt="" draggable={false} />
      {still ? null : playsAsPicture() ? <img src={src} alt="" draggable={false} /> : (
        <video src={src} poster={poster} autoPlay muted loop playsInline disablePictureInPicture disableRemotePlayback preload="auto" tabIndex={-1} />
      )}
    </div>
  );
}
