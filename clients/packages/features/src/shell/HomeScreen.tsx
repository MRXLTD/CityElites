import { t } from '@collabhub/i18n';
import { Avatar, Button, Card, CardTile, EmptyState, NumberTile, PageHeader, PhotoTile, Skeleton, Tiles } from '@collabhub/ui';
import { useCollaborations } from '../bookings/queries';
import { useCard } from '../card/queries';
import { InvitationCard } from '../discover/InvitationCard';
import { useInvitations } from '../discover/queries';
import { folds } from '../folds';
import { formatSlot, nextDay } from '../format';
import { useMe } from '../session';
import { PushCard } from '../settings/PushCard';

const WEEK = 7 * 86400_000;

/**
 * The creator's Home, a mosaic of tiles (user decision 2026-12-26): the next
 * booking large, My Card in its finish, the figures that open their lists and
 * two new invitations; the other open ones in a row below.
 */
export function HomeScreen({
  onOpenBooking,
  onBrowse,
  onCard,
  onOpenInvitation,
  onBookings,
  onProfile,
}: {
  onOpenBooking: (code: string) => void;
  onBrowse: () => void;
  onCard: () => void;
  onOpenInvitation: (code: string) => void;
  /** A tile was tapped: open Bookings on that list. */
  onBookings: (scope: 'upcoming' | 'requests' | 'past') => void;
  onProfile: () => void;
}) {
  const me = useMe();
  const card = useCard();
  const upcoming = useCollaborations('upcoming');
  const requests = useCollaborations('requests');
  const past = useCollaborations('past');
  const invitations = useInvitations({});
  const next = upcoming.data?.data[0];
  const first = (me.data?.name ?? '').split(' ')[0] ?? '';
  const isNew = (i: { created_at?: string | null }) => Boolean(i.created_at && Date.now() - new Date(i.created_at).getTime() < WEEK);
  // The one that is booked next has the large tile already.
  const all = (invitations.data?.data ?? []).filter((i) => i.code !== next?.offer.code);
  const eligible = all.filter((i) => i.eligibility?.eligible);
  // This week's first; what does not fit them only when there is nothing else.
  const offered = (eligible.length ? [...eligible.filter(isNew), ...eligible.filter((i) => !isNew(i))] : all).slice(0, 7);
  // With nothing booked an invitation takes the large tile.
  const lead = upcoming.isSuccess && !next ? offered[0] : undefined;
  const others = lead ? offered.slice(1) : offered;
  const count = (q: { data?: { data: unknown[]; meta?: { total?: number } } }) => q.data?.meta?.total ?? q.data?.data.length ?? '–';
  const dates = (inv: (typeof all)[number]) => [inv.brand.name, nextDay(inv.slots)].filter(Boolean).join(' · ');

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader
        scrolls
        eyebrow={t('home.eyebrow')}
        title={t('home.greeting', { name: first })}
        actions={
          <button type="button" aria-label={t('home.yourProfile')} onClick={onProfile} className="tap flex rounded-round outline-focus active:scale-95 focus-visible:outline-2 md:hidden">
            {me.data ? <Avatar name={me.data.display_name} src={me.data.image_url ?? undefined} size="sm" elite={me.data.elite} /> : null}
          </button>
        }
      />
      <div className="flex flex-col gap-10 px-5 md:px-8">
        <PushCard />
        <Tiles>
          {upcoming.isPending || (!next && invitations.isPending) ? <Skeleton className="ch-tile-hero rounded-lg" /> : null}
          {next ? (
            <PhotoTile
              size="hero"
              src={next.offer.cover_url}
              tag={t('home.nextBooking')}
              title={next.offer.title}
              detail={[next.brand.name, next.slot ? formatSlot(next.slot.starts_at, next.slot.any_time) : null].filter(Boolean).join(' · ')}
              action={next.available_actions.includes('pass') ? <Button size="sm" onClick={onCard}>{t('home.showCard')}</Button> : undefined}
              onClick={() => onOpenBooking(next.code)}
            />
          ) : lead ? (
            <PhotoTile size="hero" src={lead.cover_url} tag={isNew(lead) ? t('home.newTag') : t('home.forYou')} title={lead.title} detail={dates(lead)} onClick={() => onOpenInvitation(lead.code)} />
          ) : upcoming.isSuccess && invitations.isSuccess ? (
            <Card padding="none" className="ch-tile-hero">
              <EmptyState icon="calendar" title={t('home.nothingBooked')} body={t('home.nothingBookedBody')} action={<Button onClick={onBrowse}>{t('home.browse')}</Button>} />
            </Card>
          ) : null}
          <CardTile
            finish={me.data?.card_finish ?? card.data?.finish}
            status={card.data?.tier_label}
            elite={card.data?.tier === 'city_elite'}
            title={t('card.nav')}
            number={card.data?.number.replace(/(\d{4})(?=\d)/g, '$1 ')}
            onClick={onCard}
          />
          <NumberTile art={folds} value={invitations.data ? invitations.data.data.filter((i) => i.eligibility?.eligible).length : '–'} label={t('home.statEligible')} onClick={onBrowse} />
          <NumberTile value={count(requests)} label={t('home.statRequests')} onClick={() => onBookings('requests')} />
          {others.slice(0, 2).map((inv) => (
            <PhotoTile key={inv.id} wide={others.length === 1} src={inv.cover_url} tag={isNew(inv) ? t('home.newTag') : t('home.forYou')} title={inv.title} detail={inv.brand.name} onClick={() => onOpenInvitation(inv.code)} />
          ))}
          <NumberTile wide={!others.length} value={count(upcoming)} label={t('home.statUpcoming')} onClick={() => onBookings('upcoming')} />
          <NumberTile wide={!others.length} value={count(past)} label={t('home.statCompleted')} onClick={() => onBookings('past')} />
        </Tiles>

        {others.length > 2 ? (
          <section className="flex flex-col gap-4">
            <div className="flex items-end justify-between gap-4">
              <h2 className="font-display text-2xl ch-head tracking-tight">{t('home.openInvitations')}</h2>
              <button type="button" onClick={onBrowse} className="ch-caps text-2xs text-accent outline-focus focus-visible:outline-2">
                {t('home.seeAll')}
              </button>
            </div>
            <div className="tap -mx-5 flex snap-x snap-mandatory scroll-px-5 gap-4 overflow-x-auto px-5 pb-2 md:mx-0 md:grid md:grid-cols-4 md:overflow-visible md:px-0">
              {others.slice(2, 6).map((inv) => (
                <InvitationCard key={inv.id} inv={inv} className="w-64 shrink-0 snap-start md:w-auto" onOpen={() => onOpenInvitation(inv.code)} />
              ))}
            </div>
          </section>
        ) : null}
      </div>
    </div>
  );
}
