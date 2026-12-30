import { t } from '@collabhub/i18n';
import { Banner, Button, EmptyState, FilterChips, PageHeader, SkeletonCard } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { statusLabel } from '../format';
import { BookingCards } from './BookingCards';
import { useBookingList, type Ended } from './queries';

const ENDED: Ended[] = ['completed', 'cancelled', 'declined', 'no_show', 'expired'];

/** What is over, behind the round button of Bookings (user decision 2026-12-30): everything under how it ended, or one kind alone. */
export function PastScreen({ side, onBack, onOpen }: { side: 'influencer' | 'brand'; onBack: () => void; onOpen: (code: string) => void }) {
  const brand = side === 'brand';
  const asked = new URLSearchParams(window.location.search).get('status');
  const kinds: Ended[] = brand ? ['delivered', ...ENDED] : ENDED;
  const [status, setStatus] = useState<Ended | ''>(kinds.find((k) => k === asked) ?? '');
  const query = useBookingList('past', status || undefined);
  const items = query.data ?? [];
  return (
    <div className="mx-auto max-w-6xl pb-8">
      <PageHeader eyebrow={t(brand ? 'bookings.captionsBrand.past' : 'bookings.captions.past')} title={t('bookings.titles.past')} onBack={onBack} backLabel={t('common.back')} />
      <div className="flex flex-col gap-6 px-5 md:px-8">
        <FilterChips
          label={t('bookings.howEnded')}
          value={status}
          onValueChange={setStatus}
          options={[{ value: '', label: t('bookings.scopes.all') }, ...kinds.map((k) => ({ value: k, label: k === 'delivered' ? t('bookings.groups.delivered') : statusLabel(k) }))]}
        />
        {query.isPending ? <div className="ch-bookings">{[0, 1].map((i) => <SkeletonCard key={i} />)}</div> : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {items.length ? <BookingCards items={items} scope="past" brand={brand} onOpen={onOpen} /> : null}
        {query.hasNextPage ? (
          <Button variant="secondary" className="self-center" disabled={query.isFetchingNextPage} onClick={() => void query.fetchNextPage()}>{t('bookings.showMore')}</Button>
        ) : null}
        {query.isSuccess && !items.length ? <EmptyState icon="history" title={t(status ? 'bookings.noneLikeThis' : 'bookings.nothingPast')} body={status ? '' : t('bookings.emptyBody')} /> : null}
      </div>
    </div>
  );
}
