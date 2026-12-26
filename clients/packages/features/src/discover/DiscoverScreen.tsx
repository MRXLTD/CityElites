import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, ClockGlass, EmptyState, Icon, MapView, SegmentedControl, Sheet, Skeleton, cx, useGlide, type MapPin } from '@collabhub/ui';
import { useEffect, useMemo, useRef, useState } from 'react';
import { errorMessage } from '../errors';
import { countLine, distanceKm, formatDays } from '../format';
import { useMe } from '../session';
import { useJoinOptions } from '../join/queries';
import { TripSheet } from '../trips/TripSheet';
import { useTrips } from '../trips/queries';
import { InvitationCard } from './InvitationCard';
import { useInvitations } from './queries';

type Sort = 'near' | 'newest' | 'oldest';
type Show = 'eligible' | 'all';
type Where = { lat: number; lng: number } | null;
type Located = 'asking' | 'device' | 'home' | 'none';

/**
 * Discover: a map of every brand location, one line with the Filters button,
 * then the invitations (user decision 2026-12-25). The sheet has where (near
 * you, or on one of your trips), the order, for you or all, and the niche.
 * Phones and tablets keep the map pinned at the top while the list slides up
 * over it, fading the map out as you scroll (and back in on the way up);
 * desktop splits the list and a sticky map side by side.
 */
export function DiscoverScreen({ onOpen }: { onOpen: (code: string) => void }) {
  const me = useMe();
  const [sort, setSort] = useState<Sort>('near');
  const [show, setShow] = useState<Show>('eligible');
  const [niche, setNiche] = useState<string | null>(null);
  const [device, setDevice] = useState<Where>(null);
  const [tripId, setTripId] = useState<number | null>(null);
  const [filtering, setFiltering] = useState(false);
  const [adding, setAdding] = useState(false);
  const [located, setLocated] = useState<Located>('asking');
  const mapBox = useRef<HTMLDivElement>(null);
  const list = useRef<HTMLDivElement>(null);
  const clock = useRef<HTMLDivElement>(null);
  useMapFade(mapBox, list, clock);
  const cards = useRef<HTMLDivElement>(null);
  useGlide(cards);
  const trips = useTrips().data;
  const trip = trips?.data.find((x) => x.id === tripId) ?? null;
  const query = useInvitations(trip ? { trip: trip.id } : {});
  const all = useMemo(() => query.data?.data ?? [], [query.data]);
  const home = me.data?.home ?? null;
  // On a trip the city they go to counts, not where they are now.
  const where = useMemo<Where>(() => (trip ? (trip.lat !== null && trip.lng !== null ? { lat: trip.lat, lng: trip.lng } : null) : device), [trip, device]);

  const locate = () => {
    const fallback = () => {
      if (home) {
        setDevice({ lat: home.lat, lng: home.lng });
        setLocated('home');
      } else {
        setDevice(null);
        setLocated('none');
      }
    };
    if (!('geolocation' in navigator)) return fallback();
    navigator.geolocation.getCurrentPosition(
      (p) => {
        setDevice({ lat: p.coords.latitude, lng: p.coords.longitude });
        setLocated('device');
      },
      fallback,
      { timeout: 8000, maximumAge: 300_000 },
    );
  };

  useEffect(() => {
    if (me.isSuccess) locate();
    // Locate once the account (and its saved city) is known.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [me.isSuccess]);

  // Eligible: only the member's own niches; All: every niche (user decision 2026-12-18).
  const options = useJoinOptions();
  const niches = useMemo(() => {
    if (show === 'eligible') return ((me.data?.niches ?? []) as unknown[]).map(String);
    return options.data?.niches.map((n) => n.name) ?? [...new Set(all.flatMap((i) => i.niches ?? []))].sort();
  }, [show, me.data?.niches, options.data, all]);
  useEffect(() => {
    if (niche && !niches.includes(niche)) setNiche(null);
  }, [niche, niches]);

  const items = useMemo(() => {
    const withDistance = all.map((inv) => ({
      inv,
      km: where && inv.locations.length ? Math.min(...inv.locations.map((l) => distanceKm(where, { lat: l.lat, lng: l.lng }))) : null,
    }));
    const shown = withDistance.filter(({ inv }) => {
      if (niche && !(inv.niches ?? []).includes(niche)) return false;
      if (show === 'eligible') return inv.eligibility?.eligible ?? true;
      return true;
    });
    const time = (s?: string) => (s ? new Date(s).getTime() : 0);
    if (sort === 'near' && where) shown.sort((a, b) => (a.km ?? Infinity) - (b.km ?? Infinity));
    else if (sort === 'oldest') shown.sort((a, b) => time(a.inv.created_at) - time(b.inv.created_at));
    else shown.sort((a, b) => time(b.inv.created_at) - time(a.inv.created_at));
    return shown;
  }, [all, where, niche, show, sort]);

  const pins: MapPin[] = useMemo(
    () => items.flatMap(({ inv }) => inv.locations.map((l) => ({ id: inv.id, lat: l.lat, lng: l.lng, label: `${inv.title}, ${inv.brand.name}`, muted: inv.eligibility ? !inv.eligibility.eligible : false }))),
    [items],
  );

  // One caption for every sort, so the list never jumps (user decisions 2026-12-19
  // and 2026-12-24). Nothing to say while the device is still being located: its
  // line is kept all the same.
  const locationLine = trip
    ? t('discover.showingTrip', { city: trip.city, dates: formatDays(trip.starts_on, trip.ends_on) })
    : sort === 'oldest'
      ? t('discover.showingEarliest')
      : sort === 'newest' || located === 'none'
        ? t('discover.showingLatest')
        : located === 'device'
          ? t('discover.nearYou')
          : located === 'home' && home
            ? t('discover.nearCity', { city: home.city })
            : null;
  const filtered = trip !== null || sort !== 'near' || show !== 'eligible' || niche !== null;
  const clear = () => {
    setTripId(null);
    setSort('near');
    setShow('eligible');
    setNiche(null);
  };

  const map = (
    <MapView
      label={t('discover.map')}
      bleeds
      pins={pins}
      me={where}
      onSelect={(id) => { const hit = items.find(({ inv }) => inv.id === id); if (hit) onOpen(hit.inv.code); }}
      className="size-full"
    />
  );

  return (
    <>
      {/* What the list fades out behind: the clock of an installed app. Not in the row below, where it would take a gap. */}
      <ClockGlass ref={clock} />
      <div className="lg:mx-auto lg:-mb-10 lg:flex lg:max-w-6xl lg:h-dvh lg:gap-8 lg:overflow-hidden lg:px-8">
        {/* Map: pinned on top for phones/tablets (fades as the list covers it); on desktop the page is one screen tall, the map fills its side and only the list scrolls */}
        <div ref={mapBox} className="h-map sticky top-0 z-0 md:top-6 md:mx-8 md:mt-6 md:overflow-hidden md:rounded-xl md:ring-1 md:ring-border lg:relative lg:top-0 lg:order-2 lg:mx-0 lg:mt-12 lg:mb-6 lg:h-auto lg:w-2/5 lg:shrink-0 lg:self-stretch">
          {map}
          <div className="pointer-events-none absolute inset-x-0 top-0 z-400 flex justify-end p-3 pt-safe md:pt-3">
            <div className="pointer-events-auto mt-2">
              <BarButton icon="locate" label={t('discover.locate')} onClick={locate} />
            </div>
          </div>
        </div>

        <div ref={list} className="relative -mt-6 min-h-dvh min-w-0 flex-1 rounded-t-xl bg-bg pt-6 md:mt-6 md:pb-6 lg:order-1 lg:mt-0 lg:h-full lg:min-h-0 lg:overflow-y-auto lg:overscroll-contain lg:rounded-none lg:bg-transparent lg:pt-0 lg:pb-10">
          <div aria-hidden="true" className="h-12 max-lg:hidden" />
          <p aria-hidden={!locationLine} className="ch-caps truncate px-5 pb-2 text-xs text-accent md:px-8 lg:px-0">{locationLine ?? '\u00a0'}</p>
          {/* Scrolls away with the list (user decision 2026-12-25). */}
          <div className="flex items-center justify-between gap-4 px-5 md:px-8 lg:px-0">
            <h1 className="min-w-0 font-display text-4xl ch-head leading-tight tracking-tight md:text-5xl">{t('discover.title')}</h1>
            <BarButton icon="sliders" label={t('club.filters')} badge={filtered} onClick={() => setFiltering(true)} />
          </div>
          <p className="px-5 pt-1 pb-6 text-sm text-fg-muted md:px-8 lg:px-0">{query.data ? countLine(items.length, 'discover.resultsOne', 'discover.results') : '\u00a0'}</p>

          <div ref={cards} className="relative grid grid-cols-2 gap-x-4 gap-y-8 px-5 md:grid-cols-3 md:gap-x-5 md:px-8 lg:grid-cols-2 lg:px-0 xl:grid-cols-3">
            {query.isPending ? [0, 1, 2, 3].map((i) => <Skeleton key={i} className="aspect-video rounded-lg" />) : null}
            {query.isError ? <Banner className="col-span-full">{errorMessage(query.error)}</Banner> : null}
            {items.map(({ inv, km }) => {
              const left = inv.slots.reduce((n, x) => n + x.remaining, 0);
              return (
                <InvitationCard
                  key={inv.id}
                  inv={inv}
                  fresh
                  footer={
                    <>
                      {inv.slots.length ? <span>{left > 0 ? t('discover.spotsLeft', { count: left }) : t('discover.full')}</span> : null}
                      {km !== null ? <span className="text-fg">{t('discover.distance', { km: km < 10 ? km.toFixed(1) : Math.round(km) })}</span> : null}
                      {inv.brand.badge ? <span className="text-accent">{inv.brand.badge.label}</span> : null}
                    </>
                  }
                  onOpen={() => onOpen(inv.code)}
                />
              );
            })}
          </div>
          {query.isSuccess && items.length === 0 ? (
            <EmptyState icon="compass" title={t(trip ? 'discover.noTripTitle' : 'discover.emptyTitle')} body={trip ? t('discover.noTripBody', { city: trip.city }) : t('discover.emptyBody')} />
          ) : null}
        </div>
      </div>

      <Sheet
        open={filtering}
        onOpenChange={setFiltering}
        title={t('club.filters')}
        closeLabel={t('common.close')}
        footer={
          <div className="grid grid-cols-2 gap-3">
            <Button variant="secondary" onClick={clear} disabled={!filtered}>
              {t('club.clear')}
            </Button>
            <Button onClick={() => setFiltering(false)}>{t('club.done')}</Button>
          </div>
        }
      >
        <div className="flex flex-col gap-6">
          <Filter label={t('discover.whereLabel')}>
            <div role="group" aria-label={t('discover.whereLabel')} className="tap flex flex-wrap gap-2">
              <Choice on={trip === null} onClick={() => setTripId(null)}>
                {t('discover.nearMe')}
              </Choice>
              {trips?.data.map((x) => (
                <Choice key={x.id} on={tripId === x.id} onClick={() => setTripId(x.id)}>
                  {`${x.city}, ${formatDays(x.starts_on, x.ends_on)}`}
                </Choice>
              ))}
              {trips && trips.data.length < trips.max ? (
                <Button size="sm" variant="quiet" onClick={() => setAdding(true)}>
                  <Icon name="plus" size="sm" />
                  {t('trips.add')}
                </Button>
              ) : null}
            </div>
          </Filter>
          <Filter label={t('discover.sortLabel')}>
            <SegmentedControl
              block
              label={t('discover.sortLabel')}
              value={sort}
              onValueChange={setSort}
              options={[
                { value: 'near', label: t('discover.sortNear') },
                { value: 'newest', label: t('discover.sortNewest') },
                { value: 'oldest', label: t('discover.sortOldest') },
              ]}
            />
            {!trip && located === 'home' ? <p className="px-1 text-xs text-fg-muted">{t('discover.locationDenied')}</p> : null}
            {!trip && located === 'none' ? <p className="px-1 text-xs text-fg-muted">{t('discover.locationUnavailable')}</p> : null}
          </Filter>
          <Filter label={t('discover.showLabel')}>
            <SegmentedControl
              block
              label={t('discover.showLabel')}
              value={show}
              onValueChange={setShow}
              options={[
                { value: 'eligible', label: t('discover.showEligible') },
                { value: 'all', label: t('discover.showAll') },
              ]}
            />
          </Filter>
          {niches.length > 0 ? (
            <Filter label={t('discover.nicheLabel')}>
              <div role="group" aria-label={t('discover.nicheLabel')} className="tap flex flex-wrap gap-2">
                {[null, ...niches].map((n) => (
                  <Choice key={n ?? 'all'} on={niche === n} onClick={() => setNiche(n)}>
                    {n ?? t('discover.allNiches')}
                  </Choice>
                ))}
              </div>
            </Filter>
          ) : null}
        </div>
      </Sheet>
      <TripSheet open={adding} onOpenChange={setAdding} onSaved={(x) => setTripId(x.id)} />
    </>
  );
}

/**
 * Below desktop, the map's opacity follows the scroll position 1:1 over its
 * own height: gone by the time the list has covered it, back on the way up.
 * The strip at the top comes in as the list's top reaches it. Written
 * straight to the elements each frame (no re-render, no transition).
 */
function useMapFade(map: React.RefObject<HTMLDivElement | null>, list: React.RefObject<HTMLDivElement | null>, clock: React.RefObject<HTMLDivElement | null>) {
  useEffect(() => {
    const el = map.current;
    const sheet = list.current;
    const strip = clock.current;
    if (!el || !sheet || !strip) return;
    const desktop = window.matchMedia('(min-width: 1024px)');
    let frame = 0;
    const paint = () => {
      frame = 0;
      const fade = desktop.matches ? 0 : Math.min(1, Math.max(0, window.scrollY / (el.offsetHeight || 1)));
      el.style.opacity = String(1 - fade);
      el.style.visibility = fade >= 1 ? 'hidden' : '';
      const under = strip.offsetHeight - sheet.getBoundingClientRect().top;
      strip.style.setProperty('--ch-fade-shown', String(Math.min(1, Math.max(0, under / 16))));
    };
    const onScroll = () => {
      if (!frame) frame = requestAnimationFrame(paint);
    };
    paint();
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    desktop.addEventListener('change', onScroll);
    return () => {
      cancelAnimationFrame(frame);
      window.removeEventListener('scroll', onScroll);
      window.removeEventListener('resize', onScroll);
      desktop.removeEventListener('change', onScroll);
    };
  }, [map, list, clock]);
}

function Filter({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="flex min-w-0 flex-col gap-2">
      <span className="ch-caps text-2xs text-fg-muted">{label}</span>
      {children}
    </div>
  );
}

function Choice({ on, onClick, children }: { on: boolean; onClick: () => void; children: React.ReactNode }) {
  return (
    <button
      type="button"
      aria-pressed={on}
      onClick={onClick}
      className={cx(
        'ch-caps shrink-0 rounded-control px-4 py-2 text-center text-2xs outline-focus ring-1 transition-colors transition-base active:scale-95 focus-visible:outline-2',
        on ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border',
      )}
    >
      {children}
    </button>
  );
}
