import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { createT, en, setWords } from '../src';
import { flatTexts } from '../src/flat';

describe('the texts the admin can change', () => {
  it('are all the web app has: run `npm run texts:build` after changing one', () => {
    const kept = JSON.parse(readFileSync(new URL('../../../../resources/words/web.json', import.meta.url), 'utf8')) as Record<string, string>;
    expect(Object.entries(kept)).toEqual(Object.entries(flatTexts(en)));
  });

  it('win over the originals, with the name filled in', () => {
    const t = createT();
    setWords({ texts: { 'landing.title': 'Good company at {app}.' } });
    expect(t('landing.title', { app: 'Home' })).toBe('Good company at Home.');
    expect(t('landing.lead')).toBe(en.landing.lead);
    setWords({});
    expect(t('landing.title')).toBe(en.landing.title);
  });

  it('are said in the form their number needs', () => {
    const t = createT();
    // Latvian: 1, 21, 31 and not 11; 0, 10 to 20, 30; the rest.
    const plural = Array.from({ length: 200 }, (_, n) => (n % 10 === 0 || (n % 100 > 10 && n % 100 < 20) ? 'z' : n % 10 === 1 ? 'o' : 'x')).join('');
    setWords({ language: 'lv', plural, texts: { 'house.topRequests': '{count} pieprasījumi', 'house.topRequests~one': '{count} pieprasījums', 'home.statEligible': 'pieejami', 'home.statEligible~one': 'pieejams', 'home.statEligible~zero': 'pieejamu' } });
    expect([2, 21, '1,221', 11].map((count) => t('house.topRequests', { count }))).toEqual(['2 pieprasījumi', '21 pieprasījums', '1,221 pieprasījums', '11 pieprasījumi']);
    expect([1, 3, 10, 111, 201, '–'].map((count) => t('home.statEligible', { count }))).toEqual(['pieejams', 'pieejami', 'pieejamu', 'pieejamu', 'pieejams', 'pieejami']);
    setWords({});
    expect(t('home.statEligible', { count: 1 })).toBe(en.home.statEligible);
  });
});
