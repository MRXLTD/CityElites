import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, EmptyState, PageHeader, Pill, SegmentedControl, Skeleton, TextField, cx } from '@collabhub/ui';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { audienceLine, spelled } from '../format';
import { StandingSeal, isTop } from '../standing';
import { useClub, useHouseOptions, type ClubFilters } from './queries';

type Audience = 'any' | '10000' | '50000' | '100000';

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
    <div role="group" aria-label={label} className="tap -mx-5 flex gap-2 overflow-x-auto px-5 pb-1 md:-mx-8 md:px-8 lg:mx-0 lg:flex-wrap lg:px-0">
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
 * invite them. Search, niche, city, platform and audience; ordered by
 * audience or newest. Figures are in words (standing, "An audience of 129K").
 */
export function ClubScreen({ onOpen }: { onOpen: (username: string) => void }) {
  const options = useHouseOptions();
  const [q, setQ] = useState('');
  const [city, setCity] = useState('');
  const [niche, setNiche] = useState<number | null>(null);
  const [platform, setPlatform] = useState<string | null>(null);
  const [audience, setAudience] = useState<Audience>('any');
  const [sort, setSort] = useState<'audience' | 'newest'>('audience');
  const dq = useDebounced(q.trim());
  const dcity = useDebounced(city.trim());

  const filters = useMemo<ClubFilters>(
    () => ({
      q: dq || undefined,
      city: dcity || undefined,
      niche: niche ?? undefined,
      platform: (platform ?? undefined) as ClubFilters['platform'],
      min_audience: audience === 'any' ? undefined : Number(audience),
      sort,
    }),
    [dq, dcity, niche, platform, audience, sort],
  );
  const club = useClub(filters);
  const members = club.data?.pages.flatMap((p) => p.data) ?? [];
  const total = club.data?.pages[0]?.meta.total ?? 0;
  const niches = options.data?.niches ?? [];
  const platforms = (options.data?.platforms ?? []) as string[];

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader title={t('club.title')} subtitle={t('club.subtitle')} />
      <div className="flex flex-col gap-5 px-5 md:px-8">
        <div className="grid gap-3 md:grid-cols-2">
          <TextField label={t('club.search')} hideLabel icon="search" type="search" placeholder={t('club.search')} value={q} onChange={(e) => setQ(e.target.value)} />
          <TextField label={t('club.city')} hideLabel icon="pin" type="search" placeholder={t('club.city')} value={city} onChange={(e) => setCity(e.target.value)} />
        </div>

        <div className="grid gap-4 md:grid-cols-2">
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
            <SegmentedControl<'audience' | 'newest'>
              block
              label={t('club.order')}
              value={sort}
              onValueChange={setSort}
              options={[
                { value: 'audience', label: t('club.orderAudience') },
                { value: 'newest', label: t('club.orderNewest') },
              ]}
            />
          </Labelled>
        </div>

        {platforms.length ? (
          <Pills<string>
            label={t('club.platform')}
            value={platform}
            onChange={setPlatform}
            options={[{ value: null, label: t('club.allPlatforms') }, ...platforms.map((p) => ({ value: p, label: t(`club.platforms.${p as 'instagram'}`) }))]}
          />
        ) : null}
        {niches.length ? (
          <Pills<number> label={t('club.niche')} value={niche} onChange={setNiche} options={[{ value: null, label: t('club.allNiches') }, ...niches.map((n) => ({ value: n.id, label: n.name }))]} />
        ) : null}

        {club.isSuccess ? <p className="text-sm text-fg-muted">{total === 1 ? t('club.countOne') : t('club.count', { count: spelled(total) })}</p> : null}
        {club.isError ? <Banner>{errorMessage(club.error)}</Banner> : null}
        {club.isPending ? (
          <div className="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-3">
            {[0, 1, 2, 3].map((i) => (
              <Skeleton key={i} className="h-44 rounded-lg" />
            ))}
          </div>
        ) : null}
        {club.isSuccess && members.length === 0 ? <EmptyState icon="users" title={t('club.emptyTitle')} body={t('club.emptyBody')} /> : null}

        {/* A grid at every width: on phones two columns of centred cards (user decision 2026-12-23). */}
        <ul className="grid grid-cols-2 gap-3 md:gap-4 lg:grid-cols-3">
          {members.map((m) => (
            <li key={m.code}>
              <button
                type="button"
                onClick={() => onOpen(m.username)}
                className="tap flex size-full flex-col gap-3 rounded-lg bg-surface p-4 text-left max-md:items-center max-md:text-center md:gap-4 ring-1 ring-border outline-focus transition-colors transition-base hover:bg-surface-raised active:scale-98 focus-visible:outline-2"
              >
                <span className="flex items-center gap-3 max-md:w-full max-md:flex-col md:gap-4">
                  <Avatar name={m.name} src={m.image_url ?? undefined} elite={isTop(m.standing.badge)} className="max-md:size-20" />
                  <span className="min-w-0 max-md:w-full md:flex-1">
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
