import { t } from '@collabhub/i18n';
import { ActionTile, Avatar, Banner, Card, EmptyState, Icon, ListRow, NumberTile, PageHeader, PhotoTile, Skeleton, Statement, Tiles, WideTile, cx } from '@collabhub/ui';
import { useMe } from '../session';
import { PushCard } from '../settings/PushCard';
import { errorMessage } from '../errors';
import { folds } from '../folds';
import { audienceLine, collaborationsLine, figure, formatSlot, replyLine, welcomeLine } from '../format';
import { isTop } from '../standing';
import { useDesk } from './queries';

/**
 * The brand's Desk, a mosaic of tiles like the creator's Home (user decision
 * 2026-12-26): who comes next, Scan, the requests by their faces (each opens
 * its request, where it is answered) and the figures that open their lists.
 */
export function DeskScreen({
  onOpenRequest,
  onSeeRequests,
  onScan,
  onOpenInvitation,
}: {
  onOpenRequest: (code: string) => void;
  /** A tile, or See all: Requests on that list. */
  onSeeRequests: (scope: 'requests' | 'upcoming' | 'past') => void;
  onScan: () => void;
  onOpenInvitation?: (code: string) => void;
}) {
  const desk = useDesk();
  const me = useMe();
  if (desk.isPending) return <div className="p-5"><Skeleton className="h-64 rounded-xl" /></div>;
  if (desk.isError) return <div className="p-5"><Banner>{errorMessage(desk.error)}</Banner></div>;
  const d = desk.data;
  const i = d.insights;
  const next = d.next;
  const top = i.top_invitations[0];

  return (
    <div className="mx-auto max-w-6xl pb-8">
      <PageHeader scrolls eyebrow={t('house.deskSubtitle')} title={t('house.deskGreeting', { name: d.business_name })} />
      <div className="flex flex-col gap-10 px-5 md:px-8">
        {me.data?.brand_waiting ? (
          <Banner tone="accent">
            <span className="block font-display">{t('setup.waitingTitle')}</span>
            <span className="block">{t('setup.waitingBody')}</span>
          </Banner>
        ) : null}
        <PushCard />
        <Tiles>
          {next ? (
            <PhotoTile
              size="hero"
              src={d.next_photo_url}
              person={next.creator.name ?? ''}
              tag={d.arrivals.some((c) => c.id === next.id) ? t('house.arrivalsToday') : t('house.nextArrival')}
              title={next.creator.name ?? ''}
              detail={[next.offer.title, next.slot ? formatSlot(next.slot.starts_at, next.slot.any_time) : null].filter(Boolean).join(' · ')}
              onClick={() => onOpenRequest(next.code)}
            />
          ) : top && onOpenInvitation ? (
            <PhotoTile size="hero" src={top.cover_url} tag={t('house.topInvitation')} title={top.title} detail={t('house.noArrivals')} onClick={() => onOpenInvitation(top.code)} />
          ) : (
            <Card padding="none" className="ch-tile-hero">
              <EmptyState icon="calendar" title={t('house.noArrivals')} body="" />
            </Card>
          )}
          <ActionTile icon="scan" label={t('house.scan')} art={folds} onClick={onScan} />
          <NumberTile value={d.counts.today} label={t('house.statToday')} onClick={() => onSeeRequests('upcoming')} />
          <NumberTile value={d.counts.upcoming} label={t('house.statUpcoming')} onClick={() => onSeeRequests('upcoming')} />
          <WideTile aria-labelledby="desk-requests">
            <div className="flex items-center justify-between gap-3">
              {/* Quieter when there is nothing to do (user decision 2026-12-26). */}
              <h2 id="desk-requests" className={cx('font-display', d.counts.requests ? 'text-xl' : 'text-base')}>
                {d.counts.requests === 0 ? t('house.allClear') : d.counts.requests === 1 ? t('house.waitingOne') : t('house.waitingMany', { count: figure(d.counts.requests) })}
              </h2>
              <button type="button" onClick={() => onSeeRequests('requests')} className="ch-caps shrink-0 text-2xs text-accent outline-focus focus-visible:outline-2">
                {t('house.seeAll')}
              </button>
            </div>
            {d.requests.length ? (
              <ul className="flex gap-4 overflow-hidden">
                {d.requests.slice(0, 4).map((c) => (
                  <li key={c.id} className="min-w-0">
                    <button type="button" aria-label={`${c.creator.name ?? ''}, ${c.offer.title}`} onClick={() => onOpenRequest(c.code)} className="tap flex w-16 flex-col items-center gap-1.5 rounded-md pt-1 outline-focus active:scale-95 focus-visible:outline-2">
                      <Avatar name={c.creator.name ?? ''} src={c.creator.image_url ?? undefined} elite={isTop(c.creator.badge)} />
                      <span className="max-w-full truncate text-sm">{(c.creator.name ?? '').split(' ')[0]}</span>
                    </button>
                  </li>
                ))}
              </ul>
            ) : null}
          </WideTile>
          <NumberTile value={d.counts.to_approve} label={t('house.statApprove')} onClick={() => onSeeRequests('past')} />
          <NumberTile value={d.rating ?? t('house.ratingNew')} label={t('house.statRating')} />
        </Tiles>

        <div className="grid gap-10 md:grid-cols-2 md:gap-8">
        <section className="flex flex-col gap-4" aria-labelledby="desk-insights">
          <div>
            <h2 id="desk-insights" className="font-display text-2xl ch-head tracking-tight">{t('house.insights')}</h2>
            <p className="mt-1 text-sm text-fg-muted">{i.requests_this_week === 0 ? t('house.insightsWeekNone') : i.requests_this_week === 1 ? t('house.insightsWeekOne') : t('house.insightsWeek', { count: figure(i.requests_this_week) })}</p>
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
                    subtitle={top.requests === 1 ? t('house.topRequestsOne') : t('house.topRequests', { count: figure(top.requests) })}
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
