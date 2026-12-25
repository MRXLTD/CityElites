/**
 * Writes the iOS app's tokens (apps/ios/.../Generated/Tokens.swift) from the
 * same theme objects as the web, so a colour changed here changes both apps.
 *
 * Only the app's own themes (Rawtracks dark and light) go to iOS; the club
 * and studio themes are web gallery proofs. Values iOS cannot take as they
 * are stop the build here, so nothing is silently dropped, except the
 * backdrop gradient, which is web only for now.
 */
import { writeFileSync } from 'node:fs';
import { accents } from '../src/accents';
import { cardFinishes, cardShimmers, cardStatuses } from '../src/cardFinishes';
import { foilBand, foilHex, glitterTones, isDarkFinish, type FoilStop } from '../src/cardFoil';
import { rawtracks } from '../src/themes/rawtracks';
import { rawtracksLight } from '../src/themes/rawtracks-light';
import { COLOR_KEYS, RADIUS_KEYS, SHADOW_KEYS, type Theme } from '../src/types';

const IOS_THEMES: readonly Theme[] = [rawtracks, rawtracksLight];

type Rgba = [number, number, number, number];

const num = (n: number): string => {
  const s = (Math.round(n * 10000) / 10000).toString();
  return s.includes('.') ? s : `${s}.0`;
};

export function parseColor(value: string, where: string): Rgba {
  const v = value.trim().toLowerCase();
  if (v === 'transparent') return [0, 0, 0, 0];
  let m = /^#([0-9a-f]{3,4})$/.exec(v);
  if (m) {
    const d = m[1]!.split('').map((c) => parseInt(c + c, 16));
    return [d[0]! / 255, d[1]! / 255, d[2]! / 255, d.length === 4 ? d[3]! / 255 : 1];
  }
  m = /^#([0-9a-f]{6})([0-9a-f]{2})?$/.exec(v);
  if (m) {
    const h = m[1]!;
    const c = [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16) / 255);
    return [c[0]!, c[1]!, c[2]!, m[2] ? parseInt(m[2], 16) / 255 : 1];
  }
  m = /^rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*(?:,\s*([\d.]+)\s*)?\)$/.exec(v);
  if (m) return [Number(m[1]) / 255, Number(m[2]) / 255, Number(m[3]) / 255, m[4] === undefined ? 1 : Number(m[4])];
  throw new Error(`tokens → Swift: unsupported colour "${value}" at ${where}`);
}

const rgba = (value: string, where: string): string => {
  const [r, g, b, a] = parseColor(value, where);
  return `RGBA(${num(r)}, ${num(g)}, ${num(b)}, ${num(a)})`;
};

/** A colour that may follow the accent: color-mix(in srgb,var(--ch-color-action) N%,transparent). */
const colorRef = (value: string, where: string): string => {
  const mix = /^color-mix\(in srgb,\s*var\(--ch-color-action\)\s+([\d.]+)%,\s*transparent\)$/.exec(value.trim());
  if (mix) return `.action(opacity: ${num(Number(mix[1]) / 100)})`;
  return `.fixed(${rgba(value, where)})`;
};

/** Splits on commas that are not inside brackets. */
const splitTop = (s: string): string[] => {
  const out: string[] = [];
  let depth = 0;
  let cur = '';
  for (const ch of s) {
    if (ch === '(') depth++;
    if (ch === ')') depth--;
    if (ch === ',' && depth === 0) {
      out.push(cur.trim());
      cur = '';
    } else cur += ch;
  }
  if (cur.trim()) out.push(cur.trim());
  return out;
};

export function linearGradient(value: string, where: string): string {
  const m = /^linear-gradient\((.*)\)$/.exec(value.trim());
  if (!m) throw new Error(`tokens → Swift: only linear gradients are supported, got "${value}" at ${where}`);
  const parts = splitTop(m[1]!);
  let angle = 180; // CSS default: to bottom
  if (/^-?[\d.]+deg$/.test(parts[0]!)) angle = parseFloat(parts.shift()!);
  const stops = parts.map((p, i) => {
    const sm = /^(.*?)(?:\s+([\d.]+)%)?$/.exec(p)!;
    const at = sm[2] !== undefined ? Number(sm[2]) / 100 : parts.length === 1 ? 0 : i / (parts.length - 1);
    return `GradientStop(${rgba(sm[1]!, where)}, ${num(at)})`;
  });
  return `LinearGradientToken(angle: ${num(angle)}, stops: [${stops.join(', ')}])`;
}

const px = (value: string, where: string): number => {
  const m = /^(-?[\d.]+)(px)?$/.exec(value.trim());
  if (!m) throw new Error(`tokens → Swift: expected px, got "${value}" at ${where}`);
  return Number(m[1]);
};

const ms = (value: string, where: string): number => {
  const m = /^([\d.]+)ms$/.exec(value.trim());
  if (!m) throw new Error(`tokens → Swift: expected ms, got "${value}" at ${where}`);
  return Number(m[1]) / 1000;
};

function shadow(value: string, where: string): string {
  const m = /^(-?[\d.]+(?:px)?)\s+(-?[\d.]+(?:px)?)\s+(-?[\d.]+(?:px)?)(?:\s+(-?[\d.]+(?:px)?))?\s+(.+)$/.exec(value.trim());
  if (!m) throw new Error(`tokens → Swift: unsupported shadow "${value}" at ${where}`);
  const spread = m[4] === undefined ? 0 : px(m[4], where);
  return `ShadowToken(x: ${num(px(m[1]!, where))}, y: ${num(px(m[2]!, where))}, blur: ${num(px(m[3]!, where))}, spread: ${num(spread)}, color: ${colorRef(m[5]!, where)})`;
}

/** The first family of a CSS stack, without quotes or " Variable". Nil = the system font. */
const family = (stack: string): string | null => {
  const first = stack.split(',')[0]!.trim().replace(/^['"]|['"]$/g, '').replace(/ Variable$/, '');
  return /^(system-ui|-apple-system|sans-serif|serif)$/.test(first) ? null : first;
};

const swiftString = (s: string): string => JSON.stringify(s);

function theme(t: Theme): string {
  const w = (k: string) => `${t.name}.${k}`;
  const colors = COLOR_KEYS.map((k) => `      ${k}: ${rgba(t.color[k], w(`color.${k}`))}`).join(',\n');
  const radii = RADIUS_KEYS.map((k) => `${k}: ${num(px(t.radius[k], w(`radius.${k}`)))}`).join(', ');
  const shadows = SHADOW_KEYS.map((k) => `      ${k}: ${shadow(t.shadow[k], w(`shadow.${k}`))}`).join(',\n');
  const tracking = t.type.controlTracking === '0' ? 0 : Number(/^([\d.]+)em$/.exec(t.type.controlTracking)?.[1] ?? NaN);
  if (Number.isNaN(tracking)) throw new Error(`tokens → Swift: tracking must be em, got ${t.type.controlTracking}`);
  const display = family(t.font.display);
  return `  static let ${camel(t.name)} = ThemeTokens(
    name: ${swiftString(t.name)},
    label: ${swiftString(t.label)},
    isDark: ${t.colorScheme === 'dark'},
    colors: ThemeColors(
${colors}
    ),
    actionGradient: ${linearGradient(t.gradient.action, w('gradient.action'))},
    memberCard: ${linearGradient(t.gradient.memberCard, w('gradient.memberCard'))},
    displayFamily: ${display === null ? 'nil' : swiftString(display)},
    radius: ThemeRadii(${radii}),
    type: ThemeType(displayWeight: ${Number(t.type.displayWeight)}, controlUppercase: ${t.type.controlTransform === 'uppercase'}, controlTrackingEm: ${num(tracking)}, controlWeight: ${Number(t.type.controlWeight)}),
    shadow: ThemeShadows(
${shadows}
    ),
    blur: ThemeBlur(sm: ${num(px(t.blur.sm, w('blur.sm')))}, md: ${num(px(t.blur.md, w('blur.md')))}, lg: ${num(px(t.blur.lg, w('blur.lg')))}),
    motion: ThemeMotion(fast: ${num(ms(t.motion.fast, w('motion.fast')))}, base: ${num(ms(t.motion.base, w('motion.base')))}, slow: ${num(ms(t.motion.slow, w('motion.slow')))})
  )`;
}

const camel = (s: string): string => s.replace(/-([a-z])/g, (_, c: string) => c.toUpperCase());

export function swiftTokens(): string {
  const scheme = (s: { fill: string; onFill: string; text: string; soft: string }, where: string) =>
    `AccentScheme(fill: ${rgba(s.fill, where)}, onFill: ${rgba(s.onFill, where)}, text: ${rgba(s.text, where)}, soft: ${rgba(s.soft, where)})`;
  const accentLines = accents.map(
    (a) =>
      `    AccentTokens(name: ${swiftString(a.name)}, label: ${swiftString(a.label)}, swatch: ${rgba(a.swatch, a.name)},\n      dark: ${scheme(a.dark, `${a.name}.dark`)},\n      light: ${scheme(a.light, `${a.name}.light`)})`,
  );
  const band = (stops: FoilStop[]) => `[${stops.map((c) => `0x${foilHex(c)}`).join(', ')}]`;
  const finishLines = cardFinishes.map(
    (f) =>
      `    CardFinishTokens(name: ${swiftString(f.name)}, label: ${swiftString(f.label)}, status: ${swiftString(f.status)}, background: ${linearGradient(f.background, f.name)}${f.glow ? `, glow: ${rgba(f.glow, `${f.name}.glow`)}` : ''}, ink: ${rgba(f.ink, f.name)}, edge: ${rgba(f.edge, f.name)},
      light: CardLightTokens(
        dark: ${isDarkFinish(f)},
        wash: ${band(foilBand(f, 'wash'))},
        line: ${band(foilBand(f, 'line'))},
        deep: 0x${foilHex([...glitterTones(f).deep, 1])}, bright: 0x${foilHex([...glitterTones(f).bright, 1])}))`,
  );
  return `// GENERATED by clients/packages/tokens/scripts/swift.ts from the web's token files.
// Do not edit: change the token files and run \`npm --prefix clients run tokens:build\`.

public extension Tokens {
${IOS_THEMES.map(theme).join('\n\n')}

  /** Every theme the iOS app ships. The first is the default (dark). */
  static let themes: [ThemeTokens] = [${IOS_THEMES.map((t) => camel(t.name)).join(', ')}]

  static let accents: [AccentTokens] = [
${accentLines.join(',\n')}
  ]

  static let cardFinishes: [CardFinishTokens] = [
${finishLines.join(',\n')}
  ]

  /** Statuses, lowest first, and the shimmer each one adds. */
  static let cardStatuses: [String] = [${cardStatuses.map(swiftString).join(', ')}]
  static let cardShimmers: [String] = [${cardShimmers.map(swiftString).join(', ')}]
}
`;
}

export function writeSwiftTokens(path: string): void {
  writeFileSync(path, swiftTokens());
}
