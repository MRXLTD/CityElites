import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { createT, en, setSiteTexts } from '../src';
import { siteTexts } from '../src/site';

describe('the texts the admin can change', () => {
  it('are the ones the website has: run `npm run texts:build` after changing one', () => {
    const kept = JSON.parse(readFileSync(new URL('../../../../resources/site/texts.json', import.meta.url), 'utf8')) as Record<string, string>;
    expect(Object.entries(kept)).toEqual(Object.entries(siteTexts(en)));
  });

  it('win over the originals, with the name filled in', () => {
    const t = createT();
    setSiteTexts({ 'landing.title': 'Good company at {app}.' });
    expect(t('landing.title', { app: 'Home' })).toBe('Good company at Home.');
    expect(t('landing.lead')).toBe(en.landing.lead);
    setSiteTexts({});
    expect(t('landing.title')).toBe(en.landing.title);
  });
});
