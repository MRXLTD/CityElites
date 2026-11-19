import { useEffect, type RefObject } from 'react';

type OrientationCtor = typeof DeviceOrientationEvent & { requestPermission?: () => Promise<'granted' | 'denied'> };

/** iPhone asks before sharing motion, and only from a tap. True where no asking is needed. */
export const tiltNeedsPermission = (): boolean =>
  typeof window !== 'undefined' && typeof (window.DeviceOrientationEvent as OrientationCtor | undefined)?.requestPermission === 'function';

/** Call from a tap. Resolves true when the light may follow the device. */
export async function requestTiltPermission(): Promise<boolean> {
  const ctor = window.DeviceOrientationEvent as OrientationCtor | undefined;
  if (!ctor?.requestPermission) return true;
  try {
    return (await ctor.requestPermission()) === 'granted';
  } catch {
    return false;
  }
}

const clamp = (v: number) => Math.max(-1, Math.min(1, v));

/**
 * Lets a card's shimmer follow the device's tilt, like light on a real card.
 * Until a real reading arrives (desktops, no sensor, permission not given)
 * the element keeps its automatic animation; with reduced motion, nothing moves.
 * Sets data-motion="tilt" and --ch-tilt-x/-y (−1…1) on the element.
 */
export function useTiltLight(ref: RefObject<HTMLElement | null>, enabled = true) {
  useEffect(() => {
    const el = ref.current;
    if (!el || !enabled || typeof window === 'undefined' || !('DeviceOrientationEvent' in window)) return;
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;

    // The neutral angle drifts slowly towards how the phone is held, so the
    // light sits in the middle at rest and moves as the phone moves.
    let base: { b: number; g: number } | null = null;
    let frame = 0;
    let last = { x: 0, y: 0 };

    const onTilt = (e: DeviceOrientationEvent) => {
      if (e.beta === null || e.gamma === null) return;
      const b = e.beta;
      const g = e.gamma;
      if (!base) {
        base = { b, g };
        return;
      }
      base = { b: base.b + (b - base.b) * 0.01, g: base.g + (g - base.g) * 0.01 };
      last = { x: clamp((g - base.g) / 25), y: clamp((b - base.b) / 25) };
      if (frame) return;
      frame = requestAnimationFrame(() => {
        frame = 0;
        el.dataset.motion = 'tilt';
        el.style.setProperty('--ch-tilt-x', last.x.toFixed(3));
        el.style.setProperty('--ch-tilt-y', last.y.toFixed(3));
        // Glitter catches the light at different angles: two sets of sparkles.
        el.style.setProperty('--ch-glint-a', (0.1 + 0.85 * Math.abs(Math.sin((last.x * 2.2 + last.y * 1.3) * Math.PI))).toFixed(3));
        el.style.setProperty('--ch-glint-b', (0.1 + 0.85 * Math.abs(Math.cos((last.x * 1.4 - last.y * 2.1) * Math.PI))).toFixed(3));
      });
    };

    window.addEventListener('deviceorientation', onTilt);
    return () => {
      window.removeEventListener('deviceorientation', onTilt);
      cancelAnimationFrame(frame);
      delete el.dataset.motion;
    };
  }, [ref, enabled]);
}
