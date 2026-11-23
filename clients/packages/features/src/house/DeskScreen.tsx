import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, EmptyState, ListRow, PageHeader, Skeleton, Stat, Statement } from '@collabhub/ui';
import { ActivityList } from '../activity/ActivityList';
import type { ReactNode } from 'react';
import { useAction } from '../bookings/queries';
import { useMe } from '../session';
import { errorMessage } from '../errors';
import { audienceLine, collaborationsLine, formatSlot, platformName, replyLine, spelled, welcomeLine } from '../format';
import { StandingSeal } from '../standing';
import { useDesk } from './queries';

type Collaboration = NonNullable<ReturnType<typeof useDesk>['data']>['requests'][number];

export function creatorLine(c: Collaboration): string {
  const parts = [t('house.followers', { count: c.creator.followers.toLocaleString('en-GB') })];
  if (c.creator.platforms.length) parts.push(t('house.onPlatforms', { platforms: c.creator.platforms.map((x) => platformName(String(x))).join(', ') }));
  return parts.join(' ');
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
        <Avatar name={c.creator.name ?? ''} src={c.creator.image_url ?? undefined} />
        <span className="min-w-0 flex-1">
          <span className="flex items-center gap-2">
            <span className="truncate font-display text-base">{c.creator.name}</span>
            <StandingSeal badge={c.creator.badge} />
          </span>
          <span className="mt-0.5 block truncate text-sm text-fg-muted">{c.offer.title}{c.slot ? ` · ${formatSlot(c.slot.starts_at, c.slot.any_time)}` : ''}</span>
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

const SectionTitle = ({ children, action }: { children: string; action?: ReactNode }) => (
  <div className="flex items-center justify-between gap-4">
    <h2 className="font-display text-2xl ch-head tracking-tight">{children}</h2>
    {action}
  </div>
);

export function DeskScreen({
  onOpenRequest,
  onSeeRequests,
  onScan,
  onSetup,
  onOpenInvitation,
  onActivity,
  onOpenUrl,
}: {
  onOpenRequest: (code: string) => void;
  onSeeRequests: () => void;
  onScan: () => void;
  onSetup: () => void;
  onOpenInvitation?: (code: string) => void;
  onActivity?: () => void;
  onOpenUrl?: (url: string) => void;
}) {
  const desk = useDesk();
  const me = useMe();
  if (desk.isPending) return <div className="p-5"><Skeleton className="h-64 rounded-xl" /></div>;
  if (desk.isError) return <div className="p-5"><Banner>{errorMessage(desk.error)}</Banner></div>;
  const d = desk.data;
  const i = d.insights;
  const stats: [string, number][] = [
    [t('house.statRequests'), d.counts.requests],
    [t('house.statToday'), d.counts.today],
    [t('house.statUpcoming'), d.counts.upcoming],
    [t('house.statApprove'), d.counts.to_approve],
  ];

  return (
    <div className="mx-auto max-w-6xl pb-8">
      <PageHeader title={t('house.deskGreeting', { name: d.business_name })} subtitle={t('house.deskSubtitle')} />
      <div className="flex flex-col gap-12 px-5 md:px-8">
        {me.data && !me.data.profile_complete ? (
          <Banner tone="accent">
            <span className="block font-display">{t('setup.brandTitle')}</span>
            <span className="block">{t('setup.brandBody')}</span>
            <button type="button" onClick={onSetup} className="mt-2 inline-block font-semibold underline outline-focus focus-visible:outline-2">
              {t('setup.brandAction')}
            </button>
          </Banner>
        ) : null}
        <div className="grid grid-cols-2 gap-x-6 gap-y-8 sm:grid-cols-4">
          {stats.map(([label, n]) => (
            <Stat key={label} value={n} label={label} />
          ))}
        </div>

        <section className="flex flex-col gap-3">
          <div className="flex items-center justify-between">
            <h2 className="font-display text-2xl ch-head tracking-tight">{t('house.arrivalsToday')}</h2>
            {d.arrivals.length > 0 ? (
              <Button size="sm" onClick={onScan}>
                {t('house.scan')}
              </Button>
            ) : null}
          </div>
          {d.arrivals.length === 0 ? (
            <p className="text-sm text-fg-muted">{t('house.noArrivals')}</p>
          ) : (
            <Card tone="list" padding="none">
              {d.arrivals.map((c) => (
                <ListRow
                  key={c.id}
                  title={c.creator.name ?? ''}
                  subtitle={`${c.offer.title} · ${c.slot ? formatSlot(c.slot.starts_at, c.slot.any_time) : ''}`}
                  leading={<Avatar name={c.creator.name ?? ''} src={c.creator.image_url ?? undefined} />}
                  onClick={() => onOpenRequest(c.code)}
                />
              ))}
            </Card>
          )}
        </section>

        <section className="flex flex-col gap-3" aria-labelledby="desk-requests">
          <div className="flex items-center justify-between">
            <h2 id="desk-requests" className="font-display text-2xl ch-head tracking-tight">{t('house.requestsWaiting')}</h2>
            <button type="button" onClick={onSeeRequests} className="ch-caps text-xs text-accent outline-focus focus-visible:outline-2">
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

        <div className="grid gap-12 md:grid-cols-2 md:gap-8">
          <section className="flex flex-col gap-3">
            <SectionTitle>{t('house.topInvitation')}</SectionTitle>
            {i.top_invitation ? (
              <button
                type="button"
                disabled={!onOpenInvitation}
                onClick={() => onOpenInvitation?.(i.top_invitation!.code)}
                className="tap group flex flex-col gap-3 rounded-lg text-left outline-focus focus-visible:outline-2"
              >
                {i.top_invitation.cover_url ? (
                  <img src={i.top_invitation.cover_url} alt="" className="aspect-video w-full rounded-lg object-cover ring-1 ring-border" />
                ) : (
                  <span aria-hidden="true" className="block aspect-video w-full rounded-lg bg-surface ring-1 ring-border" />
                )}
                <span>
                  <span className="block font-display text-lg">{i.top_invitation.title}</span>
                  <span className="block text-sm text-accent">
                    {i.top_invitation.requests === 1 ? t('house.topRequestsOne') : t('house.topRequests', { count: spelled(i.top_invitation.requests) })}
                  </span>
                </span>
              </button>
            ) : (
              <p className="text-sm text-fg-muted">{t('house.noTopInvitation')}</p>
            )}
          </section>

          {onOpenUrl ? (
            <section className="flex flex-col gap-3">
              <SectionTitle
                action={
                  onActivity ? (
                    <button type="button" onClick={onActivity} className="ch-caps text-2xs text-accent outline-focus focus-visible:outline-2">
                      {t('activity.seeAll')}
                    </button>
                  ) : undefined
                }
              >
                {t('activity.recent')}
              </SectionTitle>
              <ActivityList limit={5} onOpen={onOpenUrl} />
            </section>
          ) : null}
        </div>
      </div>
    </div>
  );
}
