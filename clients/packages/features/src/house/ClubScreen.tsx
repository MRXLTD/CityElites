import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, EmptyState, Icon, PageHeader, PortraitCard, SegmentedControl, Sheet, Skeleton, TextField, cx } from '@collabhub/ui';
import { useEffect, useMemo, useState, type ReactNode } from 'react';
import { errorMessage, isPlanLimit } from '../errors';
import { audienceLine, figure, shortCount } from '../format';
import { useGo } from '../links';
import { UpgradeCard, useUpgrade } from '../plans/UpgradeCard';
import { isTop } from '../standing';
import { useClub, useHouseOptions, type ClubFilters, type ClubMember } from './queries';
import { SaveButton } from './SaveButton';

type Audience = 'any' | '10000' | '50000' | '100000';
type Show = 'everyone' | 'saved';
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
    <div role="group" aria-label={label} className="tap flex flex-wrap gap-2">
      {options.map((o) => (
        <button
          key={String(o.value ?? 'all')}
          type="button"
          aria-pressed={value === o.value}
          onClick={() => onChange(o.value)}
          className="ch-chip ch-caps shrink-0 rounded-control px-4 py-2 text-center text-2xs outline-focus transition-colors transition-base active:scale-95 focus-visible:outline-2"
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

/** A creator as a photo: name, home city and audience, the heart in its corner. */
function Portrait({ m, feature, onOpen }: { m: ClubMember; feature?: boolean; onOpen: (username: string) => void }) {
  return (
    <PortraitCard
      name={m.name}
      src={feature ? m.photo_url : m.image_url}
      status={m.standing.badge?.label ?? t('tier.member')}
      elite={isTop(m.standing.badge)}
      size={feature ? 'feature' : 'grid'}
      detail={
        <>
          {m.city ? `${m.city} · ` : null}
          <span aria-hidden="true">{shortCount(m.audience)}</span>
          <span className="sr-only">{audienceLine(m.audience)}</span>
        </>
      }
      corner={<SaveButton username={m.username} name={m.name} saved={m.saved} size="photo" />}
      onClick={() => onOpen(m.username)}
    />
  );
}

function Heading({ id, title, count, crown }: { id: string; title: string; count: number; crown?: boolean }) {
  return (
    <div className="flex items-center gap-2">
      {crown ? <Icon name="logo" className="text-brand" /> : null}
      <h2 id={id} className="font-display text-xl">{title}</h2>
      <span className="text-sm text-fg-muted">{figure(count)}</span>
    </div>
  );
}

/**
 * The Club: the brand meets the members (creators) and opens a profile to
 * invite them. Everyone, or those it has saved; search, niche, city, platform and audience; the higher
 * statuses first, or by audience or newest (user decisions 2026-12-25).
 * Phones show the people first: everything but the search sits behind the
 * Filters button, as in the iPhone app (2026-12-23). Wider screens show all but
 * platforms and niches, which More filters opens (2026-12-26). Figures are in words
 * (standing, "129K"). City Elites stand in a row of their own above everybody
 * else, all of them as large photos (2026-12-26).
 */
/** `onBack`: on phones, where it is opened from Home (user decision 2026-12-30). */
export function ClubScreen({ onOpen, onBack }: { onOpen: (username: string) => void; onBack?: () => void }) {
  const options = useHouseOptions();
  const go = useGo();
  const upgrade = useUpgrade('club');
  const [q, setQ] = useState('');
  const [city, setCity] = useState('');
  const [niche, setNiche] = useState<number | null>(null);
  const [platform, setPlatform] = useState<string | null>(null);
  const [audience, setAudience] = useState<Audience>('any');
  const [sort, setSort] = useState<Sort>('status');
  const [show, setShow] = useState<Show>('everyone');
  const [filtering, setFiltering] = useState(false);
  const [more, setMore] = useState(false);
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
      sort,
      shelf: true,
    }),
    [dq, dcity, niche, platform, audience, sort, show],
  );
  const club = useClub(filters);
  const members = club.data?.pages.flatMap((p) => p.data) ?? [];
  const elites = club.data?.pages[0]?.elites ?? [];
  const meta = club.data?.pages[0]?.meta;
  const total = meta?.total ?? 0;
  const niches = options.data?.niches ?? [];
  const platforms = (options.data?.platforms ?? []) as string[];

  const narrowed = audience !== 'any' || city.trim() !== '' || platform !== null || niche !== null || dq !== '';
  const filtered = show !== 'everyone' || sort !== 'status' || audience !== 'any' || city.trim() !== '' || platform !== null || niche !== null;
  /** Chosen behind More filters: the button counts them, so that nothing narrows the list unseen. */
  const hidden = Number(platform !== null) + Number(niche !== null);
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
        <PageHeader eyebrow={t('club.eyebrow')} title={t('club.title')} onBack={onBack} backLabel={t('common.back')} />
        <div className="px-5 md:px-8">
          {upgrade ? <UpgradeCard feature="club" shape="page" /> : <EmptyState icon="lock" title={t('plan.leftOut')} body={errorMessage(club.error)} action={<Button onClick={() => go('/settings/plan')}>{t('plan.see')}</Button>} />}
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader
        eyebrow={t('club.eyebrow')}
        title={t('club.title')}
        onBack={onBack}
        backLabel={t('common.back')}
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
          {/* Show has the longest words: it keeps its width, the others share the rest (a row of their own below xl). */}
          <div className="flex flex-wrap items-end justify-between gap-4 xl:flex-nowrap">
            <div className="shrink-0">{showing}</div>
            <div className="grid min-w-0 basis-full grid-cols-2 gap-4 max-xl:order-last xl:flex-1">{audienceAndOrder}</div>
            {platformPills || nichePills ? (
              <Button variant="secondary" size="sm" className="h-8 shrink-0" aria-expanded={more} aria-controls="club-more" onClick={() => setMore(!more)}>
                {t('club.moreFilters')}
                {hidden ? <span className="-my-1 flex size-5 items-center justify-center rounded-round bg-action-gradient leading-none tracking-normal text-action-fg">{hidden}</span> : null}
                <Icon name="chevron" size="sm" className={cx('text-accent transition-transform transition-base', more ? '-rotate-90' : 'rotate-90')} />
              </Button>
            ) : null}
          </div>
          <div id="club-more" hidden={!more} className={cx('flex-col gap-4', more ? 'flex' : 'hidden')}>
            {platformPills ? <Labelled label={t('club.platform')}>{platformPills}</Labelled> : null}
            {nichePills ? <Labelled label={t('club.niche')}>{nichePills}</Labelled> : null}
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
            {showing}
            {audienceAndOrder}
            <Labelled label={t('club.city')}>{cityField}</Labelled>
            {platformPills ? <Labelled label={t('club.platform')}>{platformPills}</Labelled> : null}
            {nichePills ? <Labelled label={t('club.niche')}>{nichePills}</Labelled> : null}
          </div>
        </Sheet>

        {club.isError ? <Banner>{errorMessage(club.error)}</Banner> : null}
        {club.isPending ? (
          <div className="grid grid-cols-2 gap-3 md:grid-cols-3 md:gap-4 lg:grid-cols-4">
            {[0, 1, 2, 3, 4, 5, 6, 7].map((i) => (
              <Skeleton key={i} className="ch-portrait rounded-lg" />
            ))}
          </div>
        ) : null}
        {club.isSuccess && members.length === 0 && elites.length === 0 ? (
          show === 'saved' && !narrowed ? (
            <EmptyState icon="heart" title={t('club.savedNoneTitle')} body={t('club.savedNoneBody')} />
          ) : (
            <EmptyState icon="users" title={t('club.emptyTitle')} body={t('club.emptyBody')} />
          )
        ) : null}

        {/* City Elites in a row of their own, larger, before everybody else (user decision 2026-12-26). */}
        {elites.length ? (
          <section aria-labelledby="club-elites" className="flex flex-col gap-3">
            <Heading id="club-elites" title={t('club.elites')} count={elites.length} crown />
            <ul className="ch-elite-row tap -mx-5 flex snap-x scroll-px-5 gap-3 overflow-x-auto px-5 pb-1 md:-mx-8 md:scroll-px-8 md:gap-4 md:px-8 lg:mx-0 lg:scroll-px-0 lg:px-0">
              {elites.map((m) => (
                <li key={m.code}>
                  <Portrait m={m} feature onOpen={onOpen} />
                </li>
              ))}
            </ul>
          </section>
        ) : null}
        {/* A grid at every width, never a list (user decision 2026-12-23). */}
        {members.length ? (
          <section aria-labelledby="club-members" className="flex flex-col gap-3">
            <Heading id="club-members" title={t('club.members')} count={total} />
            <ul className="grid grid-cols-2 gap-3 md:grid-cols-3 md:gap-4 lg:grid-cols-4">
              {members.map((m) => (
                <li key={m.code}>
                  <Portrait m={m} onOpen={onOpen} />
                </li>
              ))}
            </ul>
          </section>
        ) : null}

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
