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
  if (space > 0) return { lead: full.slice(0, space).replace(/\s+/g, ''), accent: full.slice(space + 1) };
  const camel = full.search(/[A-Z][^A-Z]*$/);
  if (camel > 0) return { lead: full.slice(0, camel), accent: full.slice(camel) };
  return { lead: full, accent: '' };
}

export function createT(catalogue: Catalogue = en) {
  return (key: MessageKey, vars?: Vars): string => {
    let node: unknown = catalogue;
    for (const part of key.split('.')) node = (node as Record<string, unknown> | undefined)?.[part];
    const raw = typeof node === 'string' ? node : key;
    const all: Vars = { app: appName(), ...vars };
    return raw.replace(/\{(\w+)\}/g, (_, n: string) => String(all[n] ?? `{${n}}`));
  };
}

/** English only for now. */
export const t = createT(en);
export { en, type Catalogue };
