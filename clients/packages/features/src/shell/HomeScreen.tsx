import { t } from '@collabhub/i18n';
import { Avatar, BarButton, Button, Card, EmptyState, Icon, ListRow, PageHeader, PhotoCard, Pill, Skeleton, Stat } from '@collabhub/ui';
import { ActivityList } from '../activity/ActivityList';
import { useNotifications } from '../activity/queries';
import { PinAction } from '../bookings/PinAction';
import { useCollaborations } from '../bookings/queries';
import { rewardsLine } from '../rewards';
import { useInvitations } from '../discover/queries';
import { formatDay, formatSlot } from '../format';
import { useMe } from '../session';

const WEEK = 7 * 86400_000;

/** The creator dashboard: figures, next booking, new this week, recommendations, activity. */
export function HomeScreen({
  onOpenBooking,
  onBrowse,
  onPass,
  onOpenInvitation,
  onBookings,
  onActivity,
  onOpenUrl,
}: {
  onOpenBooking: (code: string) => void;
  onBrowse: () => void;
  onPass: (code: string) => void;
  onOpenInvitation?: (code: string) => void;
  onBookings?: () => void;
  onActivity?: () => void;
  onOpenUrl?: (url: string) => void;
}) {
  const me = useMe();
  const upcoming = useCollaborations('upcoming');
  const requests = useCollaborations('requests');
  const past = useCollaborations('past');
  const invitations = useInvitations({});
  const notes = useNotifications();
  const next = upcoming.data?.data[0];
  const first = (me.data?.name ?? '').split(' ')[0] ?? '';
  const all = invitations.data?.data ?? [];
  const eligible = all.filter((i) => i.eligibility?.eligible);
  const fresh = eligible.filter((i) => i.created_at && Date.now() - new Date(i.created_at).getTime() < WEEK);
  const recommended = (eligible.length ? eligible : all).slice(0, 4);
  const count = (q: { data?: { data: unknown[]; meta?: { total?: number } } }) => q.data?.meta?.total ?? q.data?.data.length ?? '–';

  return (
    <div className="mx-auto max-w-7xl pb-10">
      <PageHeader
        eyebrow={t('home.eyebrow')}
        title={t('home.greeting', { name: first })}
        actions={onActivity ? <BarButton icon="bell" label={t('nav.activity')} onClick={onActivity} badge={(notes.data?.unread ?? 0) > 0} /> : undefined}
      />
      <div className="flex flex-col gap-10 px-4 md:px-8">
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          <Stat size="sm" label={t('home.statUpcoming')} value={count(upcoming)} highlight onClick={onBookings} />
          <Stat size="sm" label={t('home.statRequests')} value={count(requests)} onClick={onBookings} />
          <Stat size="sm" label={t('home.statCompleted')} value={count(past)} onClick={onBookings} />
          <Stat size="sm" label={t('home.statEligible')} value={invitations.data ? eligible.length : '–'} onClick={onBrowse} />
        </div>

        <section className="flex flex-col gap-3">
          <h2 className="font-display text-2xl ch-head tracking-tight">{t('home.nextBooking')}</h2>
          {upcoming.isPending ? <Skeleton className="h-20 rounded-lg" /> : null}
          {next ? (
            <Card tone="list" padding="none">
              <ListRow
                title={next.offer.title}
                subtitle={`${next.brand.name}${next.slot ? ` · ${formatSlot(next.slot.starts_at, next.slot.any_time)}` : ''}`}
                leading={<Avatar name={next.brand.name} src={next.brand.image_url ?? undefined} />}
                trailing={next.available_actions.includes('pass') ? <Pill tone="accent">{t('home.showCard')}</Pill> : <Icon name="chevron" size="sm" className="text-fg-muted" />}
                onClick={() => (next.available_actions.includes('pass') ? onPass(next.code) : onOpenBooking(next.code))}
              />
              {next.available_actions.includes('pass') ? (
                // On the visit day: the PIN beside the card, for when the card won't scan.
                <div className="flex flex-wrap items-center gap-3 border-t border-border px-4 py-3">
                  <p className="min-w-0 flex-1 text-xs text-fg-muted">{t('pass.todayHint')}</p>
                  <PinAction code={next.code} />
                </div>
              ) : null}
            </Card>
          ) : null}
          {upcoming.isSuccess && !next ? (
            <Card padding="none">
              <EmptyState icon="calendar" title={t('home.nothingBooked')} body={t('home.nothingBookedBody')} action={<Button onClick={onBrowse}>{t('home.browse')}</Button>} />
            </Card>
          ) : null}
        </section>

        {fresh.length > 0 ? (
          <button
            type="button"
            onClick={onBrowse}
            className="tap flex items-center gap-4 rounded-xl bg-action-gradient p-5 text-left text-action-fg shadow-glow outline-focus active:scale-98 focus-visible:outline-2"
          >
            <span className="flex size-12 shrink-0 items-center justify-center rounded-round bg-bg text-accent">
              <Icon name="send" />
            </span>
            <span className="min-w-0 flex-1">
              <span className="ch-caps block text-2xs">{t('home.newThisWeek')}</span>
              <span className="mt-1 block font-display text-xl">{fresh.length === 1 ? t('home.newThisWeekOne') : t('home.newThisWeekBody', { count: fresh.length })}</span>
            </span>
            <Icon name="arrowUpRight" />
          </button>
        ) : null}

        {recommended.length > 0 ? (
          <section className="flex flex-col gap-4">
            <div className="flex items-end justify-between gap-4">
              <h2 className="font-display text-2xl ch-head tracking-tight">{t('home.openInvitations')}</h2>
              <button type="button" onClick={onBrowse} className="ch-caps text-2xs text-accent outline-focus focus-visible:outline-2">
                {t('home.seeAll')}
              </button>
            </div>
            <div className="tap -mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-2 md:mx-0 md:grid md:grid-cols-4 md:overflow-visible md:px-0">
              {recommended.map((inv) => (
                <PhotoCard
                  key={inv.id}
                  className="w-64 shrink-0 snap-start md:w-auto"
                  images={inv.images}
                  src={inv.cover_url}
                  muted={inv.eligibility ? !inv.eligibility.eligible : false}
                  tag={inv.eligibility && !inv.eligibility.eligible ? t('discover.ineligible') : undefined}
                  tagTone="neutral"
                  photoLabel={(n) => t('discover.photoN', { n })}
                  title={inv.title}
                  meta={
                    <>
                      <span className="text-accent">{rewardsLine(inv.rewards)}</span>
                      {inv.window_start ? <span>{formatDay(inv.window_start)}</span> : null}
                    </>
                  }
                  eyebrow={inv.brand.name}
                  onClick={() => (onOpenInvitation ? onOpenInvitation(inv.code) : onBrowse())}
                />
              ))}
            </div>
          </section>
        ) : null}

        {onOpenUrl ? (
          <section className="flex flex-col gap-3">
            <div className="flex items-end justify-between gap-4">
              <h2 className="font-display text-2xl ch-head tracking-tight">{t('activity.recent')}</h2>
              {onActivity ? (
                <button type="button" onClick={onActivity} className="ch-caps text-2xs text-accent outline-focus focus-visible:outline-2">
                  {t('activity.seeAll')}
                </button>
              ) : null}
            </div>
            <ActivityList limit={5} onOpen={onOpenUrl} />
          </section>
        ) : null}
      </div>
    </div>
  );
}
