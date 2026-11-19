import { forwardRef, useImperativeHandle, useMemo, useRef } from 'react';

/** A small seeded random generator, so a member's glitter is the same every time. */
function seeded(seed: string) {
  let h = 1779033703 ^ seed.length;
  for (let i = 0; i < seed.length; i++) {
    h = Math.imul(h ^ seed.charCodeAt(i), 3432918353);
    h = (h << 13) | (h >>> 19);
  }
  return () => {
    h = Math.imul(h ^ (h >>> 16), 2246822507);
    h = Math.imul(h ^ (h >>> 13), 3266489909);
    return ((h ^= h >>> 16) >>> 0) / 4294967296;
  };
}

export interface GlitterHandle {
  /** Light from a direction (x, y in −1…1): each sparkle shines when the light meets its own angle. */
  catchLight: (x: number, y: number) => void;
}

const COUNT = 140;

/**
 * Glitter: sparkles scattered at random (seeded per member, never a tiled
 * pattern). Each has its own angle; `catchLight` brightens the ones the
 * light now meets, so they shimmer as the phone tilts or the pointer moves.
 * Until then each twinkles at its own pace (still for reduced motion).
 */
export const Glitter = forwardRef<GlitterHandle, { seed: string }>(function Glitter({ seed }, ref) {
  const root = useRef<HTMLSpanElement>(null);
  const sparks = useMemo(() => {
    const r = seeded(seed);
    return Array.from({ length: COUNT }, () => ({
      x: r() * 100,
      y: r() * 100,
      size: 1 + r() * r() * 3.2,
      angle: r() * Math.PI * 2,
      delay: -r() * 4,
      duration: 1.8 + r() * 3.4,
    }));
  }, [seed]);

  useImperativeHandle(ref, () => ({
    catchLight: (x, y) => {
      const el = root.current;
      if (!el) return;
      el.dataset.lit = 'true';
      const light = Math.atan2(y, x);
      const strength = Math.min(1, Math.hypot(x, y) * 1.6);
      const nodes = el.children;
      for (let i = 0; i < nodes.length; i++) {
        const s = sparks[i]!;
        const facing = Math.cos(light - s.angle);
        const glow = Math.max(0, facing) ** 6 * strength;
        (nodes[i] as HTMLElement).style.opacity = (0.06 + 0.94 * glow).toFixed(3);
      }
    },
  }), [sparks]);

  return (
    <span ref={root} aria-hidden="true" className="ch-glitter pointer-events-none absolute inset-0">
      {sparks.map((s, i) => (
        <span
          key={i}
          className="ch-glint"
          style={{ left: `${s.x}%`, top: `${s.y}%`, width: s.size, height: s.size, animationDelay: `${s.delay}s`, animationDuration: `${s.duration}s` }}
        />
      ))}
    </span>
  );
});
