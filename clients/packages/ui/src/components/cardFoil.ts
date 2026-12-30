import { FOIL_STOPS, foilBand, foilCss, glitterTones, isDarkFinish, type CardFinish, type FoilStop } from '@collabhub/tokens';
import type { Point } from './cardLight';

/** Bands of the Holo's light on its canvas: enough to cover the card wherever they are on their way. */
export const HOLO_BANDS = 3;
const BAND_WIDTH = 64;
const BAND_LENGTH = 256;

const wrap = (v: number) => v - Math.floor(v);
const TAU = Math.PI * 2;

/** The colour of the light at a place in one band: its front is a soft wave, not a ruler's edge. */
function bandAt(stops: readonly FoilStop[], across: number, along: number): FoilStop {
  const wave = 0.075 * Math.sin(TAU * (0.85 * across + 0.1)) + 0.022 * Math.sin(TAU * (1.9 * across - along));
  // The last part of the way is the faint light between two bands: from the end of the one to the beginning of the next.
  const t = wrap(along + wave) * 1.18;
  const [from, to, by] = t >= 1 - 0.5 / FOIL_STOPS
    ? [stops[FOIL_STOPS - 1]!, stops[0]!, Math.min(1, (t - 1 + 0.5 / FOIL_STOPS) / (0.18 + 1 / FOIL_STOPS))]
    : t * FOIL_STOPS < 0.5
      ? [stops[FOIL_STOPS - 1]!, stops[0]!, (0.18 + 0.5 / FOIL_STOPS + t) / (0.18 + 1 / FOIL_STOPS)]
      : [stops[Math.floor(t * FOIL_STOPS - 0.5)]!, stops[Math.floor(t * FOIL_STOPS - 0.5) + 1]!, (t * FOIL_STOPS - 0.5) % 1];
  return [0, 1, 2, 3].map((i) => from[i]! + (to[i]! - from[i]!) * by) as unknown as FoilStop;
}

/** Paints the Holo's light once; after that it only moves. */
export function drawHolo(canvas: HTMLCanvasElement, finish: CardFinish, layer: 'wash' | 'line') {
  canvas.width = BAND_WIDTH;
  canvas.height = BAND_LENGTH * HOLO_BANDS;
  const g = canvas.getContext('2d');
  if (!g) return;
  const stops = foilBand(finish, layer);
  const band = g.createImageData(BAND_WIDTH, BAND_LENGTH);
  for (let y = 0; y < BAND_LENGTH; y++) {
    for (let x = 0; x < BAND_WIDTH; x++) {
      const colour = bandAt(stops, x / BAND_WIDTH, y / BAND_LENGTH);
      for (let i = 0; i < 4; i++) band.data[(y * BAND_WIDTH + x) * 4 + i] = Math.round(colour[i]! * 255);
    }
  }
  for (let i = 0; i < HOLO_BANDS; i++) g.putImageData(band, 0, i * BAND_LENGTH);
}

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

/** The card's short side the glitter is drawn for; on other sizes everything scales. */
const DRAWN_FOR = 340;
const COLUMNS = 72;
const ROWS = 84;
const LEVELS = 5;

/**
 * The glitter's bed: a closed mosaic of tiny facets that shade the finish under
 * them, some deep, some bright. One tile, repeated without a seam.
 */
export function drawFacets(canvas: HTMLCanvasElement, finish: CardFinish) {
  const g = canvas.getContext('2d');
  if (!g) return;
  const cell = (2.6 * Math.min(canvas.width, canvas.height)) / DRAWN_FOR;
  const tile = document.createElement('canvas');
  tile.width = Math.round(COLUMNS * cell);
  tile.height = Math.round(ROWS * cell * 0.87);
  const t = tile.getContext('2d');
  if (!t) return;

  const random = seeded('facets');
  const { deep, bright } = glitterTones(finish);
  // Kinds of facet: how many, in which tone, and how strongly it shows.
  const kinds = isDarkFinish(finish)
    ? [{ share: 0.45, tone: deep, from: 0.1, to: 0.4 }, { share: 0.41, tone: bright, from: 0.05, to: 0.21 }, { share: 0.14, tone: bright, from: 0.22, to: 0.52 }]
    : [{ share: 0.42, tone: deep, from: 0.05, to: 0.22 }, { share: 0.42, tone: bright, from: 0.1, to: 0.4 }, { share: 0.09, tone: deep, from: 0.24, to: 0.36 }, { share: 0.07, tone: bright, from: 0.55, to: 0.9 }];
  const paints = kinds.flatMap((k) => Array.from({ length: LEVELS }, (_, i) => ({ path: new Path2D(), css: foilCss(k.tone, k.from + ((k.to - k.from) * (i + 0.5)) / LEVELS) })));
  const pick = () => {
    let left = random();
    const kind = kinds.findIndex((k) => (left -= k.share) < 0);
    return (kind < 0 ? kinds.length - 1 : kind) * LEVELS + Math.floor(random() * LEVELS);
  };
  const corners = Array.from({ length: ROWS * COLUMNS }, () => [(random() - 0.5) * 0.55, (random() - 0.5) * 0.5] as const);
  const shades = Array.from({ length: ROWS * COLUMNS * 2 }, pick);
  const index = (row: number, col: number) => ((row + ROWS) % ROWS) * COLUMNS + ((col + COLUMNS) % COLUMNS);
  const corner = (row: number, col: number): [number, number] => {
    const [dx, dy] = corners[index(row, col)]!;
    return [((col + (row & 1 ? 0.5 : 0) + dx) * tile.width) / COLUMNS, ((row + dy) * tile.height) / ROWS];
  };
  const facet = (shade: number, a: [number, number], b: [number, number], c: [number, number]) => {
    const { path } = paints[shade]!;
    path.moveTo(...a);
    path.lineTo(...b);
    path.lineTo(...c);
    path.closePath();
  };
  for (let row = -1; row <= ROWS; row++) {
    for (let col = -1; col <= COLUMNS; col++) {
      const next = col + (row & 1);
      const b = corner(row, col + 1);
      const c = corner(row + 1, next);
      facet(shades[index(row, col) * 2]!, corner(row, col), b, c);
      facet(shades[index(row, col) * 2 + 1]!, b, corner(row + 1, next + 1), c);
    }
  }
  for (const p of paints) {
    t.fillStyle = p.css;
    t.fill(p.path);
  }
  g.clearRect(0, 0, canvas.width, canvas.height);
  g.fillStyle = g.createPattern(tile, 'repeat')!;
  g.fillRect(0, 0, canvas.width, canvas.height);
}

const SPRITE = 96;

function sprite(paint: (g: CanvasRenderingContext2D, middle: number) => void): HTMLCanvasElement {
  const canvas = document.createElement('canvas');
  canvas.width = canvas.height = SPRITE;
  const g = canvas.getContext('2d');
  if (g) paint(g, SPRITE / 2);
  return canvas;
}

const glow = (g: CanvasRenderingContext2D, middle: number, radius: number, colour: readonly number[], strength: number) => {
  const light = g.createRadialGradient(middle, middle, 0, middle, middle, radius);
  light.addColorStop(0, foilCss(colour, strength));
  light.addColorStop(0.4, foilCss(colour, strength * 0.34));
  light.addColorStop(1, foilCss(colour, 0));
  g.fillStyle = light;
  g.fillRect(0, 0, SPRITE, SPRITE);
};

const polygon = (g: CanvasRenderingContext2D, middle: number, points: [angle: number, radius: number][]) => {
  g.fillStyle = foilCss([1, 1, 1], 1);
  g.beginPath();
  for (const [angle, radius] of points) g.lineTo(middle + Math.cos(angle) * radius, middle + Math.sin(angle) * radius);
  g.closePath();
  g.fill();
};

/** Warm and cool glows round the sparks of a dark card; on a light one they are plain white. */
const GLOWS: readonly (readonly number[])[] = [[1, 0.86, 0.7], [0.72, 0.9, 1], [1, 0.8, 0.9], [0.8, 1, 0.9], [1, 1, 1], [0.88, 0.82, 1]];

/** One spark: a facet at its own angle, which flashes when the light meets it. */
interface Spark extends Point {
  size: number;
  /** Where the light has to stand for it, in turns. */
  meets: Point;
  look: HTMLCanvasElement;
}

/** How near (in turns) the light has to be to a facet's own angle. */
const NEAR = 0.18;
const BLIND = NEAR * NEAR * -Math.log(0.06);

/** A part of the card, in its canvas's pixels. */
export interface Area extends Point {
  width: number;
  height: number;
}

/**
 * The sparks over the bed, drawn for each place of the light. `seed` scatters
 * them: every member's card has its own. None falls on `quiet`, the card's code:
 * a spark in it can keep a scanner from reading it.
 */
export function glitterSparks(canvas: HTMLCanvasElement, finish: CardFinish, seed: string, quiet: Area | null): (light: Point) => void {
  const g = canvas.getContext('2d');
  if (!g) return () => undefined;
  const { width, height } = canvas;
  const unit = Math.min(width, height) / DRAWN_FOR;
  const area = (width * height) / (unit * unit);
  const random = seeded(seed);
  const dark = isDarkFinish(finish);
  const facet = SPRITE / 2 / 3.4;
  const looks = GLOWS.map((colour, i) =>
    sprite((s, m) => {
      glow(s, m, facet * (dark ? 3.4 : 2.7), dark ? colour : [1, 1, 1], dark ? 0.6 : 0.8);
      const sides = 5 + (i % 2);
      polygon(s, m, Array.from({ length: sides }, (_, k): [number, number] => [i + (k / sides) * TAU, facet * (0.78 + 0.22 * ((k * 7 + i) % 3) * 0.5)]));
    }),
  );
  const star = sprite((s, m) => {
    glow(s, m, m * 0.7, [1, 1, 1], 1);
    polygon(s, m, Array.from({ length: 8 }, (_, k): [number, number] => [(k * TAU) / 8, k % 2 ? m * 0.1 : m * 0.96]));
  });
  const place = () => ({ x: random() * width, y: random() * height, meets: { x: random(), y: random() } });
  const sparks: Spark[] = [
    ...Array.from({ length: Math.round(area / 36) }, () => ({ ...place(), size: (1.1 + 2 * random() ** 3) * unit * 6.8, look: looks[Math.floor(random() * looks.length)]! })),
    ...Array.from({ length: Math.round(area / 3800) }, () => ({ ...place(), size: (9 + 12 * random()) * unit, look: star })),
  ];
  const shown = sparks.filter((s) => {
    if (!quiet) return true;
    const near = s.size / 3 + 4 * unit;
    return s.x < quiet.x - near || s.x > quiet.x + quiet.width + near || s.y < quiet.y - near || s.y > quiet.y + quiet.height + near;
  });
  const apart = (a: number, b: number) => {
    const d = Math.abs(wrap(a) - b);
    return d > 0.5 ? 1 - d : d;
  };
  return (light) => {
    g.clearRect(0, 0, width, height);
    for (const s of shown) {
      const d = apart(light.x, s.meets.x) ** 2 + apart(light.y, s.meets.y) ** 2;
      if (d > BLIND) continue;
      g.globalAlpha = Math.exp(-d / (NEAR * NEAR));
      g.drawImage(s.look, s.x - s.size / 2, s.y - s.size / 2, s.size, s.size);
    }
    g.globalAlpha = 1;
  };
}
