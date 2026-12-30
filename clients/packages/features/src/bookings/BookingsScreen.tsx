import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, EmptyState, FilterChips, PageHeader, SegmentedControl, SkeletonCard } from '@collabhub/ui';
import { useState, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { BookingCards } from './BookingCards';
import { useBookingList, useCollaborationCounts, type Scope } from './queries';

/** The tabs of each side; what is over has a page of its own, behind the round button (user decision 2026-12-30). */
const TABS = { influencer: ['upcoming', 'requests', 'delivery'], brand: ['upcoming', 'requests'] } as const;
type Tab = 'upcoming' | 'requests' | 'delivery';

export function BookingsScreen({ onOpen, onBrowse, onPast, side = 'influencer', actions }: { onOpen: (code: string) => void; onBrowse?: () => void; onPast: () => void; side?: 'influencer' | 'brand'; actions?: ReactNode }) {
  const brand = side === 'brand';
  // Home's tiles open a list: /bookings?scope=requests.
  const asked = new URLSearchParams(window.location.search).get('scope');
  const [tab, setTab] = useState<Tab>(asked === 'sent' ? 'requests' : (TABS[side].find((s) => s === asked) ?? (brand ? 'requests' : 'upcoming')));
  // A brand's requests: those it received, or its own invitations.
  const [sent, setSent] = useState(asked === 'sent');
  const scope: Scope = brand && sent && tab === 'requests' ? 'sent' : tab;
  const query = useBookingList(scope);
  const items = query.data ?? [];
  const counts = useCollaborationCounts().data;
  const toApprove = brand ? (counts?.to_approve ?? 0) : 0;
  const option = (s: Tab) => {
    const count = brand && s === 'upcoming' ? undefined : counts?.[s];
    return { value: s, label: t(`bookings.scopes.${s}`), ...(count === undefined ? {} : { count, countLabel: t('bookings.tabCount', { count }) }) };
  };

  return (
    <div className="mx-auto max-w-6xl pb-8">
      {/* The title follows the open list (user decision 2026-12-23). */}
      <PageHeader
        eyebrow={t(`bookings.${side === 'brand' ? 'captionsBrand' : 'captions'}.${scope}`)}
        title={t(`bookings.titles.${scope}`)}
        actions={<>{actions}<BarButton icon="history" label={toApprove ? t('bookings.pastCount', { count: toApprove }) : t('bookings.titles.past')} count={toApprove} onClick={onPast} /></>}
        tabs={
          <SegmentedControl
            block
            label={t('bookings.title')}
            value={tab}
            onValueChange={setTab}
            options={(TABS[side] as readonly Tab[]).map(option)}
          />
        }
      />
      <div className="px-5 pt-6 md:px-8">
        {brand && tab === 'requests' ? (
          <div className="pb-5">
            <FilterChips label={t('bookings.whose')} value={sent ? 'sent' : 'incoming'} onValueChange={(v) => setSent(v === 'sent')} options={[{ value: 'incoming', label: t('bookings.scopes.incoming') }, { value: 'sent', label: t('bookings.scopes.sent') }]} />
          </div>
        ) : null}
        {query.isPending ? (
          <div className="ch-bookings">
            {[0, 1].map((i) => <SkeletonCard key={i} />)}
          </div>
        ) : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {items.length > 0 ? (
          <BookingCards items={items} scope={scope} brand={side === 'brand'} onOpen={onOpen} />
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

const scopeName = (s: Scope) => (s === 'sent' ? t('bookings.scopes.sent') : t(`bookings.scopes.${s}`)).toLowerCase();
