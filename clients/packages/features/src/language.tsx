import { t, words } from '@collabhub/i18n';
import { Chip, Icon } from '@collabhub/ui';
import { useEffect } from 'react';
import { useMe } from './session';

/**
 * The language of the pages (user decision 2026-12-30). The server writes it and
 * its texts into the page, so another one is a page loaded anew. It belongs to
 * the account; the cookie keeps it for this browser when somebody logs out.
 */
const COOKIE = 'language';
const TRIED = 'reloaded-for-language';

const keep = (code: string) => {
  document.cookie = `${COOKIE}=${code}; path=/; max-age=31536000; samesite=lax${window.location.protocol === 'https:' ? '; secure' : ''}`;
};

export const hasLanguages = () => words().languages.length > 1;

/** Loads the page anew in another language. */
export function speak(code: string): void {
  keep(code);
  window.location.reload();
}

/** After a login, or when the language was changed on another device: the page follows the account, once. */
export function useAccountLanguage(): void {
  const wanted = useMe().data?.language;
  useEffect(() => {
    if (!wanted) return;
    try {
      if (wanted === words().language) {
        window.sessionStorage.removeItem(TRIED);
        if (hasLanguages()) keep(wanted);
        return;
      }
      // Without internet the page kept here comes back as it was: not again and again.
      if (window.sessionStorage.getItem(TRIED) === wanted) return;
      window.sessionStorage.setItem(TRIED, wanted);
    } catch {
      return;
    }
    speak(wanted);
  }, [wanted]);
}

/** The round button beside Log in; the device's own list lies over it. Not there while there is one language. */
export function LanguageButton() {
  if (!hasLanguages()) return null;
  const { language, languages } = words();
  return (
    <span className="tap relative inline-flex size-11 shrink-0 lg:size-12 items-center justify-center rounded-round text-fg ring-1 ring-border has-focus-visible:outline-2 has-focus-visible:outline-focus">
      <Icon name="globe" />
      <select aria-label={t('settings.language')} value={language} onChange={(e) => speak(e.target.value)} className="absolute inset-0 size-full cursor-pointer rounded-round bg-surface text-base text-fg opacity-0">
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
