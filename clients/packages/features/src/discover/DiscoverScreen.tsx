import { t } from '@collabhub/i18n';
import { rewardsLine } from '../rewards';
import { Banner, BarButton, EmptyState, HeaderGlass, MapView, PhotoCard, SegmentedControl, Skeleton, cx, useGlide, type MapPin } from '@collabhub/ui';
import { useEffect, useMemo, useRef, useState } from 'react';
import { errorMessage } from '../errors';
import { distanceKm, nextDay } from '../format';
import { useMe } from '../session';
import { useJoinOptions } from '../join/queries';
import { useInvitations } from './queries';

type Sort = 'near' | 'newest' | 'oldest';
type Show = 'eligible' | 'all';
type Where = { lat: number; lng: number; source: 'device' | 'home' } | null;
type Located = 'asking' | 'device' | 'home' | 'none';

const WEEK = 7 * 86400_000;

/**
 * Discover, as in the original app: a map of every brand location, then
 * Sort (near me / newest / oldest), Show (eligible first and default / all) and
 * the content niche. Phones and tablets keep the map pinned at the top while
 * the list slides up over it, fading the map out as you scroll (and back in
 * on the way up); desktop splits the list and a sticky map side by side.
 */
export function DiscoverScreen({ onOpen }: { onOpen: (code: string) => void }) {
  const me = useMe();
  const [sort, setSort] = useState<Sort>('near');
  const [show, setShow] = useState<Show>('eligible');
  const [niche, setNiche] = useState<string | null>(null);
  const [where, setWhere] = useState<Where>(null);
  const [located, setLocated] = useState<Located>('asking');
  const mapBox = useRef<HTMLDivElement>(null);
  const list = useRef<HTMLDivElement>(null);
  const clock = useRef<HTMLDivElement>(null);
  const own = useRef<HTMLDivElement>(null);
  const mark = useRef<HTMLDivElement>(null);
  const heading = useRef<HTMLHeadingElement>(null);
  useMapFade(mapBox, list, clock);
  useListTitle(heading, mark, own);
  const cards = useRef<HTMLDivElement>(null);
  useGlide(cards);
  const query = useInvitations({});
  const all = useMemo(() => query.data?.data ?? [], [query.data]);
  const home = me.data?.home ?? null;

  const locate = () => {
    const fallback = () => {
      if (home) {
        setWhere({ lat: home.lat, lng: home.lng, source: 'home' });
        setLocated('home');
      } else {
        setWhere(null);
        setLocated('none');
      }
    };
    if (!('geolocation' in navigator)) return fallback();
    navigator.geolocation.getCurrentPosition(
      (p) => {
        setWhere({ lat: p.coords.latitude, lng: p.coords.longitude, source: 'device' });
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
  const locationLine =
    sort === 'oldest'
      ? t('discover.showingEarliest')
      : sort === 'newest' || located === 'none'
        ? t('discover.showingLatest')
        : located === 'device'
          ? t('discover.nearYou')
          : located === 'home' && home
            ? t('discover.nearCity', { city: home.city })
            : null;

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
    <div className="lg:mx-auto lg:-mb-10 lg:flex lg:max-w-6xl lg:h-dvh lg:gap-8 lg:overflow-hidden lg:px-8">
      {/* What the list fades out behind: the clock of an installed app, and its own title. */}
      <div aria-hidden="true" className="pointer-events-none sticky top-0 z-20 h-0 lg:hidden">
        <div ref={clock} className="ch-top-list-glass relative pt-safe">
          <HeaderGlass />
        </div>
      </div>
      {/* Map: pinned on top for phones/tablets (fades as the list covers it); on desktop the page is one screen tall, the map fills its side and only the list scrolls */}
      <div ref={mapBox} className="h-map sticky top-0 z-0 md:top-6 md:mx-8 md:mt-6 md:overflow-hidden md:rounded-xl md:ring-1 md:ring-border lg:relative lg:top-0 lg:order-2 lg:mx-0 lg:my-6 lg:h-auto lg:w-2/5 lg:shrink-0 lg:self-stretch">
        {map}
        <div className="pointer-events-none absolute inset-x-0 top-0 z-400 flex justify-end p-3 pt-safe md:pt-3">
          <div className="pointer-events-auto mt-2">
            <BarButton icon="locate" label={t('discover.locate')} onClick={locate} />
          </div>
        </div>
      </div>

      {/* No layer of its own: the title in it has to stand above the strip at the top. */}
      <div ref={list} className="relative -mt-6 min-h-dvh min-w-0 flex-1 rounded-t-xl bg-bg pt-6 md:mt-6 md:pb-6 lg:order-1 lg:mt-0 lg:h-full lg:min-h-0 lg:overflow-y-auto lg:overscroll-contain lg:rounded-none lg:bg-transparent lg:pt-0 lg:pb-10">
        <div aria-hidden="true" className="pointer-events-none sticky top-0 z-20 h-0 max-lg:hidden">
          <div ref={own} className="ch-top-list-glass relative">
            <HeaderGlass />
          </div>
        </div>
        {/* Not padding: what stays at the top would stop below it. */}
        <div aria-hidden="true" className="h-6 max-lg:hidden" />
        <p aria-hidden={!locationLine} className="ch-caps px-5 pb-2 text-2xs text-accent md:px-8 lg:px-0">{locationLine ?? '\u00a0'}</p>
        <div ref={mark} aria-hidden="true" />
        <h1 ref={heading} className="ch-top-lands ch-top-list px-5 font-display text-4xl ch-head leading-tight tracking-tight md:px-8 md:text-5xl lg:px-0">
          <span className="ch-top-word">{t('discover.title')}</span>
        </h1>
        <div className="flex flex-col gap-4 px-5 pb-6 md:px-8 lg:px-0">
          {query.data ? <p className="pt-1 text-sm text-fg-muted">{t('discover.results', { count: items.length })}</p> : null}
          {/* In every sort: a notice that came and went would move the list. */}
          {located === 'home' ? <Banner tone="accent">{t('discover.locationDenied')}</Banner> : null}
          {located === 'none' ? <Banner tone="accent">{t('discover.locationUnavailable')}</Banner> : null}

          <div className="grid gap-3 md:grid-cols-2 md:gap-4">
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
          </div>

          {niches.length > 0 ? (
            <div role="group" aria-label={t('discover.nicheLabel')} className="tap -mx-5 flex gap-2 overflow-x-auto px-5 pb-1 md:-mx-8 md:px-8 lg:mx-0 lg:flex-wrap lg:px-0">
              {[null, ...niches].map((n) => (
                <button
                  key={n ?? 'all'}
                  type="button"
                  aria-pressed={niche === n}
                  onClick={() => setNiche(n)}
                  className={cx(
                    'ch-caps shrink-0 rounded-control px-4 py-2 text-center text-2xs outline-focus ring-1 transition-colors transition-base active:scale-95 focus-visible:outline-2',
                    niche === n ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border',
                  )}
                >
                  {n ?? t('discover.allNiches')}
                </button>
              ))}
            </div>
          ) : null}
        </div>

        <div ref={cards} className="relative grid grid-cols-2 gap-x-4 gap-y-8 px-5 md:grid-cols-3 md:gap-x-5 md:px-8 lg:grid-cols-2 lg:px-0 xl:grid-cols-3">
          {query.isPending ? [0, 1, 2, 3].map((i) => <Skeleton key={i} className="aspect-video rounded-lg" />) : null}
          {query.isError ? <Banner className="col-span-full">{errorMessage(query.error)}</Banner> : null}
          {items.map(({ inv, km }) => {
            const left = inv.slots.reduce((n, s) => n + s.remaining, 0);
            const fresh = inv.created_at ? Date.now() - new Date(inv.created_at).getTime() < WEEK : false;
            const ineligible = inv.eligibility ? !inv.eligibility.eligible : false;
            return (
              <PhotoCard
                key={inv.id}
                images={inv.images}
                src={inv.cover_url}
                muted={ineligible}
                tag={ineligible ? t('discover.ineligible') : inv.slots.some((s) => s.instant_book && s.remaining > 0) ? t('discover.instantTag') : fresh ? t('discover.newBadge') : undefined}
                tagTone={ineligible ? 'neutral' : 'accent'}
                photoLabel={(n) => t('discover.photoN', { n })}
                title={inv.title}
                meta={
                  <>
                    <span className="text-accent">{rewardsLine(inv.rewards)}</span>
                    {nextDay(inv.slots) ? <span>{nextDay(inv.slots)}</span> : null}
                  </>
                }
                eyebrow={inv.brand.name}
                footer={
                  <>
                    {inv.slots.length ? <span>{left > 0 ? t('discover.spotsLeft', { count: left }) : t('discover.full')}</span> : null}
                    {km !== null ? <span className="text-fg">{t('discover.distance', { km: km < 10 ? km.toFixed(1) : Math.round(km) })}</span> : null}
                    {inv.brand.badge ? <span className="text-accent">{inv.brand.badge.label}</span> : null}
                  </>
                }
                onClick={() => onOpen(inv.code)}
              />
            );
          })}
        </div>
        {query.isSuccess && items.length === 0 ? <EmptyState icon="compass" title={t('discover.emptyTitle')} body={t('discover.emptyBody')} /> : null}
      </div>
    </div>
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
    <div className="flex min-w-0 flex-col gap-1.5">
      <span className="ch-caps px-1 text-2xs text-fg-muted">{label}</span>
      {children}
    </div>
  );
}

/**
 * The title stops at the top of the screen, getting smaller on the last stretch
 * of its way there and bigger again on the way back (user decision 2026-12-24).
 * On desktop, where the list scrolls by itself, its own strip comes in with it.
 */
function useListTitle(title: React.RefObject<HTMLElement | null>, mark: React.RefObject<HTMLElement | null>, strip: React.RefObject<HTMLElement | null>) {
  useEffect(() => {
    const el = title.current;
    const from = mark.current;
    if (!el || !from) return;
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let frame = 0;
    const paint = () => {
      frame = 0;
      const left = from.getBoundingClientRect().top - parseFloat(getComputedStyle(el).top);
      const near = Math.min(1, Math.max(0, 1 - left / 56));
      el.style.setProperty('--ch-p', still ? String(Math.round(near)) : near.toFixed(3));
      strip.current?.style.setProperty('--ch-fade-shown', String(Math.min(1, Math.max(0, 1 - left / 16))));
    };
    const onScroll = () => {
      if (!frame) frame = requestAnimationFrame(paint);
    };
    paint();
    document.addEventListener('scroll', onScroll, { passive: true, capture: true });
    window.addEventListener('resize', onScroll);
    return () => {
      cancelAnimationFrame(frame);
      document.removeEventListener('scroll', onScroll, { capture: true });
      window.removeEventListener('resize', onScroll);
    };
  }, [title, mark, strip]);
}
