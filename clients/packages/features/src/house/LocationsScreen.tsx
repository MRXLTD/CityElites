import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Column, Columns, Icon, ListRow, MapView, PageHeader, QuietLink, SegmentedControl, Sheet, Skeleton, useToast, SkeletonRows } from '@collabhub/ui';
import { useMemo, useState } from 'react';
import { HoursFields, fullWeek, weekReady, type Day } from '../account/HoursFields';
import { errorMessage } from '../errors';
import { UpgradeCard, useUpgrade } from '../plans/UpgradeCard';
import { LocationSearch } from './LocationSearch';
import { useLocationHours, useLocations, useRemoveLocation } from './queries';

/**
 * The brand's business locations (1 to 10): where creators visit. Search an
 * address, tap a result to add it; remove any that no invitation or open
 * booking uses, but never the last one.
 */
export function LocationsScreen({ onBack }: { onBack: () => void }) {
  const list = useLocations();
  const locked = useUpgrade('locations') !== null;
  const [open, setOpen] = useState<number | null>(null);

  const locations = useMemo(() => list.data?.data ?? [], [list.data]);
  const pins = useMemo(() => locations.map((l) => ({ id: l.id, lat: l.lat, lng: l.lng, label: l.label })), [locations]);
  const shown = locations.find((l) => l.id === open);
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
              {locations.map((l) => (
                <ListRow
                  key={l.id}
                  title={l.label}
                  subtitle={t(l.hours ? 'locations.ownHours' : 'locations.usualHours')}
                  leading={<Icon name="pin" size="sm" className="text-accent" />}
                  trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />}
                  onClick={() => setOpen(l.id)}
                />
              ))}
            </Card>
          </section>
        ) : null}

        {list.data ? (
          <section className="flex flex-col gap-3" aria-labelledby="locations-add">
            <h2 id="locations-add" className="ch-caps text-xs text-fg-muted">{t('locations.add')}</h2>
            {full ? (
              <p className="text-sm text-fg-muted">{t('locations.full', { max: list.data.max })}</p>
            ) : locked ? <UpgradeCard feature="locations" /> : (
              <LocationSearch />
            )}
          </section>
        ) : null}
        </Column>
      </Columns>
      <Sheet open={shown !== undefined} onOpenChange={(on) => !on && setOpen(null)} title={shown?.label ?? ''} description={shown && shown.address !== shown.label ? shown.address : undefined} closeLabel={t('common.close')}>
        {shown ? <OnePlace key={shown.id} place={shown} usual={list.data?.hours ?? null} last={locations.length <= 1} onDone={() => setOpen(null)} /> : null}
      </Sheet>
    </div>
  );
}

type Place = NonNullable<ReturnType<typeof useLocations>['data']>['data'][number];

/** One location: when it is open (as the brand, or hours of its own: user decision 2026-12-30), and taking it away. */
function OnePlace({ place, usual, last, onDone }: { place: Place; usual: Day[] | null; last: boolean; onDone: () => void }) {
  const save = useLocationHours();
  const remove = useRemoveLocation();
  const toast = useToast();
  const [own, setOwn] = useState(place.hours !== null);
  const [week, setWeek] = useState(() => fullWeek(place.hours ?? usual));
  const dirty = own !== (place.hours !== null) || (own && JSON.stringify(week) !== JSON.stringify(fullWeek(place.hours)));
  const failed = (e: unknown) => toast.show(errorMessage(e), 'error');
  return (
    <div className="flex flex-col gap-5">
      <h3 className="font-display text-lg">{t('locations.hours')}</h3>
      <SegmentedControl block label={t('locations.hours')} value={own ? 'own' : 'usual'} onValueChange={(v) => setOwn(v === 'own')} options={[{ value: 'usual', label: t('locations.sameHours') }, { value: 'own', label: t('locations.ownHours') }]} />
      {own ? <HoursFields week={week} onChange={setWeek} /> : usual ? null : <p className="text-sm text-fg-muted">{t('locations.noHours')}</p>}
      <Button size="lg" disabled={!dirty || (own && !weekReady(week)) || save.isPending} onClick={() => save.mutate({ id: place.id, hours: own ? week : null }, { onSuccess: () => { toast.show(t('account.saved')); onDone(); }, onError: failed })}>
        {t('account.save')}
      </Button>
      {place.in_use || last ? (
        <p className="text-center text-sm text-fg-muted">{t(place.in_use ? 'locations.inUse' : 'locations.lastOne')}</p>
      ) : (
        <QuietLink disabled={remove.isPending} onClick={() => remove.mutate(place.id, { onSuccess: () => { toast.show(t('locations.removed')); onDone(); }, onError: failed })}>{t('locations.removeThis')}</QuietLink>
      )}
    </div>
  );
}
