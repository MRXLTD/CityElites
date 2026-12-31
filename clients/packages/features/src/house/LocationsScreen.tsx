import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Column, Columns, Icon, ListRow, MapView, PageHeader, QuietLink, SegmentedControl, Sheet, Skeleton, useToast, SkeletonRows } from '@collabhub/ui';
import { useMemo, useState } from 'react';
import { HoursFields, fullWeek, weekReady, type Day } from '../account/HoursFields';
import { errorMessage } from '../errors';
import { UpgradeCard, useUpgrade } from '../plans/UpgradeCard';
import { AreaPicker, LocationSearch } from './LocationSearch';
import { useAddLocation, useChangeLocation, useLocationHours, useLocations, useRemoveLocation, type PickedPlace } from './queries';

/**
 * The brand's locations: where creators visit, or, without a place of its own,
 * the cities it works in (user decision 2026-12-30: "Remote"). One opens to be
 * changed or removed; whoever is booked there is asked about the new address.
 */
export function LocationsScreen({ onBack }: { onBack: () => void }) {
  const list = useLocations();
  const locked = Boolean(useUpgrade('locations'));
  const [open, setOpen] = useState<number | null>(null);
  const [picked, setPicked] = useState<'place' | 'remote' | null>(null);
  const add = useAddLocation();
  const toast = useToast();

  const locations = useMemo(() => list.data?.data ?? [], [list.data]);
  const pins = useMemo(() => locations.map((l) => ({ id: l.id, lat: l.lat, lng: l.lng, label: l.label })), [locations]);
  const shown = locations.find((l) => l.id === open);
  const is = list.data?.remote ? 'remote' : 'place';
  const kind = picked ?? is;
  const full = kind === is && list.data ? locations.length >= list.data.max : false;

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader eyebrow={t(is === 'remote' ? 'locations.eyebrowRemote' : 'locations.eyebrow')} title={t('locations.title')} onBack={onBack} backLabel={t('common.back')} />
      <Columns className="px-5 md:px-8">
        {list.isPending ? <><Skeleton className="h-56 rounded-lg md:h-72 xl:h-96" /><SkeletonRows count={3} title /></> : null}
        {list.isError ? <Banner>{errorMessage(list.error)}</Banner> : null}

        {locations.length > 0 ? <MapView label={t('locations.map')} pins={pins} className="h-56 rounded-lg ring-1 ring-border md:h-72 xl:h-96" /> : null}

        <Column>

        {list.data ? (
          <div className="flex flex-col gap-2">
            <KindSwitch value={kind} onChange={setPicked} />
            <p className="px-1 text-sm text-fg-muted">{t(kind !== is && locations.length ? (kind === 'remote' ? 'locations.toRemote' : 'locations.toPlace') : kind === 'remote' ? 'locations.remoteHint' : 'locations.placeHint')}</p>
          </div>
        ) : null}

        {list.data && kind === is ? (
          <section className="flex flex-col gap-3" aria-labelledby="locations-yours">
            <h2 id="locations-yours" className="ch-caps text-xs text-fg-muted">
              {t(is === 'remote' ? 'locations.yourCities' : 'locations.yours')}
            </h2>
            <Card tone="list" padding="none">
              {locations.map((l) => (
                <ListRow
                  key={l.id}
                  title={l.label}
                  subtitle={l.remote ? t('locations.around', { km: l.radius_km ?? 0 }) : t(l.hours ? 'locations.ownHours' : 'locations.usualHours')}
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
            <h2 id="locations-add" className="ch-caps text-xs text-fg-muted">{t(kind === 'remote' ? 'locations.addCity' : 'locations.add')}</h2>
            {full ? (
              <p className="text-sm text-fg-muted">{t('locations.full', { max: list.data.max })}</p>
            ) : locked && kind === is ? <UpgradeCard feature="locations" /> : kind === 'remote' ? (
              <AreaPicker radius={list.data.radius} action={t('locations.addCity')} busy={add.isPending} onPick={(p) => add.mutate(p, { onSuccess: () => { setPicked(null); toast.show(t('locations.cityAdded')); }, onError: (e) => toast.show(errorMessage(e), 'error') })} />
            ) : (
              <LocationSearch />
            )}
          </section>
        ) : null}
        </Column>
      </Columns>
      <Sheet open={shown !== undefined} onOpenChange={(on) => !on && setOpen(null)} title={shown?.label ?? ''} description={shown && shown.address !== shown.label ? shown.address : undefined} closeLabel={t('common.close')}>
        {shown ? <OnePlace key={shown.id} place={shown} others={locations.filter((l) => l.id !== shown.id)} radius={list.data?.radius ?? []} usual={list.data?.hours ?? null} onDone={() => setOpen(null)} /> : null}
      </Sheet>
    </div>
  );
}

type Place = NonNullable<ReturnType<typeof useLocations>['data']>['data'][number];

/** Whether creators come to the brand, or it works without a place of its own. */
export function KindSwitch({ value, onChange }: { value: 'place' | 'remote'; onChange: (kind: 'place' | 'remote') => void }) {
  return <SegmentedControl block label={t('locations.kind')} value={value} onValueChange={onChange} options={[{ value: 'place', label: t('locations.withPlace') }, { value: 'remote', label: t('locations.remote') }]} />;
}

/** One location: when it is open (as the brand, or hours of its own: user decision 2026-12-30), another address, and taking it away. */
function OnePlace({ place, others, radius, usual, onDone }: { place: Place; others: Place[]; radius: readonly number[]; usual: Day[] | null; onDone: () => void }) {
  const save = useLocationHours();
  const remove = useRemoveLocation();
  const change = useChangeLocation();
  const toast = useToast();
  const [own, setOwn] = useState(place.hours !== null);
  const [week, setWeek] = useState(() => fullWeek(place.hours ?? usual));
  const [doing, setDoing] = useState<'change' | 'remove' | null>(null);
  const [next, setNext] = useState<{ picked: PickedPlace; label: string } | null>(null);
  const [instead, setInstead] = useState<number | null>(null);
  const dirty = own !== (place.hours !== null) || (own && JSON.stringify(week) !== JSON.stringify(fullWeek(place.hours)));
  const failed = (e: unknown) => toast.show(errorMessage(e), 'error');
  const done = (words: string) => ({ onSuccess: () => { toast.show(words); onDone(); }, onError: failed });
  const away = () => remove.mutate({ id: place.id, instead: instead ?? undefined }, done(t('locations.removed')));

  if (doing === 'remove') return (
    <div className="flex flex-col gap-5">
      <p className="text-fg-muted">{t('locations.moveTo')}</p>
      <Card tone="list" padding="none" role="radiogroup" aria-label={t('locations.moveTo')}>
        {others.map((o) => <ListRow key={o.id} title={o.label} leading={<Icon name="pin" size="sm" className="text-accent" />} trailing={instead === o.id ? <Icon name="check" size="sm" className="text-accent" /> : undefined} onClick={() => setInstead(o.id)} />)}
      </Card>
      <Banner tone="neutral">{t('locations.bookedAsked')}</Banner>
      <Button size="lg" disabled={instead === null || remove.isPending} onClick={away}>{t('locations.moveAndRemove')}</Button>
      <QuietLink onClick={() => setDoing(null)}>{t('common.back')}</QuietLink>
    </div>
  );
  if (doing === 'change') return (
    <div className="flex flex-col gap-5">
      {next ? (
        <>
          <p className="font-display text-lg">{next.label}</p>
          {place.in_use ? <Banner tone="neutral">{t('locations.bookedAsked')}</Banner> : null}
          <Button size="lg" disabled={change.isPending} onClick={() => change.mutate({ id: place.id, picked: next.picked }, done(t('locations.changed')))}>{t('locations.changeDo')}</Button>
        </>
      ) : <LocationSearch onPick={(picked, label) => setNext({ picked, label })} />}
      <QuietLink onClick={() => (next ? setNext(null) : setDoing(null))}>{t('common.back')}</QuietLink>
    </div>
  );
  return (
    <div className="flex flex-col gap-5">
      {place.remote ? (
        <AreaPicker radius={radius} start={{ id: place.city_id ?? 0, name: place.city ?? '', radius: place.radius_km ?? 0 }} action={t('account.save')} busy={change.isPending} onPick={(picked) => change.mutate({ id: place.id, picked }, done(t('account.saved')))} />
      ) : (
        <>
          <Button variant="secondary" onClick={() => setDoing('change')}>{t('locations.change')}</Button>
          <h3 className="font-display text-lg">{t('locations.hours')}</h3>
          <SegmentedControl block label={t('locations.hours')} value={own ? 'own' : 'usual'} onValueChange={(v) => setOwn(v === 'own')} options={[{ value: 'usual', label: t('locations.sameHours') }, { value: 'own', label: t('locations.ownHours') }]} />
          {own ? <HoursFields week={week} onChange={setWeek} /> : usual ? null : <p className="text-sm text-fg-muted">{t('locations.noHours')}</p>}
          <Button size="lg" disabled={!dirty || (own && !weekReady(week)) || save.isPending} onClick={() => save.mutate({ id: place.id, hours: own ? week : null }, done(t('account.saved')))}>
            {t('account.save')}
          </Button>
        </>
      )}
      {others.length === 0 ? (
        <p className="text-center text-sm text-fg-muted">{t('locations.lastOne')}</p>
      ) : (
        <QuietLink disabled={remove.isPending} onClick={() => (place.in_use && !place.remote ? setDoing('remove') : away())}>{t(place.remote ? 'locations.removeCity' : 'locations.removeThis')}</QuietLink>
      )}
    </div>
  );
}
