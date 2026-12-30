import type { CardFinish } from './cardFinishes';

/**
 * The colours of the card's Holo and Glitter (user decision 2026-12-25: both
 * redone). They come from each finish's own colour, worked out in OKLCH, so no
 * card turns muddy: the band of light leaves the card at its own hue, walks
 * once around the colour wheel and comes back to it, white in the middle where
 * the light is strongest. The iPhone gets the same numbers (Tokens.swift).
 */
export type FoilStop = readonly [r: number, g: number, b: number, a: number];
type Rgb = [number, number, number];

/** How many colours one band has, from edge to edge. */
export const FOIL_STOPS = 32;

const parse = (hex: string): Rgb => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255) as Rgb;
const toLinear = (c: number) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
const toGamma = (c: number) => (c <= 0.0031308 ? 12.92 * c : 1.055 * c ** (1 / 2.4) - 0.055);
const clamp = (v: number, min = 0, max = 1) => Math.min(max, Math.max(min, v));
const smooth = (from: number, to: number, v: number) => {
  const t = clamp((v - from) / (to - from));
  return t * t * (3 - 2 * t);
};

function toOklch([r8, g8, b8]: Rgb): { l: number; c: number; h: number } {
  const [r, g, b] = [toLinear(r8), toLinear(g8), toLinear(b8)];
  const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b);
  const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b);
  const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b);
  const x = 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s;
  const y = 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s;
  return { l: 0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s, c: Math.hypot(x, y), h: ((Math.atan2(y, x) * 180) / Math.PI + 360) % 360 };
}

/** An OKLCH colour in sRGB, with as much of its chroma as the screen can show. */
function fromOklch(L: number, chroma: number, hue: number): Rgb {
  for (let c = chroma; ; c *= 0.94) {
    const a = c * Math.cos((hue * Math.PI) / 180);
    const b = c * Math.sin((hue * Math.PI) / 180);
    const l = (L + 0.3963377774 * a + 0.2158037573 * b) ** 3;
    const m = (L - 0.1055613458 * a - 0.0638541728 * b) ** 3;
    const s = (L - 0.0894841775 * a - 1.291485548 * b) ** 3;
    const rgb: Rgb = [
      4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
      -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
      -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
    ];
    if (c < 0.004 || rgb.every((v) => v >= -0.0005 && v <= 1.0005)) return rgb.map((v) => toGamma(clamp(v))) as Rgb;
  }
}

const luminance = (c: Rgb) => 0.2126 * toLinear(c[0]) + 0.7152 * toLinear(c[1]) + 0.0722 * toLinear(c[2]);
const contrast = (a: Rgb, b: Rgb) => {
  const [x, y] = [luminance(a), luminance(b)];
  return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
};
const over = ([r, g, b, a]: FoilStop, base: Rgb): Rgb => [r, g, b].map((v, i) => v * a + base[i]! * (1 - a)) as Rgb;

/** The colours of a finish's gradient, in order. */
export const finishColours = (f: CardFinish): Rgb[] => (f.background.match(/#[0-9a-f]{6}/gi) ?? []).map(parse);
/** A dark card prints light ink: light on it is milder. */
export const isDarkFinish = (f: CardFinish): boolean => toOklch(parse(f.ink)).l > 0.6;

/** The finish's own colour, and the hue it plays with (a cool one where it has none). */
function character(f: CardFinish, plain: number) {
  const colours = finishColours(f);
  const own = toOklch(colours[Math.floor((colours.length - 1) / 2)]!);
  return { ...own, h: own.c > 0.03 ? own.h : plain };
}

/** How much of the light is left between two bands. */
const FAINT = 0.3;

/**
 * One band of the Holo's light, edge to edge: `wash` lies softly over the card,
 * `line` shows through the engraved lines. Both begin and end faint and in the
 * same hue, so bands follow each other without a seam and the light never breaks
 * off (user decision 2026-12-30). The wash never takes the card's text
 * below 4.5:1.
 */
export function foilBand(f: CardFinish, layer: 'wash' | 'line'): FoilStop[] {
  const dark = isDarkFinish(f);
  const { h } = character(f, 265);
  const ink = parse(f.ink);
  return Array.from({ length: FOIL_STOPS }, (_, i): FoilStop => {
    const t = (i + 0.5) / FOIL_STOPS;
    const core = Math.exp(-(((t - 0.5) / 0.1) ** 2));
    const strength = FAINT + (1 - FAINT) * smooth(0, 0.26, t) * (1 - smooth(0.74, 1, t));
    const [l, c, a] = dark
      ? layer === 'wash' ? [0.6 + 0.12 * core, 0.17 * (1 - 0.75 * core), 0.34] : [0.78 + 0.12 * core, 0.16 * (1 - 0.8 * core), 0.82]
      : layer === 'wash' ? [0.905 + 0.065 * core, 0.115 * (1 - 0.92 * core), 0.86] : [0.7 + 0.06 * core, 0.17 * (1 - 0.35 * core), 0.62];
    const rgb = fromOklch(l, c, h + t * 360);
    let alpha = a * strength;
    if (layer === 'wash') {
      const readable = () => finishColours(f).every((base) => contrast(ink, over([...rgb, alpha], base)) >= 4.5);
      while (alpha > 0.01 && !readable()) alpha *= 0.95;
    }
    return [...rgb, alpha];
  });
}

/** The Glitter's facets: how the deep and the bright ones shade the finish under them. */
export function glitterTones(f: CardFinish): { deep: Rgb; bright: Rgb } {
  const { l, c, h } = character(f, 75);
  const chroma = Math.max(c, 0.05);
  return isDarkFinish(f)
    ? { deep: [0, 0, 0], bright: fromOklch(l + 0.42, chroma * 0.9, h + 6) }
    : { deep: fromOklch(l - 0.34, chroma * 1.15, h - 22), bright: fromOklch(0.99, 0.02, h) };
}

const byte = (v: number) => Math.round(clamp(v) * 255).toString(16).padStart(2, '0');
/** `rrggbb` or `rrggbbaa`, without a sign in front. */
export const foilHex = (c: readonly number[]): string => c.map(byte).join('');
/** For a canvas or a style. */
export const foilCss = (c: readonly number[], alpha = c[3] ?? 1): string => `rgba(${c.slice(0, 3).map((v) => Math.round(clamp(v) * 255)).join(',')},${alpha.toFixed(3)})`;
