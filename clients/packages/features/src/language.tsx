import type { Api } from '@collabhub/api';
import { changeWords, t, words } from '@collabhub/i18n';
import { Chip, Icon, useToast } from '@collabhub/ui';
import { useEffect } from 'react';
import { unwrap, useApi } from './api';
import { errorMessage } from './errors';
import { useMe } from './session';

/**
 * The language of the pages (user decision 2026-12-30). The server writes it and
 * its texts into the page; another one is fetched and changes the words in place
 * (user decision 2026-12-31), with everything typed and open left as it is. It belongs
 * to the account; the cookie keeps it for this browser when somebody logs out.
 */
const COOKIE = 'language';

const keep = (code: string) => {
  document.cookie = `${COOKIE}=${code}; path=/; max-age=31536000; samesite=lax${window.location.protocol === 'https:' ? '; secure' : ''}`;
};

export const hasLanguages = () => words().languages.length > 1;

let asked = '';

/** The same page in another language. */
async function speak(api: Api, code: string): Promise<void> {
  asked = code;
  const { texts, ...sent } = unwrap(await api.GET('/words/{language}', { params: { path: { language: code }, query: { for: 'web' } } }));
  // Tapped on to a third one meanwhile.
  if (asked !== code) return;
  keep(code);
  changeWords({ ...sent, texts: texts as Record<string, string> });
}

/** After a login, a choice in App settings or one on another device: the page follows the account. */
export function useAccountLanguage(): void {
  const wanted = useMe().data?.language;
  const api = useApi();
  useEffect(() => {
    if (!wanted) return;
    if (wanted !== words().language) {
      // Without internet the words stay as they are until the page is opened again.
      speak(api, wanted).catch(() => {});
    } else if (hasLanguages()) keep(wanted);
  }, [api, wanted]);
}

/** The round button beside Log in; the device's own list lies over it. Not there while there is one language. */
export function LanguageButton() {
  const api = useApi();
  const { show } = useToast();
  if (!hasLanguages()) return null;
  const { language, languages } = words();
  return (
    <span className="tap relative inline-flex size-11 shrink-0 lg:size-12 items-center justify-center rounded-round text-fg ring-1 ring-border has-focus-visible:outline-2 has-focus-visible:outline-focus">
      <Icon name="globe" />
      <select aria-label={t('settings.language')} value={language} onChange={(e) => speak(api, e.target.value).catch((error: unknown) => show(errorMessage(error), 'error'))} className="absolute inset-0 size-full cursor-pointer rounded-round bg-surface text-base text-fg opacity-0">
        {languages.map((l) => <option key={l.code} value={l.code}>{l.name}</option>)}
      </select>
    </span>
  );
}

/** The same choice in App settings, English first. */
export function LanguageChips({ onPick }: { onPick: (code: string) => void }) {
  const { language, languages } = words();
  return (
    <div role="group" aria-label={t('settings.language')} className="flex flex-wrap gap-2">
      {languages.map((l) => <Chip key={l.code} on={l.code === language} onClick={() => l.code !== language && onPick(l.code)}>{l.name}</Chip>)}
    </div>
  );
}
