import { t } from '@collabhub/i18n';
import { Banner, Card, Icon, ListRow, Skeleton, TextField, useToast } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage, isPlanLimit } from '../errors';
import { Problem } from '../Problem';
import { useAddLocation, useLocationSearch } from './queries';

/** Search an address, tap a result to add it. Waits for typing to pause: the search is a metered API. */
export function LocationSearch({ quiet }: { /** No banner when added (the first setup shows it in its list). */ quiet?: boolean }) {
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
                    : () =>
                        add.mutate(r.place_id, {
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
