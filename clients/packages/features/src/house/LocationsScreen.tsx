import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Column, Columns, Icon, ListRow, MapView, PageHeader, Skeleton, useToast, SkeletonRows } from '@collabhub/ui';
import { useMemo } from 'react';
import { errorMessage } from '../errors';
import { LocationSearch } from './LocationSearch';
import { useLocations, useRemoveLocation } from './queries';

/**
 * The brand's business locations (1 to 10): where creators visit. Search an
 * address, tap a result to add it; remove any that no invitation or open
 * booking uses, but never the last one.
 */
export function LocationsScreen({ onBack }: { onBack: () => void }) {
  const list = useLocations();
  const remove = useRemoveLocation();
  const toast = useToast();

  const locations = useMemo(() => list.data?.data ?? [], [list.data]);
  const pins = useMemo(() => locations.map((l) => ({ id: l.id, lat: l.lat, lng: l.lng, label: l.label })), [locations]);
  const full = list.data ? locations.length >= list.data.max : false;

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader eyebrow={t('locations.eyebrow')} title={t('locations.title')} onBack={onBack} backLabel={t('common.back')} />
      <Columns className="px-5 md:px-8">
        {list.isPending ? <><Skeleton className="h-56 rounded-lg md:h-72 xl:h-96" /><SkeletonRows count={3} title /></> : null}
        {list.isError ? <Banner>{errorMessage(list.error)}</Banner> : null}

        {locations.length > 0 ? <MapView label={t('locations.map')} pins={pins} className="h-56 rounded-lg ring-1 ring-border md:h-72 xl:h-96" /> : null}

        <Column>

        {list.data ? (
          <section className="flex flex-col gap-3" aria-labelledby="locations-yours">
            <h2 id="locations-yours" className="ch-caps text-xs text-fg-muted">
              {t('locations.yours')}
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
              <LocationSearch />
            )}
          </section>
        ) : null}
        </Column>
      </Columns>
    </div>
  );
}
