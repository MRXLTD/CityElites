// Every text of the web app, for the admin (Admin → Texts): resources/words/web.json,
// in the order in which en.ts has them. `npm run texts:build`; a test fails when it is stale.
import { writeFileSync } from 'node:fs';
import { URL } from 'node:url';
import { en } from '../packages/i18n/src/en.ts';
import { flatTexts } from '../packages/i18n/src/flat.ts';

writeFileSync(new URL('../../resources/words/web.json', import.meta.url), `${JSON.stringify(flatTexts(en), null, 2)}\n`);
