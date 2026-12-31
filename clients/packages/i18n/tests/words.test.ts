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
});
