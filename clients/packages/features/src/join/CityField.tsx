import { t } from '@collabhub/i18n';
import { Card, Icon, ListRow, TextField } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { useCityNames } from './queries';

/**
 * The city of a creator who applies: names that fit appear while typing (user
 * decision 2026-12-26). One that is not on the list may stay as it was typed.
 */
export function CityField({ value, onChange }: { value: string; onChange: (value: string) => void }) {
  const [q, setQ] = useState('');
  const [chosen, setChosen] = useState('');
  const found = useCityNames(q);
  useEffect(() => {
    const id = setTimeout(() => setQ(value === chosen ? '' : value.trim()), 200);
    return () => clearTimeout(id);
  }, [value, chosen]);
  const cities = value === chosen || value.trim().length < 2 ? [] : (found.data?.data ?? []).slice(0, 5);

  return (
    <div className="flex flex-col gap-2">
      <TextField label={t('join.city')} icon="pin" value={value} onChange={(e) => onChange(e.target.value)} required autoComplete="off" maxLength={100} />
      {cities.length ? (
        <Card tone="list" padding="none" aria-label={t('join.cities')} role="group">
          {cities.map((c) => {
            const name = c.country ? `${c.name}, ${c.country}` : c.name;
            return <ListRow key={c.id} title={name} leading={<Icon name="pin" size="sm" className="text-accent" />} onClick={() => { setChosen(name); onChange(name); }} />;
          })}
        </Card>
      ) : null}
    </div>
  );
}
