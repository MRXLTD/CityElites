import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, ListRow, MapView, PageHeader, Skeleton, TextField, useToast } from '@collabhub/ui';
import { useEffect, useMemo, useState } from 'react';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { useAddLocation, useLocations, useLocationSearch, useRemoveLocation } from './queries';

/** Waits for typing to pause: the address search is a metered API. */
function useDebounced(value: string, ms = 400) {
  const [v, setV] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setV(value), ms);
    return () => clearTimeout(id);
  }, [value, ms]);
  return v;
}

/**
 * The brand's business locations (1 to 10): where creators visit. Search an
 * address, tap a result to add it; remove any that no invitation or open
 * booking uses, but never the last one.
 */
export function LocationsScreen({ onBack, onAccount }: { onBack: () => void; onAccount: () => void }) {
  const list = useLocations();
  const me = useMe();
  const add = useAddLocation();
  const remove = useRemoveLocation();
  const toast = useToast();
  const [query, setQuery] = useState('');
  const q = useDebounced(query);
  const results = useLocationSearch(q);

  const locations = useMemo(() => list.data?.data ?? [], [list.data]);
  const pins = useMemo(() => locations.map((l) => ({ id: l.id, lat: l.lat, lng: l.lng, label: l.label })), [locations]);
  const full = list.data ? locations.length >= list.data.max : false;
  const needsPhoto = me.data?.account_type === 'brand' && !me.data.image_url;

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader title={t('locations.title')} subtitle={t('locations.subtitle')} onBack={onBack} backLabel={t('common.back')} />
      <div className="flex flex-col gap-6 px-5 md:px-8">
        {list.data && !list.data.profile_complete ? (
          <Banner tone="accent">
            <span className="block font-display">{t('setup.brandTitle')}</span>
            <span className="block">{locations.length === 0 ? t('locations.needOne') : needsPhoto ? t('locations.needPhoto') : t('setup.brandBody')}</span>
            {needsPhoto ? (
              <button type="button" onClick={onAccount} className="mt-2 inline-block font-semibold underline outline-focus focus-visible:outline-2">
                {t('locations.addPhoto')}
              </button>
            ) : null}
          </Banner>
        ) : null}

        {list.isPending ? <Skeleton className="h-48 rounded-lg" /> : null}
        {list.isError ? <Banner>{errorMessage(list.error)}</Banner> : null}

        {locations.length > 0 ? <MapView label={t('locations.map')} pins={pins} className="h-56 rounded-lg ring-1 ring-border md:h-72" /> : null}

        {list.data ? (
          <section className="flex flex-col gap-3" aria-labelledby="locations-yours">
            <h2 id="locations-yours" className="ch-caps text-xs text-fg-muted">
              {t('locations.count', { count: locations.length, max: list.data.max })}
            </h2>
            <Card tone="list" padding="none">
              {locations.map((l) => {
                const blocked = l.in_use || locations.length <= 1;
                return (
                  <ListRow
                    key={l.id}
                    title={l.label}
                    subtitle={l.in_use ? t('locations.inUse') : l.address === l.label ? undefined : l.address}
                    leading={<Icon name="pin" size="sm" className="text-accent" />}
                    trailing={
                      <Button
                        size="sm"
                        variant="quiet"
                        disabled={blocked || remove.isPending}
                        aria-label={t('locations.removeOne', { address: l.label })}
                        title={l.in_use ? t('locations.inUse') : locations.length <= 1 ? t('locations.lastOne') : undefined}
                        onClick={() => remove.mutate(l.id, { onSuccess: () => toast.show(t('locations.removed')), onError: (e) => toast.show(errorMessage(e), 'error') })}
                      >
                        {t('locations.remove')}
                      </Button>
                    }
                  />
                );
              })}
            </Card>
          </section>
        ) : null}

        {list.data ? (
          <section className="flex flex-col gap-3" aria-labelledby="locations-add">
            <h2 id="locations-add" className="ch-caps text-xs text-fg-muted">{t('locations.add')}</h2>
            {full ? (
              <p className="text-sm text-fg-muted">{t('locations.full', { max: list.data.max })}</p>
            ) : (
              <>
                <TextField
                  label={t('locations.search')}
                  icon="pin"
                  type="search"
                  autoComplete="off"
                  hint={t('locations.searchHint')}
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                />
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
                                      toast.show(t('locations.added'));
                                    },
                                    onError: (e) => toast.show(errorMessage(e), 'error'),
                                  })
                          }
                        />
                      ))}
                    </Card>
                  )
                ) : null}
              </>
            )}
          </section>
        ) : null}
      </div>
    </div>
  );
}
