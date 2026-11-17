import { en, type Catalogue } from './en';

type Paths<T, P extends string = ''> = {
  [K in keyof T & string]: T[K] extends string ? `${P}${K}` : Paths<T[K], `${P}${K}.`>;
}[keyof T & string];

/** A dotted path into the catalogue, for example `home.greeting`. Checked at compile time. */
export type MessageKey = Paths<Catalogue>;

export type Vars = Record<string, string | number>;

export function createT(catalogue: Catalogue = en) {
  return (key: MessageKey, vars?: Vars): string => {
    let node: unknown = catalogue;
    for (const part of key.split('.')) node = (node as Record<string, unknown> | undefined)?.[part];
    const raw = typeof node === 'string' ? node : key;
    return vars ? raw.replace(/\{(\w+)\}/g, (_, name: string) => String(vars[name] ?? `{${name}}`)) : raw;
  };
}

/** English only for now. */
export const t = createT(en);
export { en, type Catalogue };
