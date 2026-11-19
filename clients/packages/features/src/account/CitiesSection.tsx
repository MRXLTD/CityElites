import { t } from '@collabhub/i18n';
import { Button, Card, Icon, ListRow, Pill, Skeleton, TextField, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { useCitySearch, useUpdateCities } from './queries';

type City = { id: number; name: string; country: string | null };

/**
 * A creator's cities (1 to 3, in order): where they create. The first is
 * home, which Discover uses when the device location is off.
 */
export function CitiesSection({ initial, max }: { initial: City[]; max: number }) {
  const [cities, setCities] = useState<City[]>(initial);
  const [query, setQuery] = useState('');
  const [q, setQ] = useState('');
  const save = useUpdateCities();
  const toast = useToast();
  const results = useCitySearch(q);

  useEffect(() => setCities(initial), [initial]);
  useEffect(() => {
    const id = setTimeout(() => setQ(query), 250);
    return () => clearTimeout(id);
  }, [query]);

  const label = (c: City) => (c.country ? `${c.name}, ${c.country}` : c.name);
  const move = (i: number, by: number) =>
    setCities((xs) => {
      const next = [...xs];
      const [c] = next.splice(i, 1);
      next.splice(i + by, 0, c!);
      return next;
    });
  const dirty = cities.map((c) => c.id).join() !== initial.map((c) => c.id).join();

  return (
    <div className="flex flex-col gap-4">
      {cities.length > 0 ? (
        <Card tone="list" padding="none">
          {cities.map((c, i) => (
            <ListRow
              key={c.id}
              title={label(c)}
              leading={<Icon name="pin" size="sm" className="text-accent" />}
              trailing={
                <span className="flex items-center gap-1">
                  {i === 0 ? <Pill tone="accent" className="ch-caps text-2xs">{t('account.homeCity')}</Pill> : (
                    <Button size="sm" variant="quiet" aria-label={t('account.makeHome', { city: c.name })} title={t('account.makeHome', { city: c.name })} onClick={() => move(i, -i)}>
                      <Icon name="home" size="sm" />
                    </Button>
                  )}
                  <Button size="sm" variant="quiet" aria-label={t('account.removeCity', { city: c.name })} onClick={() => setCities((xs) => xs.filter((x) => x.id !== c.id))}>
                    <Icon name="close" size="sm" />
                  </Button>
                </span>
              }
            />
          ))}
        </Card>
      ) : (
        <p className="text-sm text-fg-muted">{t('account.citiesEmpty')}</p>
      )}

      {cities.length < max ? (
        <>
          <TextField label={t('account.addCity')} icon="pin" type="search" autoComplete="off" value={query} onChange={(e) => setQuery(e.target.value)} />
          {q.trim().length >= 2 ? (
            results.isFetching ? (
              <Skeleton className="h-20 rounded-lg" />
            ) : (results.data?.data.length ?? 0) === 0 ? (
              <p className="text-sm text-fg-muted">{t('account.noCity')}</p>
            ) : (
              <Card tone="list" padding="none">
                {results.data!.data.map((c) => {
                  const chosen = cities.some((x) => x.id === c.id);
                  return (
                    <ListRow
                      key={c.id}
                      title={label(c)}
                      leading={<Icon name={chosen ? 'check' : 'plus'} size="sm" className="text-accent" />}
                      onClick={chosen ? undefined : () => { setCities((xs) => [...xs, c]); setQuery(''); setQ(''); }}
                    />
                  );
                })}
              </Card>
            )
          ) : null}
        </>
      ) : (
        <p className="text-sm text-fg-muted">{t('account.citiesFull', { max })}</p>
      )}

      <Button
        className="self-start"
        disabled={!dirty || cities.length === 0 || save.isPending}
        onClick={() => save.mutate(cities.map((c) => c.id), { onSuccess: () => toast.show(t('account.saved')), onError: (e) => toast.show(errorMessage(e), 'error') })}
      >
        {t('account.save')}
      </Button>
    </div>
  );
}
