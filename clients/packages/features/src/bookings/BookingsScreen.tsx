import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, EmptyState, PageHeader, PhotoCard, SegmentedControl, SkeletonCard } from '@collabhub/ui';
import { useState, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { formatSlot, formatTime, statusLabel, statusTone } from '../format';
import { isTop } from '../standing';
import { groupBookings } from './groups';
import { useBookingList, useCollaborationCounts, type Scope } from './queries';

/** The tabs of each side (brands: user decision 2026-12-25). */
const LISTS: Record<'influencer' | 'brand', Scope[]> = {
  influencer: ['upcoming', 'requests', 'delivery', 'past'],
  brand: ['upcoming', 'requests', 'sent', 'past'],
};

export function BookingsScreen({ onOpen, onBrowse, side = 'influencer', actions }: { onOpen: (code: string) => void; onBrowse?: () => void; side?: 'influencer' | 'brand'; actions?: ReactNode }) {
  // Home's tiles open a list: /bookings?scope=requests.
  const asked = new URLSearchParams(window.location.search).get('scope');
  const [scope, setScope] = useState<Scope>(asked && LISTS[side].includes(asked as Scope) ? (asked as Scope) : side === 'brand' ? 'requests' : 'upcoming');
  const query = useBookingList(scope);
  const items = query.data ?? [];
  const groups = groupBookings(items, scope, side === 'brand');
  const counts = useCollaborationCounts().data;
  // A brand's badges count what waits for it: requests, and the content its Past begins with. All four tabs fit a phone.
  const waiting = (s: Scope) => (s === 'sent' || (s === 'upcoming' && side === 'brand') ? undefined : s === 'past' ? (side === 'brand' ? counts?.to_approve : undefined) : counts?.[s]);
  const tab = (s: Scope) => ({ value: s, label: t(`bookings.scopes.${s}`), ...(waiting(s) === undefined ? {} : { count: waiting(s), countLabel: t(s === 'past' ? 'bookings.toApproveCount' : 'bookings.tabCount', { count: waiting(s)! }) }) });

  return (
    <div className="mx-auto max-w-6xl pb-8">
      {/* The title follows the open list (user decision 2026-12-23). */}
      <PageHeader
        eyebrow={t(`bookings.${side === 'brand' ? 'captionsBrand' : 'captions'}.${scope}`)}
        title={t(`bookings.titles.${scope}`)}
        actions={actions}
        tabs={
          <SegmentedControl
            block
            label={t('bookings.title')}
            value={scope}
            onValueChange={setScope}
            options={LISTS[side].map(tab)}
          />
        }
      />
      <div className="px-5 pt-6 md:px-8">
        {query.isPending ? (
          <div className="ch-bookings">
            {[0, 1].map((i) => <SkeletonCard key={i} />)}
          </div>
        ) : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {items.length > 0 ? (
          // The invitation's photo with everything on it, one in a row on phones (user decision 2026-12-30).
          // Under headings by day or by how it ended (user decision 2026-12-30); on wide screens small groups share a row.
          <div className="ch-booking-groups">
            {groups.map((g) => (
              <section key={g.key} aria-label={g.title} data-count={Math.min(g.items.length, 4)} className="ch-booking-group">
                {g.title ? (
                  <div className="ch-booking-head flex items-baseline justify-between gap-3 md:justify-start">
                    <h2 className="font-display text-xl ch-head tracking-tight">{g.title}</h2>
                    {g.note ? <p className="text-sm text-fg-muted">{g.note}</p> : null}
                  </div>
                ) : null}
                {g.items.map((c) => {
                  const brand = c.my_role === 'brand';
                  const other = brand ? c.creator : c.brand;
                  const when = c.slot ? formatSlot(c.slot.starts_at, c.slot.any_time) : undefined;
                  // Under its day a card needs no more than the time.
                  const short = !c.slot ? undefined : scope === 'upcoming' && g.title ? (c.slot.any_time ? t('common.anyTime') : formatTime(c.slot.starts_at)) : when;
                  const words = brand ? [c.creator.name, c.offer.title] : [c.offer.title, c.brand.name];
                  return (
                    <PhotoCard
                      key={c.id}
                      shape="large"
                      src={c.offer.cover_url}
                      tag={statusLabel(c.status)}
                      tagState={statusTone(c.status)}
                      person={<Avatar size="chat" name={other.name ?? ''} src={other.image_url ?? undefined} elite={brand && isTop(c.creator.badge)} />}
                      title={words[0] ?? ''}
                      label={[...words, when, statusLabel(c.status)].filter(Boolean).join(', ')}
                      facts={short ? [{ icon: short === when ? 'calendar' : 'time', text: short }] : []}
                      eyebrow={words[1] ?? undefined}
                      onClick={() => onOpen(c.code)}
                    />
                  );
                })}
              </section>
            ))}
          </div>
        ) : null}
        {query.hasNextPage ? (
          <div className="flex justify-center pt-8">
            <Button variant="secondary" disabled={query.isFetchingNextPage} onClick={() => void query.fetchNextPage()}>{t('bookings.showMore')}</Button>
          </div>
        ) : null}
        {query.isSuccess && items.length === 0 ? (
          scope === 'upcoming' && side === 'influencer' && onBrowse ? (
            <EmptyState icon="calendar" title={t('home.nothingBooked')} body={t('home.nothingBookedBody')} action={<Button onClick={onBrowse}>{t('home.browse')}</Button>} />
          ) : (
            <EmptyState icon="calendar" title={t('bookings.emptyTitle', { scope: scopeName(scope) })} body={t('bookings.emptyBody')} />
          )
        ) : null}
      </div>
    </div>
  );
}

const scopeName = (s: Scope) => t(`bookings.scopes.${s}`).toLowerCase();
