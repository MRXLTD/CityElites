import { t } from '@collabhub/i18n';
import { Avatar, Banner, BarButton, Button, EmptyState, PageHeader, Pill, SegmentedControl, Sheet, Skeleton, TextField, cx } from '@collabhub/ui';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { errorMessage, isPlanLimit } from '../errors';
import { audienceLine, figure, formatDays } from '../format';
import { useGo } from '../links';
import { StandingSeal, isTop } from '../standing';
import { useClub, useHouseOptions, type ClubFilters } from './queries';
import { SaveButton } from './SaveButton';

type Audience = 'any' | '10000' | '50000' | '100000';
type Show = 'everyone' | 'saved' | 'coming';
type Sort = 'status' | 'audience' | 'newest';

function useDebounced<T>(value: T, ms = 350) {
  const [v, setV] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setV(value), ms);
    return () => clearTimeout(id);
  }, [value, ms]);
  return v;
}

function Pills<T extends string | number>({ label, value, options, onChange }: { label: string; value: T | null; options: { value: T | null; label: string }[]; onChange: (v: T | null) => void }) {
  return (
    <div role="group" aria-label={label} className="tap flex flex-wrap gap-2 md:max-lg:-mx-8 md:max-lg:flex-nowrap md:max-lg:overflow-x-auto md:max-lg:px-8 md:max-lg:pb-1">
      {options.map((o) => (
        <button
          key={String(o.value ?? 'all')}
          type="button"
          aria-pressed={value === o.value}
          onClick={() => onChange(o.value)}
          className={cx(
            'ch-caps shrink-0 rounded-control px-4 py-2 text-center text-2xs outline-focus ring-1 transition-colors transition-base active:scale-95 focus-visible:outline-2',
            value === o.value ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border',
          )}
        >
          {o.label}
        </button>
      ))}
    </div>
  );
}

function Labelled({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-2">
      <span className="ch-caps text-2xs text-fg-muted">{label}</span>
      {children}
    </div>
  );
}

/**
 * The Club: the brand meets the members (creators) and opens a profile to
 * invite them. Everyone, those it has saved, or those whose trip leads to a
 * city of its own; search, niche, city, platform and audience; the higher
 * statuses first, or by audience or newest (user decisions 2026-12-25).
 * Phones show the people first: everything but the search sits behind the
 * Filters button, as in the iPhone app (2026-12-23). Figures are in words
 * (standing, "An audience of 129K").
 */
export function ClubScreen({ onOpen }: { onOpen: (username: string) => void }) {
  const options = useHouseOptions();
  const go = useGo();
  const [q, setQ] = useState('');
  const [city, setCity] = useState('');
  const [niche, setNiche] = useState<number | null>(null);
  const [platform, setPlatform] = useState<string | null>(null);
  const [audience, setAudience] = useState<Audience>('any');
  const [sort, setSort] = useState<Sort>('status');
  const [show, setShow] = useState<Show>('everyone');
  const [filtering, setFiltering] = useState(false);
  const dq = useDebounced(q.trim());
  const dcity = useDebounced(city.trim());

  const filters = useMemo<ClubFilters>(
    () => ({
      q: dq || undefined,
      city: dcity || undefined,
      niche: niche ?? undefined,
      platform: (platform ?? undefined) as ClubFilters['platform'],
      min_audience: audience === 'any' ? undefined : Number(audience),
      saved: show === 'saved' || undefined,
      coming: show === 'coming' || undefined,
      sort,
    }),
    [dq, dcity, niche, platform, audience, sort, show],
  );
  const club = useClub(filters);
  const members = club.data?.pages.flatMap((p) => p.data) ?? [];
  const meta = club.data?.pages[0]?.meta;
  const total = meta?.total ?? 0;
  const niches = options.data?.niches ?? [];
  const platforms = (options.data?.platforms ?? []) as string[];

  const narrowed = audience !== 'any' || city.trim() !== '' || platform !== null || niche !== null || dq !== '';
  const filtered = show !== 'everyone' || sort !== 'status' || audience !== 'any' || city.trim() !== '' || platform !== null || niche !== null;
  const clear = () => {
    setShow('everyone');
    setAudience('any');
    setSort('status');
    setCity('');
    setPlatform(null);
    setNiche(null);
  };

  const cityField = <TextField label={t('club.city')} hideLabel icon="pin" type="search" placeholder={t('club.city')} value={city} onChange={(e) => setCity(e.target.value)} />;
  const showing = (
    <Labelled label={t('club.show')}>
      <SegmentedControl<Show>
        block
        label={t('club.show')}
        value={show}
        onValueChange={setShow}
        options={[
          { value: 'everyone', label: t('club.showEveryone') },
          { value: 'saved', label: t('club.showSaved'), count: meta?.saved },
          { value: 'coming', label: t('club.showComing'), count: meta?.coming },
        ]}
      />
    </Labelled>
  );
  const audienceAndOrder = (
    <>
      <Labelled label={t('club.audience')}>
        <SegmentedControl<Audience>
          block
          label={t('club.audience')}
          value={audience}
          onValueChange={setAudience}
          options={[
            { value: 'any', label: t('club.audienceAny') },
            { value: '10000', label: '10K+' },
            { value: '50000', label: '50K+' },
            { value: '100000', label: '100K+' },
          ]}
        />
      </Labelled>
      <Labelled label={t('club.order')}>
        <SegmentedControl<Sort>
          block
          label={t('club.order')}
          value={sort}
          onValueChange={setSort}
          options={[
            { value: 'status', label: t('club.orderStatus') },
            { value: 'audience', label: t('club.orderAudience') },
            { value: 'newest', label: t('club.orderNewest') },
          ]}
        />
      </Labelled>
    </>
  );
  const platformPills = platforms.length ? (
    <Pills<string>
      label={t('club.platform')}
      value={platform}
      onChange={setPlatform}
      options={[{ value: null, label: t('club.allPlatforms') }, ...platforms.map((p) => ({ value: p, label: t(`club.platforms.${p as 'instagram'}`) }))]}
    />
  ) : null;
  const nichePills = niches.length ? (
    <Pills<number> label={t('club.niche')} value={niche} onChange={setNiche} options={[{ value: null, label: t('club.allNiches') }, ...niches.map((n) => ({ value: n.id, label: n.name }))]} />
  ) : null;

  if (isPlanLimit(club.error)) {
    return (
      <div className="mx-auto max-w-6xl pb-12">
        <PageHeader eyebrow={t('club.eyebrow')} title={t('club.title')} />
        <EmptyState icon="lock" title={t('plan.leftOut')} body={errorMessage(club.error)} action={<Button onClick={() => go('/settings/plan')}>{t('plan.see')}</Button>} />
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader
        eyebrow={t('club.eyebrow')}
        title={t('club.title')}
        actions={
          <span className="md:hidden">
            <BarButton icon="sliders" label={t('club.filters')} badge={filtered} onClick={() => setFiltering(true)} />
          </span>
        }
      />
      <div className="flex flex-col gap-5 px-5 md:px-8">
        <div className="grid gap-3 md:grid-cols-2">
          <TextField label={t('club.search')} hideLabel icon="search" type="search" placeholder={t('club.search')} value={q} onChange={(e) => setQ(e.target.value)} />
          <div className="max-md:hidden">{cityField}</div>
        </div>
        <div className="flex flex-col gap-5 max-md:hidden">
          {/* Show has the longest words: it keeps its width, the others share the rest. */}
          <div className="grid gap-4 xl:flex">
            <div className="shrink-0">{showing}</div>
            <div className="grid min-w-0 flex-1 grid-cols-2 gap-4">{audienceAndOrder}</div>
          </div>
          {platformPills}
          {nichePills}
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
            {showing}
            {audienceAndOrder}
            <Labelled label={t('club.city')}>{cityField}</Labelled>
            {platformPills ? <Labelled label={t('club.platform')}>{platformPills}</Labelled> : null}
            {nichePills ? <Labelled label={t('club.niche')}>{nichePills}</Labelled> : null}
          </div>
        </Sheet>

        {club.isSuccess ? <p className="text-sm text-fg-muted">{total === 1 ? t('club.countOne') : t('club.count', { count: figure(total) })}</p> : null}
        {club.isError ? <Banner>{errorMessage(club.error)}</Banner> : null}
        {club.isPending ? (
          <div className="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-3">
            {[0, 1, 2, 3].map((i) => (
              <Skeleton key={i} className="h-44 rounded-lg" />
            ))}
          </div>
        ) : null}
        {club.isSuccess && members.length === 0 ? (
          show === 'saved' && !narrowed ? (
            <EmptyState icon="bookmark" title={t('club.savedNoneTitle')} body={t('club.savedNoneBody')} />
          ) : show === 'coming' && !narrowed ? (
            <EmptyState icon="pin" title={t('club.comingNoneTitle')} body={t('club.comingNoneBody')} />
          ) : (
            <EmptyState icon="users" title={t('club.emptyTitle')} body={t('club.emptyBody')} />
          )
        ) : null}

        {/* A grid at every width: on phones two columns of centred cards (user decision 2026-12-23). */}
        <ul className="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-3">
          {members.map((m) => (
            <li key={m.code} className="relative">
              <span className="absolute top-1 right-1 z-10 flex md:top-2 md:right-2">
                <SaveButton username={m.username} name={m.name} saved={m.saved} />
              </span>
              <button
                type="button"
                onClick={() => onOpen(m.username)}
                className={cx(
                  'tap flex size-full flex-col gap-3 rounded-lg bg-surface p-4 text-left max-md:items-center max-md:text-center md:gap-4 outline-focus transition-colors transition-base hover:bg-surface-raised active:scale-98 focus-visible:outline-2',
                  isTop(m.standing.badge) ? 'ch-elite-card' : 'ring-1 ring-border',
                )}
              >
                <span className="flex items-center gap-3 max-md:w-full max-md:flex-col md:gap-4">
                  <Avatar name={m.name} src={m.image_url ?? undefined} elite={isTop(m.standing.badge)} className="max-md:size-20" />
                  {/* From tablets on the bookmark stands beside the name. */}
                  <span className="min-w-0 max-md:w-full md:flex-1 md:pr-8">
                    <span className="block truncate font-display text-lg leading-tight">{m.name}</span>
                    <span className="block truncate text-sm text-fg-muted">
                      <span className={m.city ? 'max-md:hidden' : ''}>@{m.username}</span>
                      {m.city ? (
                        <>
                          <span className="max-md:hidden"> · </span>
                          {m.city}
                        </>
                      ) : null}
                    </span>
                  </span>
                </span>
                <span className="flex flex-col gap-2 max-md:items-center">
                  <span className="font-display text-sm md:text-base">{audienceLine(m.audience)}</span>
                  {m.trip ? <span className="text-sm text-accent">{t('trips.inCity', { city: m.trip.city, dates: formatDays(m.trip.starts_on, m.trip.ends_on) })}</span> : null}
                  <span className="flex flex-wrap items-center gap-2">
                    <StandingSeal badge={m.standing.badge} status={m.standing.status} />
                    {m.niches.slice(0, 2).map((n) => (
                      <span key={n} className="max-md:hidden">
                        <Pill>{n}</Pill>
                      </span>
                    ))}
                    {/* More niches than shown: +1, +2 (user decision 2026-12-19). */}
                    {m.niches.length > 2 ? (
                      <span className="max-md:hidden">
                        <Pill aria-label={t('club.moreNiches', { count: m.niches.length - 2 })}>+{m.niches.length - 2}</Pill>
                      </span>
                    ) : null}
                  </span>
                  {/* Phones: the main niche and how many more, as on the iPhone (user decision 2026-12-25). */}
                  {m.niches[0] ? (
                    <span className="ch-caps max-w-full truncate text-3xs text-fg-muted md:hidden">
                      {m.niches[0]}
                      {m.niches.length > 1 ? <span aria-label={t('club.moreNiches', { count: m.niches.length - 1 })}>{` · +${m.niches.length - 1}`}</span> : null}
                    </span>
                  ) : null}
                </span>
              </button>
            </li>
          ))}
        </ul>

        {club.hasNextPage ? (
          <div className="flex justify-center">
            <Button variant="secondary" onClick={() => void club.fetchNextPage()} disabled={club.isFetchingNextPage}>
              {t('club.more')}
            </Button>
          </div>
        ) : null}
      </div>
    </div>
  );
}
