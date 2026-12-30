import { useEffect, useRef } from 'react';
import { isDarkFinish, type CardFinish } from '@collabhub/tokens';
import { cx } from '../cx';
import { HOLO_BANDS, drawFacets, drawHolo, glitterSparks } from './cardFoil';
import type { CardLight, Point } from './cardLight';

export interface CardShimmerProps {
  /** sheen, holo or glitter; anything else is matte. */
  shimmer: string;
  finish: CardFinish;
  light: CardLight;
  /** Scatters the glitter: the member's handle. */
  seed: string;
}

/** Where a pattern that repeats after one turn stands, −0.5…0.5. */
const place = ({ x, y }: Point) => {
  const turns = 0.9 * (x + y);
  return turns - Math.floor(turns) - 0.5;
};

/** A soft band of light that crosses the card; out of sight when it starts again. */
function Band({ finish, light, soft }: { finish: CardFinish; light: CardLight; soft?: boolean }) {
  const band = useRef<HTMLSpanElement>(null);
  // A page that has just gone gets one more picture before it lets go of the light.
  useEffect(() => light.on((at) => {
    if (band.current) band.current.style.transform = `translate3d(${place(at) * 120}%, 0, 0)`;
  }), [light]);
  return <span ref={band} className={cx('ch-card-band', isDarkFinish(finish) && 'is-dark', soft && 'is-soft')} />;
}

/** Foil: a band of light in all its colours, once softly over the card and once through its engraved lines. */
function Holo({ finish, light }: { finish: CardFinish; light: CardLight }) {
  const wash = useRef<HTMLCanvasElement>(null);
  const lines = useRef<HTMLCanvasElement>(null);
  useEffect(() => {
    drawHolo(wash.current!, finish, 'wash');
    drawHolo(lines.current!, finish, 'line');
  }, [finish]);
  useEffect(
    () =>
      light.on((at) => {
        const transform = `rotate(-29deg) translate3d(0, ${(place(at) * 100) / HOLO_BANDS}%, 0)`;
        for (const sheet of [wash.current, lines.current]) if (sheet) sheet.style.transform = transform;
      }),
    [light],
  );
  return (
    <>
      <canvas ref={wash} className="ch-holo-light" />
      <span className="ch-holo-lines">
        <canvas ref={lines} className="ch-holo-light" />
      </span>
    </>
  );
}

/** A mosaic of facets in the card's own tones, and sparks that light up one after another as the light moves. */
function Glitter({ finish, light, seed }: { finish: CardFinish; light: CardLight; seed: string }) {
  const facets = useRef<HTMLCanvasElement>(null);
  const sparks = useRef<HTMLCanvasElement>(null);
  useEffect(() => {
    const [bed, top] = [facets.current!, sparks.current!];
    let draw: (at: Point) => void = () => undefined;
    // Small tilts already light other facets.
    const shine = (at: Point) => draw({ x: at.x * 3, y: at.y * 3 });
    const fit = () => {
      const { clientWidth, clientHeight } = top;
      if (!clientWidth || !clientHeight) return;
      const density = window.devicePixelRatio || 1;
      if (top.width === Math.round(clientWidth * Math.min(density, 2)) && top.height === Math.round(clientHeight * Math.min(density, 2))) return;
      for (const [canvas, most] of [[bed, 3], [top, 2]] as const) {
        canvas.width = Math.round(clientWidth * Math.min(density, most));
        canvas.height = Math.round(clientHeight * Math.min(density, most));
      }
      drawFacets(bed, finish);
      const code = top.closest('section')?.querySelector('[data-code]')?.getBoundingClientRect();
      const card = top.getBoundingClientRect();
      const scale = top.width / (card.width || 1);
      draw = glitterSparks(top, finish, seed, code ? { x: (code.left - card.left) * scale, y: (code.top - card.top) * scale, width: code.width * scale, height: code.height * scale } : null);
      shine(light.at);
    };
    fit();
    const sizes = 'ResizeObserver' in window ? new ResizeObserver(fit) : null;
    sizes?.observe(top);
    const off = light.on(shine);
    return () => {
      sizes?.disconnect();
      off();
    };
  }, [finish, light, seed]);
  return (
    <>
      <canvas ref={facets} className="ch-card-layer" />
      <Band finish={finish} light={light} soft />
      <canvas ref={sparks} className="ch-card-layer" />
    </>
  );
}

/** The light over a member card, under its words and code. */
export function CardShimmer({ shimmer, finish, light, seed }: CardShimmerProps) {
  if (shimmer !== 'sheen' && shimmer !== 'holo' && shimmer !== 'glitter') return null;
  return (
    <span aria-hidden="true" className="ch-card-shimmer" data-effect={shimmer}>
      {shimmer === 'sheen' ? <Band finish={finish} light={light} /> : null}
      {shimmer === 'holo' ? <Holo finish={finish} light={light} /> : null}
      {shimmer === 'glitter' ? <Glitter finish={finish} light={light} seed={seed} /> : null}
    </span>
  );
}
