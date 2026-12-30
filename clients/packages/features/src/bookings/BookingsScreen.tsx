import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, EmptyState, FilterChips, PageHeader, SegmentedControl, SkeletonCard, TabPager } from '@collabhub/ui';
import { useState, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { BookingCards, type BookingStep } from './BookingCards';
import { useBookingList, useCollaborationCounts } from './queries';

/** What is going on, what is ahead, what waits for an answer: the same three on both sides (user decision 2026-12-30). What is over has a page of its own, behind the round button. */
const TABS = ['now', 'upcoming', 'requests'] as const;
type Tab = (typeof TABS)[number];
const WHOSE = ['all', 'incoming', 'sent'] as const;
type Whose = (typeof WHOSE)[number];

export function BookingsScreen({ onOpen, onBrowse, onPast, onCard, onConversation, side = 'influencer', actions }: { onOpen: (code: string, step?: BookingStep) => void; onBrowse?: () => void; onPast: () => void; onCard?: () => void; onConversation: (code: string) => void; side?: 'influencer' | 'brand'; actions?: ReactNode }) {
  const brand = side === 'brand';
  // Home's tiles open a list: /bookings?scope=requests.
  const asked = new URLSearchParams(window.location.search).get('scope');
  const [chosen, setTab] = useState<Tab | null>(asked === 'sent' ? 'requests' : (TABS.find((s) => s === asked) ?? null));
  const [whose, setWhose] = useState<Whose>(asked === 'sent' ? 'sent' : 'all');
  const counted = useCollaborationCounts();
  const counts = counted.data;
  // It opens on what is going on, and on what is ahead while there is nothing.
  if (chosen === null && (!counted.isPending || counted.isPaused)) setTab(counts?.now ? 'now' : 'upcoming');
  const tab = chosen ?? 'upcoming';

  const option = (s: Tab) => {
    const count = s === 'requests' ? counts?.to_answer : counts?.[s];
    return { value: s, label: t(`bookings.scopes.${s}`), ...(count === undefined ? {} : { count, alert: s === 'requests', countLabel: t(s === 'requests' ? 'bookings.toAnswer' : 'bookings.tabCount', { count }) }) };
  };

  return (
    <div className="mx-auto max-w-6xl pb-8">
      {/* The title follows the open list (user decision 2026-12-23). */}
      <PageHeader
        eyebrow={t(`bookings.${brand ? 'captionsBrand' : 'captions'}.${tab}`)}
        title={t(`bookings.titles.${tab}`)}
        actions={<>{actions}<BarButton icon="history" label={t('bookings.titles.past')} onClick={onPast} /></>}
        tabs={<SegmentedControl block label={t('bookings.title')} value={tab} onValueChange={setTab} options={TABS.map(option)} />}
      />
      {chosen === null ? (
        <div className="ch-bookings px-5 pt-6 md:px-8">{[0, 1].map((n) => <SkeletonCard key={n} />)}</div>
      ) : (
        <TabPager tabs={TABS} value={tab} onValueChange={setTab}>
          {(open) => <BookingList tab={open} side={side} whose={whose} onWhose={setWhose} onOpen={onOpen} onBrowse={onBrowse} onCard={onCard} onConversation={onConversation} />}
        </TabPager>
      )}
    </div>
  );
}

/** One of the three pages. */
function BookingList({ tab, side, whose, onWhose, onOpen, onBrowse, onCard, onConversation }: { tab: Tab; side: 'influencer' | 'brand'; whose: Whose; onWhose: (w: Whose) => void } & Pick<Parameters<typeof BookingsScreen>[0], 'onOpen' | 'onBrowse' | 'onCard' | 'onConversation'>) {
  const brand = side === 'brand';
  const requests = tab === 'requests';
  const list = useBookingList(tab);
  // A brand's own invitations are a list of their own; a creator has both in one.
  const own = useBookingList('sent', undefined, requests && brand);
  const parts = requests && brand ? [list, own] : [list];
  const pending = parts.some((q) => q.isPending);
  const failed = parts.find((q) => q.isError);
  const items = parts.flatMap((q) => q.data ?? []).filter((c) => !requests || whose === 'all' || (whose === 'incoming') === (c.initiated_by !== side));
  const more = parts.find((q) => q.hasNextPage);
  return (
    <div className="px-5 pt-6 pb-1 md:px-8">
      {requests ? (
        <div className="pb-5">
          <FilterChips label={t('bookings.whose')} value={whose} onValueChange={onWhose} options={WHOSE.map((w) => ({ value: w, label: t(`bookings.scopes.${w}`) }))} />
        </div>
      ) : null}
      {pending ? <div className="ch-bookings">{[0, 1].map((n) => <SkeletonCard key={n} />)}</div> : null}
      {failed ? <Banner>{errorMessage(failed.error)}</Banner> : null}
      {!pending && items.length > 0 ? <BookingCards items={items} scope={tab} brand={brand} onOpen={onOpen} onCard={onCard} onConversation={onConversation} /> : null}
      {more ? (
        <div className="flex justify-center pt-8">
          <Button variant="secondary" disabled={more.isFetchingNextPage} onClick={() => void more.fetchNextPage()}>{t('bookings.showMore')}</Button>
        </div>
      ) : null}
      {!pending && !failed && items.length === 0 ? (
        tab === 'upcoming' && !brand && onBrowse ? (
          <EmptyState icon="calendar" title={t('home.nothingBooked')} body={t('home.nothingBookedBody')} action={<Button onClick={onBrowse}>{t('home.browse')}</Button>} />
        ) : (
          <EmptyState icon="calendar" title={t(`bookings.nothing.${requests ? whose : tab}`)} body={t(tab === 'now' ? 'bookings.nothingNowBody' : 'bookings.emptyBody')} />
        )
      ) : null}
    </div>
  );
}
