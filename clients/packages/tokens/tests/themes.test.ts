import { describe, expect, it } from 'vitest';
import { COLOR_KEYS, GRADIENT_KEYS, RADIUS_KEYS, SHADOW_KEYS, BLUR_KEYS, accents, cardFinishes, finishColours, foilBand, FOIL_STOPS, glitterTones, isDarkFinish, cardShimmers, cardStatuses, shimmerStatus, statusAllows, rawtracks, rawtracksLight, themes } from '../src/index';

type Rgba = [number, number, number, number];

function parse(c: string): Rgba {
  const hex = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(c);
  if (hex) {
    let h = hex[1]!;
    if (h.length === 3) h = [...h].map((x) => x + x).join('');
    return [parseInt(h.slice(0, 2), 16), parseInt(h.slice(2, 4), 16), parseInt(h.slice(4, 6), 16), 1];
  }
  const rgba = /^rgba?\(([^)]+)\)$/.exec(c);
  if (rgba) {
    const p = rgba[1]!.split(',').map((x) => parseFloat(x));
    return [p[0]!, p[1]!, p[2]!, p[3] ?? 1];
  }
  throw new Error(`Unsupported colour: ${c}`);
}

/** Composite a (possibly translucent) colour over an opaque one. */
function over(fg: Rgba, bg: Rgba): Rgba {
  const a = fg[3];
  return [fg[0] * a + bg[0] * (1 - a), fg[1] * a + bg[1] * (1 - a), fg[2] * a + bg[2] * (1 - a), 1];
}

function luminance([r, g, b]: Rgba): number {
  const f = (v: number) => {
    const s = v / 255;
    return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
  };
  return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
}

function ratio(a: Rgba, b: Rgba): number {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x) as [number, number];
  return (hi + 0.05) / (lo + 0.05);
}

describe.each(themes.map((t) => [t.name, t] as const))('theme %s', (_name, t) => {
  const bg = parse(t.color.bg);
  const on = (key: keyof typeof t.color, base = bg) => over(parse(t.color[key]), base);

  it('defines every token', () => {
    for (const k of COLOR_KEYS) expect(t.color[k], `color.${k}`).toBeTruthy();
    for (const k of GRADIENT_KEYS) expect(t.gradient[k], `gradient.${k}`).toBeTruthy();
    for (const k of RADIUS_KEYS) expect(t.radius[k], `radius.${k}`).toBeTruthy();
    for (const k of SHADOW_KEYS) expect(t.shadow[k], `shadow.${k}`).toBeTruthy();
    for (const k of BLUR_KEYS) expect(t.blur[k], `blur.${k}`).toBeTruthy();
  });

  it('keeps body text readable (WCAG AA 4.5:1) on the ground and on cards', () => {
    const surface = on('surface');
    expect(ratio(parse(t.color.fg), bg)).toBeGreaterThanOrEqual(4.5);
    expect(ratio(parse(t.color.fgMuted), bg)).toBeGreaterThanOrEqual(4.5);
    expect(ratio(parse(t.color.fg), surface)).toBeGreaterThanOrEqual(4.5);
    expect(ratio(parse(t.color.fgMuted), surface)).toBeGreaterThanOrEqual(4.5);
  });

  it('keeps subtle text at least 3:1 (placeholders, disabled)', () => {
    expect(ratio(parse(t.color.fgSubtle), bg)).toBeGreaterThanOrEqual(3);
  });

  it('keeps action labels and accent text readable', () => {
    expect(ratio(parse(t.color.actionFg), parse(t.color.action))).toBeGreaterThanOrEqual(4.5);
    expect(ratio(parse(t.color.accent), bg)).toBeGreaterThanOrEqual(4.5);
  });

  it('keeps status colours readable as text on the ground and on pills (4.5:1)', () => {
    const raised = on('surfaceRaised');
    for (const k of ['positive', 'negative', 'warning'] as const) {
      expect(ratio(parse(t.color[k]), bg), `${k} on bg`).toBeGreaterThanOrEqual(4.5);
      expect(ratio(parse(t.color[k]), raised), `${k} on raised`).toBeGreaterThanOrEqual(4.5);
    }
  });

  it('keeps muted text readable on raised surfaces (segmented tracks, empty states)', () => {
    const raised = on('surfaceRaised');
    expect(ratio(parse(t.color.fgMuted), raised)).toBeGreaterThanOrEqual(4.5);
    expect(ratio(parse(t.color.fg), raised)).toBeGreaterThanOrEqual(4.5);
  });

  it('keeps member card text readable on its darkest edge', () => {
    expect(ratio(parse(t.color.onMemberCard), parse(t.color.memberCardEdge))).toBeGreaterThanOrEqual(4.5);
  });
});

describe.each(accents.map((a) => [a.name, a] as const))('accent %s', (_name, a) => {
  it.each([
    ['dark', rawtracks, a.dark],
    ['light', rawtracksLight, a.light],
  ] as const)('stays readable in %s mode', (_mode, theme, v) => {
    const bg = parse(theme.color.bg);
    expect(ratio(parse(v.onFill), parse(v.fill)), 'label on fill').toBeGreaterThanOrEqual(4.5);
    expect(ratio(parse(v.text), bg), 'accent text on ground').toBeGreaterThanOrEqual(4.5);
    expect(ratio(parse(v.text), over(parse(theme.color.surface), bg)), 'accent text on cards').toBeGreaterThanOrEqual(4.5);
  });

  // "New for you this week" wears the site's artwork as folds of light and dark blended over the accent (hard-light);
  // clients/scripts/banner-folds.php keeps their grey between these two tones.
  it.each([111, 143])('keeps the words on the folded banner readable where its grey is %i', (grey) => {
    const s = grey / 255;
    const fold = (c: number) => 255 * (s <= 0.5 ? (c / 255) * 2 * s : 1 - (1 - c / 255) * (2 - 2 * s));
    for (const v of [a.dark, a.light]) {
      const [r, g, b] = parse(v.fill);
      expect(ratio(parse(v.onFill), [fold(r), fold(g), fold(b), 1]), v.fill).toBeGreaterThanOrEqual(4.5);
    }
  });
});

it('unlocks one shimmer per status and groups every finish under one', () => {
  expect(cardShimmers.map((s) => shimmerStatus[s])).toEqual([...cardStatuses]);
  for (const status of cardStatuses) expect(cardFinishes.some((f) => f.status === status)).toBe(true);
  expect(statusAllows('club', 'insider')).toBe(true);
  expect(statusAllows('insider', 'club')).toBe(false);
  expect(statusAllows('unknown', 'member')).toBe(true);
});

describe.each(cardFinishes.map((f) => [f.name, f] as const))('card finish %s', (_name, f) => {
  it('keeps the ink readable on every part of the card', () => {
    const stops = f.background.match(/#[0-9a-f]{6}/gi) ?? [];
    expect(stops.length).toBeGreaterThan(1);
    for (const stop of stops) expect(ratio(parse(f.ink), parse(stop)), `ink on ${stop}`).toBeGreaterThanOrEqual(4.5);
    if (f.glow) expect(ratio(parse(f.ink), over(parse(f.glow), parse(stops[stops.length - 1]!))), 'ink on the glow').toBeGreaterThanOrEqual(4.5);
  });
  it('keeps the badge readable', () => {
    expect(ratio(parse(f.edge), parse(f.ink))).toBeGreaterThanOrEqual(4.5);
  });
});

describe.each(cardFinishes.map((f) => [f.name, f] as const))('the light on %s', (_name, f) => {
  const rgba = (c: readonly number[]): Rgba => [c[0]! * 255, c[1]! * 255, c[2]! * 255, c[3] ?? 1];
  it('keeps the ink readable where the holo passes', () => {
    const band = foilBand(f, 'wash');
    expect(band).toHaveLength(FOIL_STOPS);
    for (const stop of band) for (const base of finishColours(f)) expect(ratio(parse(f.ink), over(rgba(stop), rgba(base)))).toBeGreaterThanOrEqual(4.49);
  });
  it('is faint between two bands and never gone, and they follow without a seam', () => {
    for (const layer of ['wash', 'line'] as const) {
      const band = foilBand(f, layer);
      const [first, last] = [band[0]!, band[FOIL_STOPS - 1]!];
      const most = Math.max(...band.map((s) => s[3]));
      for (const end of [first, last]) {
        expect(end[3]).toBeGreaterThan(most * 0.15);
        expect(end[3]).toBeLessThan(most * 0.45);
      }
      first.forEach((v, i) => expect(Math.abs(v - last[i]!)).toBeLessThan(0.15));
      expect(Math.max(...band.map((s) => s[3]))).toBeGreaterThan(layer === 'wash' ? 0.2 : 0.55);
    }
  });
  it('has glitter that stands out from the card, never grey dust on a light one', () => {
    const { deep, bright } = glitterTones(f);
    const middle = finishColours(f)[1]!;
    expect(ratio(rgba(deep), rgba(bright))).toBeGreaterThan(2.5);
    if (!isDarkFinish(f)) expect(ratio(rgba(deep), rgba(middle))).toBeGreaterThan(1.8);
  });
});
