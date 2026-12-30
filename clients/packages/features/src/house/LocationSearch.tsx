import { t } from '@collabhub/i18n';
import { Banner, Button, Card, FilterChips, Icon, ListRow, Skeleton, TextField, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage, isPlanLimit } from '../errors';
import { Problem } from '../Problem';
import { useAddLocation, useAreaCities, useLocationSearch, type PickedPlace, type Radius } from './queries';

/** Search an address, tap a result to add it. Waits for typing to pause: the search is a metered API. */
export function LocationSearch({ quiet, onPick }: { /** No banner when added (the first setup shows it in its list). */ quiet?: boolean; /** In place of adding it. */ onPick?: (picked: PickedPlace, label: string) => void }) {
  const add = useAddLocation();
  const toast = useToast();
  const [query, setQuery] = useState('');
  const [q, setQ] = useState('');
  const results = useLocationSearch(q);

  useEffect(() => {
    const id = setTimeout(() => setQ(query), 400);
    return () => clearTimeout(id);
  }, [query]);

  return (
    <div className="flex flex-col gap-3">
      <TextField label={t('locations.search')} icon="pin" type="search" autoComplete="off" hint={t('locations.searchHint')} value={query} onChange={(e) => setQuery(e.target.value)} />
      {isPlanLimit(add.error) ? <Problem error={add.error} /> : null}
      {q.trim().length >= 3 ? (
        results.isFetching ? (
          <Skeleton className="h-24 rounded-lg" />
        ) : results.isError ? (
          <Banner>{errorMessage(results.error)}</Banner>
        ) : (results.data?.data.length ?? 0) === 0 ? (
          <p className="text-sm text-fg-muted">{t('locations.noResults')}</p>
        ) : (
          <Card tone="list" padding="none">
            {results.data!.data.map((r) => (
              <ListRow
                key={r.place_id}
                title={r.label}
                subtitle={r.city ?? undefined}
                leading={<Icon name="plus" size="sm" className="text-accent" />}
                onClick={
                  add.isPending
                    ? undefined
                    : () => onPick ? onPick({ place_id: r.place_id }, r.label) :
                        add.mutate({ place_id: r.place_id }, {
                          onSuccess: () => {
                            setQuery('');
                            setQ('');
                            if (!quiet) toast.show(t('locations.added'));
                          },
                          // What the plan includes takes a moment to read, and leads somewhere: it stays below.
                          onError: (e) => (isPlanLimit(e) ? undefined : toast.show(errorMessage(e), 'error')),
                        })
                }
              />
            ))}
          </Card>
        )
      ) : null}
    </div>
  );
}

/** Without a place of their own (user decision 2026-12-30): a city, and how far around it they go. */
export function AreaPicker({ radius, start, action, busy, onPick }: { /** The distances to choose from. */ radius: readonly number[]; start?: { id: number; name: string; radius: number }; action: string; busy?: boolean; onPick: (picked: PickedPlace) => void }) {
  const [city, setCity] = useState(start ? { id: start.id, name: start.name } : null);
  const [text, setText] = useState(start?.name ?? '');
  const [q, setQ] = useState('');
  const [km, setKm] = useState(start?.radius ?? radius[2] ?? radius[0] ?? 50);
  const found = useAreaCities(city ? '' : q);
  useEffect(() => {
    const id = setTimeout(() => setQ(text.trim()), 200);
    return () => clearTimeout(id);
  }, [text]);
  return (
    <div className="flex flex-col gap-4">
      <TextField label={t('locations.city')} icon="pin" autoComplete="off" maxLength={100} value={text} onChange={(e) => { setText(e.target.value); setCity(null); }} />
      {!city && found.data?.data.length ? (
        <Card tone="list" padding="none" role="group" aria-label={t('locations.city')}>
          {found.data.data.slice(0, 5).map((c) => <ListRow key={c.id} title={c.name} subtitle={c.country ?? undefined} leading={<Icon name="pin" size="sm" className="text-accent" />} onClick={() => { setCity({ id: c.id, name: c.name }); setText(c.name); }} />)}
        </Card>
      ) : null}
      {!city && q.length > 1 && q === text.trim() && found.isSuccess && !found.data.data.length ? <p className="px-1 text-sm text-fg-muted">{t('locations.noCity')}</p> : null}
      <div className="flex flex-col gap-2">
        <p className="ch-caps px-1 text-2xs text-fg-muted">{t('locations.radius')}</p>
        <FilterChips wraps label={t('locations.radius')} value={String(km)} onValueChange={(v) => setKm(Number(v))} options={radius.map((r) => ({ value: String(r), label: t('locations.km', { km: r }) }))} />
      </div>
      <Button size="lg" disabled={!city || busy} onClick={() => { if (city) { onPick({ city_id: city.id, radius_km: String(km) as Radius }); if (!start) { setCity(null); setText(''); } } }}>{action}</Button>
    </div>
  );
}
