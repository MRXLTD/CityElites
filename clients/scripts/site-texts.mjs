// The website's own words, for the admin (Admin → Texts): resources/site/texts.json,
// in the order in which en.ts has them. `npm run texts:build`; a test fails when it is stale.
import { writeFileSync } from 'node:fs';
import { URL } from 'node:url';
import { en } from '../packages/i18n/src/en.ts';
import { siteTexts } from '../packages/i18n/src/site.ts';

writeFileSync(new URL('../../resources/site/texts.json', import.meta.url), `${JSON.stringify(siteTexts(en), null, 2)}\n`);
