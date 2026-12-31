import { t } from '@collabhub/i18n';
import { Button, Card, CardTile, EmptyState, Icon, ListRow, NumberTile, PageHeader, PhotoTile, Skeleton, SkeletonTiles, SwipeCards, TileRow, Tiles } from '@collabhub/ui';
import { useCollaborations } from '../bookings/queries';
import { useCard } from '../card/queries';
import { InvitationCard } from '../discover/InvitationCard';
import { mainFacts, tagOf } from '../discover/invitationTag';
import { useInvitations } from '../discover/queries';
import { folds } from '../folds';
import { formatDay, slotLine, slotTime } from '../format';
import { useMe } from '../session';
import { PushCard } from '../settings/PushCard';
import { HomeActions } from './HomeActions';

const WEEK = 7 * 86400_000;

/**
 * The creator's Home, a mosaic of tiles (user decision 2026-12-26): the next
 * booking large (My Card right below it is the way to the card, so no button of its
 * own, 2026-12-30), My Card in its finish and light, the figures that open their
 * lists, and below them "Fresh, for you": the newest invitations as small cards
 * (user decisions 2026-12-30).
 */
export function HomeScreen({
  onOpenBooking,
  onBrowse,
  onCard,
  onOpenInvitation,
  onBookings,
  onProfile,
  onBell,
  onAccount,
}: {
  onOpenBooking: (code: string) => void;
  onBrowse: () => void;
  onCard: () => void;
  onOpenInvitation: (code: string) => void;
  /** A tile was tapped: open Bookings on that list. */
  onBookings: (scope: 'upcoming' | 'requests' | 'completed') => void;
  onProfile: () => void;
  onBell: () => void;
  /** Your profile, at the block a notice is about. */
  onAccount: (block: string) => void;
}) {
  const me = useMe();
  const card = useCard();
  const now = useCollaborations('now');
  const upcoming = useCollaborations('upcoming');
  const requests = useCollaborations('requests');
  // Never the cancelled or declined ones (user decision 2026-12-31).
  const completed = useCollaborations('past', 'completed');
  const invitations = useInvitations({});
  // The next ones, to swipe, as a brand's arrivals (user decision 2026-12-30).
  // What is happening right now stands before them.
  const happening = (now.data?.data ?? []).filter((c) => c.stage === 'happening');
  const coming = [...happening, ...(upcoming.data?.data ?? [])].slice(0, 5);
  const next = coming[0];
  const first = (me.data?.name ?? '').split(' ')[0] ?? '';
  const isNew = (i: { created_at?: string | null }) => Boolean(i.created_at && Date.now() - new Date(i.created_at).getTime() < WEEK);
  // What is booked next has the large tiles already.
  const all = (invitations.data?.data ?? []).filter((i) => !coming.some((c) => c.offer.code === i.code));
  const eligible = all.filter((i) => i.eligibility?.eligible);
  // This week's first; what does not fit them only when there is nothing else.
  const offered = (eligible.length ? [...eligible.filter(isNew), ...eligible.filter((i) => !isNew(i))] : all).slice(0, 5);
  // With nothing booked an invitation takes the large tile.
  const lead = upcoming.isSuccess && !next ? offered[0] : undefined;
  const others = lead ? offered.slice(1) : offered;
  const open = invitations.data ? invitations.data.data.filter((i) => i.eligibility?.eligible).length : '–';
  const count = (q: { data?: { data: unknown[]; meta?: { total?: number } } }) => q.data?.meta?.total ?? q.data?.data.length ?? '–';

  const booking = (c: (typeof coming)[number], size: 'hero' | 'slide', first: boolean) => (
    <PhotoTile
      key={c.id}
      size={size}
      src={c.offer.cover_url}
      tag={c.stage === 'happening' ? t('bookings.stages.happening') : first ? t('home.nextBooking') : c.slot ? formatDay(c.slot.starts_at, c.slot.any_time) : t('home.nextBooking')}
      eyebrow={c.brand.name ?? undefined}
      title={c.offer.title}
      facts={c.slot ? [first && c.stage !== 'happening' ? { icon: 'calendar', text: slotLine(c.slot) } : { icon: 'time', text: slotTime(c.slot) }] : []}
      onClick={() => onOpenBooking(c.code)}
    />
  );

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader
        scrolls
        eyebrow={t('home.eyebrow')}
        title={t('home.greeting', { name: first })}
        actions={<HomeActions onBell={onBell} onProfile={onProfile} />}
      />
      <div className="flex flex-col gap-10 px-5 md:px-8">
        <PushCard />
        {/* Until it is filled in: brands look for the languages of the content (user decision 2026-12-30). */}
        {me.data?.languages_missing ? (
          <Card tone="list" padding="none">
            <ListRow whole title={t('home.languages')} subtitle={t('home.languagesBody')} leading={<Icon name="globe" className="text-accent" />} trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />} onClick={() => onAccount('languages')} />
          </Card>
        ) : null}
        {upcoming.isPending ? <SkeletonTiles /> : (
        <Tiles>
          {!next && invitations.isPending ? <Skeleton className="ch-tile-hero rounded-lg" /> : null}
          {coming.length > 1 ? (
            <TileRow label={t('home.coming')} dotLabel={(n) => t('home.comingN', { n })}>
              {coming.map((c, i) => booking(c, 'slide', i === 0))}
            </TileRow>
          ) : next ? (
            booking(next, 'hero', true)
          ) : lead ? (
            <PhotoTile size="hero" src={lead.images[0] ?? lead.cover_url} {...tagOf(lead)} eyebrow={lead.brand.name ?? undefined} title={lead.title} facts={mainFacts(lead).slice(0, 1)} onClick={() => onOpenInvitation(lead.code)} />
          ) : upcoming.isSuccess && invitations.isSuccess ? (
            <Card padding="none" className="ch-tile-hero">
              <EmptyState icon="calendar" title={t('home.nothingBooked')} body={t('home.nothingBookedBody')} action={<Button onClick={onBrowse}>{t('home.browse')}</Button>} />
            </Card>
          ) : null}
          <CardTile
            finish={me.data?.card_finish ?? card.data?.finish}
            shimmer={me.data?.card_shimmer}
            seed={me.data?.username ?? ''}
            status={card.data?.tier_label}
            elite={card.data?.tier === 'city_elite'}
            title={t('card.nav')}
            number={card.data?.number.replace(/(\d{4})(?=\d)/g, '$1 ')}
            onClick={onCard}
          />
          <NumberTile art={folds} value={open} label={t('home.statEligible', { count: open })} onClick={onBrowse} />
          <NumberTile icon="send" value={count(requests)} label={t('home.statRequests', { count: count(requests) })} onClick={() => onBookings('requests')} />
          <NumberTile wide icon="calendar" value={count(upcoming)} label={t('home.statUpcoming', { count: count(upcoming) })} onClick={() => onBookings('upcoming')} />
          <NumberTile wide icon="check" value={count(completed)} label={t('home.statCompleted', { count: count(completed) })} onClick={() => onBookings('completed')} />
        </Tiles>
        )}

        {others.length ? (
          <section className="flex flex-col gap-4">
            <div className="flex items-end justify-between gap-4">
              <h2 className="font-display text-2xl ch-head tracking-tight">{t('home.fresh')}</h2>
              <button type="button" onClick={onBrowse} className="ch-caps text-2xs text-accent outline-focus focus-visible:outline-2">
                {t('home.seeAll')}
              </button>
            </div>
            <SwipeCards>
              {others.slice(0, 4).map((inv) => (
                <li key={inv.id} className="min-w-0 snap-start"><InvitationCard shape="swipe" inv={inv} onOpen={() => onOpenInvitation(inv.code)} /></li>
              ))}
            </SwipeCards>
          </section>
        ) : null}
      </div>
    </div>
  );
}
