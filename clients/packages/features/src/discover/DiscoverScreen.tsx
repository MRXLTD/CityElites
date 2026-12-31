import { t } from '@collabhub/i18n';
import { Banner, BarButton, ClockGlass, ChipSelect, EmptyState, FilterChips, FoldChips, MapView, PortraitCard, SkeletonCard, useGlide, ViewSwitch, cx, type MapPin } from '@collabhub/ui';
import { useEffect, useMemo, useRef, useState } from 'react';
import { errorMessage } from '../errors';
import { distanceKm } from '../format';
import { useMe } from '../session';
import { useJoinOptions } from '../join/queries';
import { InvitationCard } from './InvitationCard';
import { SaveButton } from '../house/SaveButton';
import { useSavePreferences } from '../settings/queries';
import { useInvitations, useSavedBrands } from './queries';

type Sort = 'near' | 'latest' | 'earliest';

type View = 'grid' | 'list';
type Show = 'eligible' | 'all' | 'saved' | 'remote';
type Where = { lat: number; lng: number; source: 'device' | 'home' } | null;
type Located = 'asking' | 'device' | 'home' | 'none';

/**
 * Discover, as in the original app: a map of every brand location, then
 * two rows of pills: the order (near you / latest / earliest, by when it was published) and what to show (for
 * me first and by default / all / those of the brands one has saved, with the brands above); then the niches, one's own under For you, every one under All. Phones and tablets keep the map pinned at the top while
 * the list slides up over it, fading the map out as you scroll (and back in
 * on the way up); desktop splits the list and a sticky map side by side.
 */
export function DiscoverScreen({ onOpen, onBrand }: { onOpen: (code: string) => void; onBrand: (username: string) => void }) {
  const me = useMe();
  const saved = useSavedBrands();
  const [sort, setSort] = useState<Sort>('near');
  const [show, setShow] = useState<Show>('eligible');
  const [niche, setNiche] = useState<string | null>(null);
  // Large cards or two small ones in a row: seen at once, kept with the account (user decision 2026-12-30).
  const [picked, setPicked] = useState<View | null>(null);
  const view: View = picked ?? (me.data?.discover_view === 'grid' ? 'grid' : 'list');
  const grid = view === 'grid';
  const keep = useSavePreferences();
  const pickView = (v: View) => {
    setPicked(v);
    keep.mutate({ discover_view: v });
  };
  const [where, setWhere] = useState<Where>(null);
  const [located, setLocated] = useState<Located>('asking');
  /** The button was tapped: the map goes to where they are. */
  const [focus, setFocus] = useState<{ lat: number; lng: number } | null>(null);
  const mapBox = useRef<HTMLDivElement>(null);
  const list = useRef<HTMLDivElement>(null);
  const clock = useRef<HTMLDivElement>(null);
  useMapFade(mapBox, list, clock);
  // Phones and tablets: the page drawn down opens the map nearly over the whole screen (user decision 2026-12-30).
  const [opened, setOpened] = useState(false);
  useDrawMap(mapBox, list, opened, setOpened);
  const cards = useRef<HTMLDivElement>(null);
  useGlide(cards);
  const query = useInvitations({});
  const all = useMemo(() => query.data?.data ?? [], [query.data]);
  const home = me.data?.home ?? null;

  const locate = (asked = false) => {
    const show = (at: { lat: number; lng: number }) => (asked ? setFocus({ ...at }) : undefined);
    const fallback = () => {
      if (home) {
        setWhere({ lat: home.lat, lng: home.lng, source: 'home' });
        show(home);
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
        show({ lat: p.coords.latitude, lng: p.coords.longitude });
      },
      fallback,
      { timeout: 8000, maximumAge: asked ? 0 : 300_000 },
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
    // One's own stay where they are, the others come after them (user decision 2026-12-30).
    const own = ((me.data?.niches ?? []) as unknown[]).map(String);
    const every = options.data?.niches.map((n) => n.name) ?? [...new Set(all.flatMap((i) => i.niches ?? []))].sort();
    return [...own.filter((n) => every.includes(n)), ...every.filter((n) => !own.includes(n))];
  }, [show, me.data?.niches, options.data, all]);
  const nicheOptions = useMemo(() => [{ value: '', label: t('discover.allNiches') }, ...niches.map((n) => ({ value: n, label: n }))], [niches]);
  useEffect(() => {
    if (niche && !niches.includes(niche)) setNiche(null);
  }, [niche, niches]);

  const items = useMemo(() => {
    const withDistance = all.map((inv) => ({
      inv,
      km: where && inv.locations.length ? Math.min(...inv.locations.map((l) => Math.max(0, distanceKm(where, { lat: l.lat, lng: l.lng }) - (inv.remote ? (l.radius_km ?? 0) : 0)))) : null,
    }));
    const shown = withDistance.filter(({ inv }) => {
      if (niche && !(inv.niches ?? []).includes(niche)) return false;
      if (show === 'eligible') return inv.eligibility?.eligible ?? true;
      if (show === 'remote') return inv.remote;
      if (show === 'saved') return !!saved.data?.some((b) => b.username === inv.brand.username);
      return true;
    });
    const time = (s?: string) => (s ? new Date(s).getTime() : 0);
    if (sort === 'near' && where) shown.sort((a, b) => (a.km ?? Infinity) - (b.km ?? Infinity));
    else if (sort === 'earliest') shown.sort((a, b) => time(a.inv.created_at) - time(b.inv.created_at));
    else shown.sort((a, b) => time(b.inv.created_at) - time(a.inv.created_at));
    return shown;
  }, [all, where, niche, show, sort, saved.data]);

  const pins: MapPin[] = useMemo(
    () => items.flatMap(({ inv }) => inv.remote ? [] : inv.locations.map((l) => ({ id: inv.id, lat: l.lat, lng: l.lng, label: `${inv.title}, ${inv.brand.name}`, muted: inv.eligibility ? !inv.eligibility.eligible : false }))),
    [items],
  );

  // One caption for every sort, so the list never jumps (user decisions 2026-12-19
  // and 2026-12-24). Nothing to say while the device is still being located: its
  // line is kept all the same.
  const locationLine =
    sort === 'earliest'
      ? t('discover.showingEarliest')
      : sort === 'latest' || located === 'none'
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
      focus={focus}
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
        <div ref={mapBox} className={cx(opened ? 'max-lg:h-map-open' : 'max-lg:h-map', 'ch-map-grows sticky top-0 z-0 md:top-6 md:mx-8 md:mt-6 md:overflow-hidden md:rounded-xl md:ring-1 md:ring-border lg:relative lg:top-0 lg:order-2 lg:mx-0 lg:mt-12 lg:mb-6 lg:h-auto lg:w-2/5 lg:shrink-0 lg:self-stretch')}>
          {map}
          <div className="pointer-events-none absolute inset-x-0 top-0 z-400 flex justify-end p-3 pt-safe md:pt-3">
            <div className="pointer-events-auto mt-2">
              <BarButton icon="locate" label={t('discover.locate')} onClick={() => locate(true)} />
            </div>
          </div>
        </div>

        <div ref={list} className="relative -mt-6 min-h-dvh min-w-0 flex-1 rounded-t-xl bg-bg pt-6 md:mt-6 md:pb-6 lg:order-1 lg:mt-0 lg:h-full lg:min-h-0 lg:overflow-y-auto lg:overscroll-contain lg:rounded-none lg:bg-transparent lg:pt-0 lg:pb-10">
          <div aria-hidden="true" className="h-12 max-lg:hidden" />
          {/* What is drawn down to see more of the map, and up again. */}
          <button type="button" aria-expanded={opened} aria-label={t(opened ? 'discover.mapClose' : 'discover.mapOpen')} onClick={() => setOpened(!opened)} className="tap absolute inset-x-0 top-0 flex h-6 items-center justify-center outline-focus focus-visible:outline-2 lg:hidden">
            <span className="h-1 w-10 rounded-pill bg-border" />
          </button>
          <p aria-hidden={!locationLine} className="ch-caps truncate px-5 pb-2 text-xs text-accent md:px-8 lg:px-0">{locationLine ?? '\u00a0'}</p>
          {/* Scrolls away with the list (user decision 2026-12-25). */}
          <div className="flex items-center justify-between gap-4 px-5 md:px-8 lg:px-0 lg:pr-1">
            <h1 className="font-display text-4xl ch-head leading-tight tracking-tight md:text-5xl">{t('discover.title')}</h1>
            <ViewSwitch
              label={t('discover.viewLabel')}
              value={view}
              onValueChange={pickView}
              options={[
                { value: 'list', label: t('discover.viewList'), icon: 'rows' },
                { value: 'grid', label: t('discover.viewGrid'), icon: 'grid' },
              ]}
            />
          </div>
          <div className="flex flex-col gap-4 px-5 pb-6 pt-4 md:px-8 lg:px-0">
            {/* In every sort: a notice that came and went would move the list. */}
            {located === 'home' ? <Banner tone="neutral">{t('discover.locationDenied')}</Banner> : null}
            {located === 'none' ? <Banner tone="neutral">{t('discover.locationUnavailable')}</Banner> : null}

            {/* Two rows (user decision 2026-12-30): the order and what to show, then the niches. */}
            <div className="flex flex-col gap-3">
              <FilterChips
                wraps
                label={t('discover.showLabel')}
                value={show}
                onValueChange={setShow}
                options={[
                  { value: 'eligible', label: t('discover.showEligible') },
                  { value: 'all', label: t('discover.showAll') },
                  { value: 'saved', label: t('discover.showSaved') },
                  // Only where there are any (user decision 2026-12-30).
                  ...(show === 'remote' || all.some((i) => i.remote) ? [{ value: 'remote' as const, label: t('locations.remote') }] : []),
                ]}
                before={
                  <ChipSelect
                    label={t('discover.sortLabel')}
                    value={sort}
                    onValueChange={setSort}
                    options={[
                      { value: 'near', label: t('discover.sortNear') },
                      { value: 'latest', label: t('discover.sortLatest') },
                      { value: 'earliest', label: t('discover.sortEarliest') },
                    ]}
                  />
                }
              />
              {niches.length > 0 ? (
                <FoldChips label={t('discover.nicheLabel')} moreLabel={t('discover.nichesMore')} lessLabel={t('discover.nichesLess')} value={niche ?? ''} onValueChange={(n) => setNiche(n || null)} options={nicheOptions} />
              ) : null}
            </div>
          </div>

          {show === 'saved' && saved.data?.length ? (
            <section aria-label={t('discover.savedBrands')} className="flex flex-col gap-4 px-5 pb-8 md:px-8 lg:px-0">
              <h2 className="font-display text-xl ch-head">{t('discover.savedBrands')}</h2>
              <ul className="ch-people">
                {saved.data.map((b) => (
                  <li key={b.username}>
                    <PortraitCard name={b.name} src={b.image_url} status={b.status} rated={b.rating !== null} detail={b.city} corner={<SaveButton brand username={b.username} name={b.name} saved size="photo" />} onClick={() => onBrand(b.username)} />
                  </li>
                ))}
              </ul>
              <h2 className="pt-4 font-display text-xl ch-head">{t('discover.savedInvitations')}</h2>
              {query.isSuccess && items.length === 0 ? <p className="text-sm text-fg-muted">{t('discover.savedQuiet')}</p> : null}
            </section>
          ) : null}
          <div ref={cards} className={`relative grid px-5 md:px-8 lg:px-0 ${grid ? 'grid-cols-2 gap-3 md:grid-cols-3 md:gap-4 lg:grid-cols-2 xl:grid-cols-3' : 'gap-4 md:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2'}`}>
            {query.isPending ? [0, 1, 2, 3].map((i) => <SkeletonCard key={i} small={grid} />) : null}
            {query.isError ? <Banner className="col-span-full">{errorMessage(query.error)}</Banner> : null}
            {items.map(({ inv, km }) => <InvitationCard key={inv.id} shape={grid ? 'small' : 'large'} inv={inv} km={km} onOpen={() => onOpen(inv.code)} />)}
          </div>
          {show === 'saved' && saved.isError ? <Banner className="mx-5 md:mx-8 lg:mx-0">{errorMessage(saved.error)}</Banner> : null}
          {show === 'saved' && saved.data?.length === 0 ? <EmptyState icon="heart" title={t('discover.savedNoneTitle')} body={t('discover.savedNoneBody')} /> : null}
          {show !== 'saved' && query.isSuccess && items.length === 0 ? <EmptyState icon="compass" title={t('discover.emptyTitle')} body={t('discover.emptyBody')} /> : null}
        </div>
      </div>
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

/**
 * At the top of the page a finger that draws the list down draws the map open with it;
 * let go, it goes all the way or back. Drawn up (or tapped) it closes again.
 */
function useDrawMap(map: React.RefObject<HTMLDivElement | null>, list: React.RefObject<HTMLDivElement | null>, opened: boolean, setOpened: (open: boolean) => void) {
  useEffect(() => {
    const el = map.current;
    const sheet = list.current;
    if (!el || !sheet) return;
    const desktop = window.matchMedia('(min-width: 1024px)');
    let from: { x: number; y: number; high: number } | null = null;
    let drawing = false;
    // A swipe of its own (user decision 2026-12-31): the page has to have come to rest at its top
    // first, so throwing it back up there never opens or closes the map too.
    let moved = 0;
    const scrolled = () => { moved = performance.now(); };
    const start = (e: TouchEvent) => {
      const at = e.touches[0];
      from = at && e.touches.length === 1 && !desktop.matches && window.scrollY <= 0 && performance.now() - moved > 300 ? { x: at.clientX, y: at.clientY, high: el.offsetHeight } : null;
      drawing = false;
    };
    const move = (e: TouchEvent) => {
      const at = e.touches[0];
      if (!from || !at) return;
      const dy = at.clientY - from.y;
      if (!drawing) {
        const dx = at.clientX - from.x;
        if (Math.abs(dy) < 8 && Math.abs(dx) < 8) return;
        // Sideways it is a row of pills; up from the closed map the page scrolls as always.
        if (Math.abs(dx) > Math.abs(dy) || (opened ? dy > 0 : dy < 0)) return void (from = null);
        drawing = true;
        el.dataset.drawn = '';
      }
      e.preventDefault();
      el.style.height = `${Math.max(120, Math.min(window.innerHeight - 160, from.high + dy))}px`;
    };
    const end = () => {
      if (!drawing || !from) return;
      const drawn = el.offsetHeight - from.high;
      from = null;
      drawing = false;
      delete el.dataset.drawn;
      // From where the finger left it to where it belongs, in one movement.
      void el.offsetHeight;
      el.style.height = '';
      if (opened ? drawn < -80 : drawn > 90) setOpened(!opened);
    };
    window.addEventListener('scroll', scrolled, { passive: true });
    sheet.addEventListener('touchstart', start, { passive: true });
    sheet.addEventListener('touchmove', move, { passive: false });
    sheet.addEventListener('touchend', end);
    sheet.addEventListener('touchcancel', end);
    return () => {
      window.removeEventListener('scroll', scrolled);
      sheet.removeEventListener('touchstart', start);
      sheet.removeEventListener('touchmove', move);
      sheet.removeEventListener('touchend', end);
      sheet.removeEventListener('touchcancel', end);
    };
  }, [map, list, opened, setOpened]);
}
