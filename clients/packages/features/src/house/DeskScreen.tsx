import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, EmptyState, Icon, ListRow, PageHeader, RowLines, Skeleton, Stat, Statement } from '@collabhub/ui';
import { useAction } from '../bookings/queries';
import { useMe } from '../session';
import { PushCard } from '../settings/PushCard';
import { errorMessage } from '../errors';
import { audienceLine, collaborationsLine, formatSlot, platformName, replyLine, spelled, welcomeLine } from '../format';
import { StandingSeal, isTop } from '../standing';
import { useDesk } from './queries';

type Collaboration = NonNullable<ReturnType<typeof useDesk>['data']>['requests'][number];

function creatorLine(c: Collaboration): string {
  const parts = [audienceLine(c.creator.followers)];
  if (c.creator.platforms.length) parts.push(c.creator.platforms.map((x) => platformName(String(x))).join(', '));
  return parts.join(' · ');
}

function RequestRow({ c, onOpen }: { c: Collaboration; onOpen: (code: string) => void }) {
  const accept = useAction(c.code, 'accept');
  const decline = useAction(c.code, 'decline');
  const cancel = useAction(c.code, 'cancel');
  const failure = accept.error ?? decline.error ?? cancel.error;
  const actions = c.available_actions as string[];
  const busy = accept.isPending || decline.isPending || cancel.isPending;
  return (
    <div className="flex flex-col gap-3 px-4 py-4">
      <button type="button" onClick={() => onOpen(c.code)} className="flex items-center gap-3 text-left outline-focus focus-visible:outline-2">
        <Avatar name={c.creator.name ?? ''} src={c.creator.image_url ?? undefined} elite={isTop(c.creator.badge)} />
        <span className="min-w-0 flex-1">
          <span className="flex items-center gap-2">
            <span className="truncate font-display text-base">{c.creator.name}</span>
            <StandingSeal badge={c.creator.badge} />
          </span>
          <RowLines subtitle={c.offer.title} detail={c.slot ? formatSlot(c.slot.starts_at, c.slot.any_time) : undefined} />
          <span className="mt-1 block text-xs text-fg-muted">{creatorLine(c)}</span>
        </span>
      </button>
      {failure ? <Banner>{errorMessage(failure)}</Banner> : null}
      <div className="flex gap-2 [&>button]:grow [&>button]:justify-center">
        {actions.includes('accept') ? (
          <Button size="sm" onClick={() => accept.mutate()} disabled={busy}>
            {t('bookings.accept')}
          </Button>
        ) : null}
        {actions.includes('decline') ? (
          <Button size="sm" variant="secondary" onClick={() => decline.mutate()} disabled={busy}>
            {t('bookings.decline')}
          </Button>
        ) : null}
        {/* A request the brand sent itself waits for the creator: all it can do is withdraw it. */}
        {actions.includes('cancel') ? (
          <Button size="sm" variant="secondary" onClick={() => cancel.mutate()} disabled={busy}>
            {t('bookings.withdraw')}
          </Button>
        ) : null}
      </div>
    </div>
  );
}

export function DeskScreen({
  onOpenRequest,
  onSeeRequests,
  onScan,
  onSetup,
  onOpenInvitation,
}: {
  onOpenRequest: (code: string) => void;
  /** A tile, or See all: Requests on that list. */
  onSeeRequests: (scope: 'requests' | 'upcoming' | 'past') => void;
  onScan: () => void;
  onSetup: () => void;
  onOpenInvitation?: (code: string) => void;
}) {
  const desk = useDesk();
  const me = useMe();
  if (desk.isPending) return <div className="p-5"><Skeleton className="h-64 rounded-xl" /></div>;
  if (desk.isError) return <div className="p-5"><Banner>{errorMessage(desk.error)}</Banner></div>;
  const d = desk.data;
  const i = d.insights;
  const stats: [string, number, 'requests' | 'upcoming' | 'past'][] = [
    [t('house.statRequests'), d.counts.requests, 'requests'],
    [t('house.statToday'), d.counts.today, 'upcoming'],
    [t('house.statUpcoming'), d.counts.upcoming, 'upcoming'],
    [t('house.statApprove'), d.counts.to_approve, 'past'],
  ];

  return (
    <div className="mx-auto max-w-6xl pb-8">
      {/* Laid out like the creator's Home: four small tiles that open their lists first. */}
      <PageHeader scrolls eyebrow={t('house.deskSubtitle')} title={t('house.deskGreeting', { name: d.business_name })} />
      <div className="flex flex-col gap-10 px-4 md:px-8">
        {me.data && !me.data.profile_complete ? (
          <Banner tone="accent">
            <span className="block font-display">{t('setup.brandTitle')}</span>
            <span className="block">{t('setup.brandBody')}</span>
            <button type="button" onClick={onSetup} className="mt-2 inline-block font-semibold underline outline-focus focus-visible:outline-2">
              {t('setup.brandAction')}
            </button>
          </Banner>
        ) : null}
        <PushCard />
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          {stats.map(([label, n, scope]) => (
            <Stat key={label} size="sm" value={n} label={label} highlight={scope === 'requests'} onClick={() => onSeeRequests(scope)} />
          ))}
        </div>

        <section className="flex flex-col gap-3">
          <h2 className="font-display text-2xl ch-head tracking-tight">{t('house.arrivalsToday')}</h2>
          {d.arrivals.length === 0 ? (
            <p className="text-sm text-fg-muted">{t('house.noArrivals')}</p>
          ) : (
            <Card tone="list" padding="none">
              {d.arrivals.map((c) => (
                <ListRow
                  key={c.id}
                  title={c.creator.name ?? ''}
                  subtitle={c.offer.title}
                  detail={c.slot ? formatSlot(c.slot.starts_at, c.slot.any_time) : undefined}
                  leading={<Avatar name={c.creator.name ?? ''} src={c.creator.image_url ?? undefined} elite={isTop(c.creator.badge)} />}
                  onClick={() => onOpenRequest(c.code)}
                />
              ))}
            </Card>
          )}
          {/* Phones have no floating button for it; the rail and the sidebar always do (user decision 2026-12-25). */}
          <Button size="lg" onClick={onScan} className="md:hidden">
            <Icon name="scan" size="sm" />
            {t('house.scan')}
          </Button>
        </section>

        <section className="flex flex-col gap-3" aria-labelledby="desk-requests">
          <div className="flex items-center justify-between">
            <h2 id="desk-requests" className="font-display text-2xl ch-head tracking-tight">{t('house.requestsWaiting')}</h2>
            <button type="button" onClick={() => onSeeRequests('requests')} className="ch-caps text-xs text-accent outline-focus focus-visible:outline-2">
              {t('house.seeAll')}
            </button>
          </div>
          {d.requests.length === 0 ? (
            <Card padding="none">
              <EmptyState icon="check" title={t('house.allClear')} body="" />
            </Card>
          ) : (
            <Card tone="list" padding="none">
              {d.requests.map((c) => (
                <RequestRow key={c.id} c={c} onOpen={onOpenRequest} />
              ))}
            </Card>
          )}
        </section>

        <div className="grid gap-10 md:grid-cols-2 md:gap-8">
        <section className="flex flex-col gap-4" aria-labelledby="desk-insights">
          <div>
            <h2 id="desk-insights" className="font-display text-2xl ch-head tracking-tight">{t('house.insights')}</h2>
            <p className="mt-1 text-sm text-fg-muted">{i.requests_this_week === 0 ? t('house.insightsWeekNone') : i.requests_this_week === 1 ? t('house.insightsWeekOne') : t('house.insightsWeek', { count: spelled(i.requests_this_week) })}</p>
          </div>
          {/* In words, never rates or percentages (a user decision). */}
          <div className="grid gap-x-8 gap-y-5 sm:grid-cols-2">
            <Statement label={t('standing.audience')} value={audienceLine(i.total_reach)} />
            <Statement label={t('standing.welcome')} value={welcomeLine(i.approval_rate)} />
            <Statement label={t('standing.replies')} value={replyLine(i.response_minutes)} />
            <Statement label={t('standing.collaborations')} value={collaborationsLine(i.completed)} />
          </div>
        </section>

          <section className="flex flex-col gap-3">
            <h2 className="font-display text-2xl ch-head tracking-tight">{t('house.topInvitations')}</h2>
            {i.top_invitations.length > 0 ? (
              <Card tone="list" padding="none">
                {i.top_invitations.map((top) => (
                  <ListRow
                    key={top.code}
                    title={top.title}
                    subtitle={top.requests === 1 ? t('house.topRequestsOne') : t('house.topRequests', { count: spelled(top.requests) })}
                    leading={
                      top.cover_url ? (
                        <img src={top.cover_url} alt="" className="aspect-video h-12 shrink-0 rounded-md object-cover ring-1 ring-border" />
                      ) : (
                        <span aria-hidden="true" className="block aspect-video h-12 shrink-0 rounded-md bg-surface-raised ring-1 ring-border" />
                      )
                    }
                    trailing={onOpenInvitation ? <Icon name="chevron" size="sm" className="text-fg-muted" /> : undefined}
                    onClick={onOpenInvitation ? () => onOpenInvitation(top.code) : undefined}
                  />
                ))}
              </Card>
            ) : (
              <p className="text-sm text-fg-muted">{t('house.noTopInvitations')}</p>
            )}
          </section>
        </div>
      </div>
    </div>
  );
}
