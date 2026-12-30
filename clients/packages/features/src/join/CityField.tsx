import { t } from '@collabhub/i18n';
import { Card, Icon, ListRow, TextField } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { useCityNames, useJoinOptions } from './queries';

export type ChosenCity = { id: number; name: string };

/**
 * The country, then a city of that country, always one from the list (user decision 2026-12-30):
 * its largest cities stand there at once, others appear while typing.
 */
export function CityField({ country, city, onChange }: { country: string; city: ChosenCity | null; onChange: (country: string, city: ChosenCity | null) => void }) {
  const countries = useJoinOptions().data?.countries ?? [];
  const [text, setText] = useState(city?.name ?? '');
  const [q, setQ] = useState('');
  const [open, setOpen] = useState(false);
  const found = useCityNames(country, q, open && city === null);
  useEffect(() => {
    const id = setTimeout(() => setQ(text.trim()), 200);
    return () => clearTimeout(id);
  }, [text]);
  const cities = open && city === null && country !== '' ? (found.data?.data ?? []).slice(0, 5) : [];
  const pick = (code: string) => { if (code !== country) { setText(''); onChange(code, null); } };

  return (
    <>
      <fieldset className="flex flex-col gap-3">
        <legend className="mb-2 ch-caps px-1 text-2xs text-fg-muted">{t('join.country')}</legend>
        {countries.length > 8 ? (
          <span className="relative flex h-12 items-center gap-2 rounded-control bg-surface px-4 ring-1 ring-inset ring-border focus-within:ring-2 focus-within:ring-focus">
            <select aria-label={t('join.country')} value={country} onChange={(e) => pick(e.target.value)} className="w-full bg-transparent text-base text-fg outline-none">
              {countries.map((c) => <option key={c.code} value={c.code}>{c.name}</option>)}
            </select>
          </span>
        ) : (
          <div role="radiogroup" aria-label={t('join.country')} className="flex flex-wrap gap-2">
            {countries.map((c) => (
              <button key={c.code} type="button" role="radio" aria-checked={c.code === country} data-state={c.code === country ? 'on' : undefined} onClick={() => pick(c.code)} className="ch-caps rounded-control ch-chip px-4 py-2.5 text-center text-xs outline-focus focus-visible:outline-2">
                {c.name}
              </button>
            ))}
          </div>
        )}
      </fieldset>
      <div className="flex flex-col gap-2">
        <TextField
          label={t('join.city')}
          icon="pin"
          value={text}
          onFocus={() => setOpen(true)}
          onChange={(e) => { setOpen(true); setText(e.target.value); if (city) onChange(country, null); }}
          required
          autoComplete="off"
          maxLength={100}
        />
        {cities.length ? (
          <Card tone="list" padding="none" aria-label={t('join.cities')} role="group">
            {cities.map((c) => (
              <ListRow key={c.id} title={c.name} leading={<Icon name="pin" size="sm" className="text-accent" />} onClick={() => { setText(c.name); setOpen(false); onChange(country, { id: c.id, name: c.name }); }} />
            ))}
          </Card>
        ) : null}
        {open && city === null && text.trim().length > 1 && found.isSuccess && q === text.trim() && cities.length === 0 ? <p className="px-1 text-sm text-fg-muted">{t('join.noCity')}</p> : null}
      </div>
    </>
  );
}
