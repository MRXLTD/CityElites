import { t } from '@collabhub/i18n';
import { ActionTile, Avatar, Banner, Card, ClubTile, EmptyState, Icon, ListRow, NumberTile, PageHeader, PhotoTile, Statement, TileRow, Tiles, WideTile, cx, SkeletonTiles } from '@collabhub/ui';
import { useMe } from '../session';
import { PushCard } from '../settings/PushCard';
import { HomeActions } from '../shell/HomeActions';
import { errorMessage } from '../errors';
import { folds } from '../folds';
import { audienceLine, collaborationsLine, figure, formatDay, formatTime, replyLine, welcomeLine } from '../format';
import { isTop } from '../standing';
import { useDesk } from './queries';

/**
 * The brand's Home (the Desk until 2026-12-30), a mosaic of tiles like the
 * creator's (user decision 2026-12-26): who comes next, to swipe, Scan, the requests by their faces (each opens
 * its request, where it is answered) and the figures that open their lists.
 */
export function DeskScreen({
  onOpenRequest,
  onSeeRequests,
  onScan,
  onOpenInvitation,
  onClub,
  onProfile,
  onBell,
}: {
  onOpenRequest: (code: string) => void;
  /** A tile, or See all: Requests on that list. */
  onSeeRequests: (scope: 'requests' | 'upcoming' | 'past') => void;
  onScan: () => void;
  onOpenInvitation?: (code: string) => void;
  onClub: () => void;
  onProfile: () => void;
  onBell: () => void;
}) {
  const desk = useDesk();
  const me = useMe();
  if (desk.isPending) return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader scrolls eyebrow={t('house.deskSubtitle')} title={t('house.deskGreeting', { name: me.data?.display_name ?? '' })} actions={<HomeActions onBell={onBell} onProfile={onProfile} />} />
      <div className="px-5 md:px-8"><SkeletonTiles /></div>
    </div>
  );
  if (desk.isError) return <div className="p-5"><Banner>{errorMessage(desk.error)}</Banner></div>;
  const d = desk.data;
  const i = d.insights;
  const today = new Set(d.arrivals.map((c) => c.id));
  // What is on it says today or the day, so the line below needs only the time.
  const arrival = ({ booking: c, photo_url }: (typeof d.coming)[number], size: 'hero' | 'slide') => (
    <PhotoTile
      key={c.id}
      size={size}
      src={photo_url}
      person={c.creator.name ?? ''}
      tag={today.has(c.id) ? t('house.arrivalsToday') : c.slot ? formatDay(c.slot.starts_at, c.slot.any_time) : t('house.nextArrival')}
      title={c.creator.name ?? ''}
      detail={[c.offer.title, c.slot ? (c.slot.any_time ? t('common.anyTime') : formatTime(c.slot.starts_at)) : null].filter(Boolean).join(' · ')}
      onClick={() => onOpenRequest(c.code)}
    />
  );
  const top = i.top_invitations[0];

  return (
    <div className="mx-auto max-w-6xl pb-8">
      <PageHeader scrolls eyebrow={t('house.deskSubtitle')} title={t('house.deskGreeting', { name: d.business_name })} actions={<HomeActions onBell={onBell} onProfile={onProfile} />} />
      <div className="flex flex-col gap-10 px-5 md:px-8">
        {me.data?.brand_waiting ? (
          <Banner tone="accent">
            <span className="block font-display">{t('setup.waitingTitle')}</span>
            <span className="block">{t('setup.waitingBody')}</span>
          </Banner>
        ) : null}
        <PushCard />
        <Tiles>
          {d.coming.length > 1 ? (
            <TileRow label={t('house.coming')} dotLabel={(n) => t('house.comingN', { n })}>
              {d.coming.map((c) => arrival(c, 'slide'))}
            </TileRow>
          ) : d.coming[0] ? (
            arrival(d.coming[0], 'hero')
          ) : top && onOpenInvitation ? (
            <PhotoTile size="hero" src={top.cover_url} tag={t('house.topInvitation')} title={top.title} detail={t('house.noArrivals')} onClick={() => onOpenInvitation(top.code)} />
          ) : (
            <Card padding="none" className="ch-tile-hero">
              <EmptyState icon="calendar" title={t('house.noArrivals')} body="" />
            </Card>
          )}
          <ActionTile icon="scan" label={t('house.scan')} art={folds} onClick={onScan} />
          <NumberTile icon="pin" value={d.counts.today} label={t('house.statToday')} onClick={() => onSeeRequests('upcoming')} />
          <NumberTile icon="calendar" value={d.counts.upcoming} label={t('house.statUpcoming')} onClick={() => onSeeRequests('upcoming')} />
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
          <NumberTile wide icon="camera" value={d.counts.to_approve} label={t('house.statApprove')} onClick={() => onSeeRequests('past')} />
          <NumberTile wide icon="star" value={d.rating ?? t('house.ratingNew')} label={t('house.statRating')} />
          <ClubTile title={t('club.title')} detail={t('house.clubTileDetail')} faces={d.club_faces} onClick={onClub} />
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
