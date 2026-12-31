import { en, type Catalogue } from './en';

type Paths<T, P extends string = ''> = {
  [K in keyof T & string]: T[K] extends string ? `${P}${K}` : Paths<T[K], `${P}${K}.`>;
}[keyof T & string];

/** A dotted path into the catalogue, for example `home.greeting`. Checked at compile time. */
export type MessageKey = Paths<Catalogue>;

export type Vars = Record<string, string | number>;

let name: string | undefined;

/**
 * The product name, from the server's APP_NAME: the server writes it into
 * the page's `<meta name="application-name">` when it serves the app, so a
 * rename in .env needs no rebuild. Never write the name into a string;
 * use `{app}`, which every message fills in by itself.
 */
export function appName(): string {
  if (name === undefined) {
    const meta = typeof document === 'undefined' ? null : document.querySelector<HTMLMetaElement>('meta[name="application-name"]');
    const value = meta?.content.trim() ?? '';
    name = value.includes('%') ? '' : value; // an unfilled placeholder counts as none
  }
  return name;
}

/** For tests and non-browser hosts. */
export function setAppName(value: string): void {
  name = value.trim();
}

/**
 * The name split for the text logo: the plain lead and the accented last
 * part ("City Elites" or "CityElites" → City + Elites).
 */
export function wordmarkParts(): { lead: string; accent: string } {
  const full = appName();
  const space = full.lastIndexOf(' ');
  if (space > 0) return { lead: full.slice(0, space + 1), accent: full.slice(space + 1) };
  const camel = full.search(/[A-Z][^A-Z]*$/);
  if (camel > 0) return { lead: full.slice(0, camel), accent: full.slice(camel) };
  return { lead: full, accent: '' };
}

export interface Words {
  /** What this page speaks. */
  language: string;
  /** Counts what was published in it. */
  version: number;
  /** Those to choose from, English first; one alone is no choice. */
  languages: { code: string; name: string }[];
  /** The form each number from 0 to 199 takes in this language, one letter each (`FORMS`). */
  plural: string;
  /** Only what differs from the texts this app was built with; `name~one` is its form for some numbers. */
  texts: Record<string, string>;
}

let given: Words | undefined;

/** The language and the texts an admin wrote (Admin → Texts): the server puts them into the page. */
export function words(): Words {
  if (given === undefined) {
    const node = typeof document === 'undefined' ? null : document.getElementById('words');
    let sent: Partial<Words> = {};
    try {
      sent = node?.textContent ? (JSON.parse(node.textContent) as Partial<Words>) : {};
    } catch {
      // As built, then.
    }
    setWords(sent);
  }
  return given as Words;
}

let drawn: (() => void) | undefined;

/** Who draws the page once more when its words change. */
export function onWords(draw: () => void): void {
  drawn = draw;
}

/** Another language while the page is open (user decision 2026-12-31: it isn't loaded again). */
export function changeWords(sent: Partial<Words>): void {
  setWords(sent);
  if (given) document.documentElement.lang = given.language;
  drawn?.();
}

/** For the start and for tests. */
export function setWords(sent: Partial<Words>): void {
  given = { language: 'en', version: 1, languages: [{ code: 'en', name: 'English' }], plural: '', texts: {}, ...sent };
}

const FORMS: Record<string, string> = { z: 'zero', o: 'one', t: 'two', f: 'few', m: 'many', x: 'other' };

/**
 * The number that decides how a text is said ("1 pieejams", "3 pieejami"): the first
 * whole one in it, else `count`, for words that stand beside a number of their own.
 */
function numberIn(raw: string, vars: Vars): number | undefined {
  const names = [...raw.matchAll(/\{(\w+)\}/g)].map((m) => m[1]!);
  for (const name of [...names, 'count']) {
    const value = String(vars[name] ?? '');
    if (/^\d{1,9}$|^\d{1,3}(?:[ ,.\u00a0\u202f]\d{3}){1,2}$/.test(value)) return Number(value.replace(/\D/g, ''));
  }
  return undefined;
}

export function createT(catalogue: Catalogue = en) {
  return (key: MessageKey, vars?: Vars): string => {
    let node: unknown = catalogue;
    for (const part of key.split('.')) node = (node as Record<string, unknown> | undefined)?.[part];
    const built = typeof node === 'string' ? node : key;
    const { texts, plural } = words();
    const number = vars && plural ? numberIn(built, vars) : undefined;
    const form = number === undefined ? undefined : FORMS[plural[number < 200 ? number : 100 + (number % 100)] ?? ''];
    const raw = (form && texts[`${key}~${form}`]) ?? texts[key] ?? built;
    const all: Vars = { app: appName(), ...vars };
    return raw.replace(/\{(\w+)\}/g, (_, n: string) => String(all[n] ?? `{${n}}`));
  };
}

export const t = createT(en);
export { en, type Catalogue };
