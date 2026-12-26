import type { Catalogue } from './en';

const flat = (part: object, path: string): [string, string][] =>
  Object.entries(part).flatMap(([key, value]) => (typeof value === 'string' ? [[`${path}.${key}`, value] as [string, string]] : flat(value as object, `${path}.${key}`)));

/** Every text of the website that an admin may write anew. */
export function siteTexts(en: Pick<Catalogue, 'landing' | 'site'>): Record<string, string> {
  return Object.fromEntries([...flat(en.landing, 'landing'), ...flat(en.site, 'site')]);
}
