import { t } from '@collabhub/i18n';
import { Card, Icon, ListRow, Skeleton, TextField } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { useCitySearch } from './queries';

export type City = { id: number; name: string; country: string | null };
const label = (c: City) => (c.country ? `${c.name}, ${c.country}` : c.name);

/** A creator's city (one since 2026-12-30, U): chosen from the list that appears while typing. Left without a choice, the one before stands. */
export function CityPicker({ city, onChange, hideLabel }: { city: City | null; onChange: (city: City) => void; /** The block around it already says so. */ hideLabel?: boolean }) {
  const [query, setQuery] = useState<string | null>(null);
  const [q, setQ] = useState('');
  const results = useCitySearch(q);
  useEffect(() => {
    const id = setTimeout(() => setQ(query ?? ''), 250);
    return () => clearTimeout(id);
  }, [query]);
  const found = results.data?.data ?? [];

  return (
    <div className="flex flex-col gap-2" onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget)) setQuery(null); }}>
      <TextField label={t('account.city')} hideLabel={hideLabel} icon="pin" autoComplete="off" value={query ?? (city ? label(city) : '')} onFocus={(e) => e.currentTarget.select()} onChange={(e) => setQuery(e.target.value)} />
      {query !== null && q.trim().length >= 2 ? (
        results.isFetching ? <Skeleton className="h-20 rounded-lg" /> : found.length === 0 ? <p className="px-1 text-sm text-fg-muted">{t('account.noCity')}</p> : (
          <Card tone="list" padding="none">
            {/* The list keeps the field's focus, so a tap reaches it before it goes. */}
            {found.slice(0, 6).map((c) => (
              <div key={c.id} role="presentation" onMouseDown={(e) => e.preventDefault()}>
                <ListRow title={label(c)} leading={<Icon name="pin" size="sm" className="text-accent" />} onClick={() => { onChange(c); setQuery(null); setQ(''); }} />
              </div>
            ))}
          </Card>
        )
      ) : null}
    </div>
  );
}
