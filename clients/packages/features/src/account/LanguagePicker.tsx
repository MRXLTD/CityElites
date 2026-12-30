import { t } from '@collabhub/i18n';
import { Icon } from '@collabhub/ui';

/** The languages somebody makes content in: chosen from a list, never typed (user decision 2026-12-30). */
export function LanguagePicker({ languages, chosen, max, onChange }: { languages: { code: string; name: string }[]; chosen: string[]; max: number; onChange: (codes: string[]) => void }) {
  return (
    <div role="group" aria-label={t('account.languages')} className="flex flex-wrap items-center gap-2">
      {chosen.map((code) => {
        const name = languages.find((l) => l.code === code)?.name;
        return name ? (
          <span key={code} className="ch-caps inline-flex h-9 items-center gap-1 rounded-pill bg-action-gradient pl-3.5 pr-2 text-xs text-action-fg">
            {name}
            <button type="button" aria-label={t('account.nicheRemove', { name })} onClick={() => onChange(chosen.filter((c) => c !== code))} className="flex size-5 items-center justify-center rounded-round outline-focus hover:bg-bg/20 focus-visible:outline-2">
              <Icon name="close" size="sm" />
            </button>
          </span>
        ) : null;
      })}
      {chosen.length < max ? (
        <span className="relative inline-flex h-9 items-center gap-1.5 rounded-pill px-3.5 ring-1 ring-border-strong has-focus-visible:outline-2 has-focus-visible:outline-focus">
          <Icon name="plus" size="sm" className="text-accent" />
          <span aria-hidden="true" className="ch-caps text-xs">{t('account.addLanguage')}</span>
          {/* The device's own list lies over it: it can be searched by typing. */}
          <select aria-label={t('account.addLanguage')} value="" onChange={(e) => onChange([...chosen, e.target.value])} className="absolute inset-0 size-full cursor-pointer bg-surface text-base text-fg opacity-0">
            <option value="" disabled>{t('account.addLanguage')}</option>
            {languages.filter((l) => !chosen.includes(l.code)).map((l) => <option key={l.code} value={l.code}>{l.name}</option>)}
          </select>
        </span>
      ) : null}
    </div>
  );
}
