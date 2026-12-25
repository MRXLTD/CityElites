import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, EmptyState, PageHeader, PhotoCard, SegmentedControl, Skeleton } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { formatSlot, statusLabel } from '../format';
import { isTop } from '../standing';
import { useCollaborationCounts, useCollaborations, type Scope } from './queries';

const tone = (s: string) => (['confirmed', 'completed', 'checked_in'].includes(s) ? 'positive' : ['declined', 'cancelled', 'no_show', 'expired'].includes(s) ? 'negative' : 'accent');

export function BookingsScreen({ onOpen, onBrowse, side = 'influencer' }: { onOpen: (code: string) => void; onBrowse?: () => void; side?: 'influencer' | 'brand' }) {
  // Home's tiles open a list: /bookings?scope=requests.
  const asked = new URLSearchParams(window.location.search).get('scope');
  const [scope, setScope] = useState<Scope>(asked && ['upcoming', 'requests', 'delivery', 'past', 'today'].includes(asked) ? (asked as Scope) : side === 'brand' ? 'requests' : 'upcoming');
  const query = useCollaborations(scope);
  const items = query.data?.data ?? [];
  const counts = useCollaborationCounts().data;
  const n = (s: Exclude<Scope, 'past'>) => ({ count: counts?.[s] ?? 0, countLabel: t('bookings.tabCount', { count: counts?.[s] ?? 0 }) });

  return (
    <div className="mx-auto max-w-6xl pb-8">
      {/* The title follows the open list (user decision 2026-12-23). */}
      <PageHeader
        title={t(`bookings.titles.${scope}`)}
        tabs={
          <SegmentedControl
            block
            label={t('bookings.title')}
            value={scope}
            onValueChange={setScope}
            options={[
              ...(side === 'brand'
                ? [
                    { value: 'requests' as Scope, label: t('bookings.scopeRequests'), ...n('requests') },
                    { value: 'today' as Scope, label: t('house.scopeToday'), ...n('today') },
                    { value: 'upcoming' as Scope, label: t('bookings.scopeUpcoming'), ...n('upcoming') },
                  ]
                : [
                    { value: 'upcoming' as Scope, label: t('bookings.scopeUpcoming'), ...n('upcoming') },
                    { value: 'requests' as Scope, label: t('bookings.scopeRequests'), ...n('requests') },
                  ]),
              { value: 'delivery', label: t('bookings.scopeDelivery'), ...n('delivery') },
              { value: 'past', label: t('bookings.scopePast') },
            ]}
          />
        }
      />
      <div className="px-5 pt-5 md:px-8">
        {query.isPending ? (
          <div className="grid grid-cols-2 gap-x-4 lg:grid-cols-3 lg:gap-x-8">
            {[0, 1].map((i) => <Skeleton key={i} className="aspect-video rounded-lg" />)}
          </div>
        ) : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {items.length > 0 ? (
          // Cards with the invitation's photo and the other side on it, as in the original app (user decision 2026-12-25).
          <div className="grid grid-cols-2 gap-x-4 gap-y-8 lg:grid-cols-3 lg:gap-x-8 lg:gap-y-12">
            {items.map((c) => {
              const brand = c.my_role === 'brand';
              const other = brand ? c.creator : c.brand;
              const when = c.slot ? formatSlot(c.slot.starts_at, c.slot.any_time) : undefined;
              const words = brand ? [c.creator.name, c.offer.title] : [c.offer.title, c.brand.name];
              return (
                <PhotoCard
                  key={c.id}
                  src={c.offer.cover_url}
                  tag={statusLabel(c.status)}
                  tagTone={tone(c.status)}
                  person={<Avatar size="xs" name={other.name ?? ''} src={other.image_url ?? undefined} elite={brand && isTop(c.creator.badge)} />}
                  title={words[0] ?? ''}
                  label={[...words, when, statusLabel(c.status)].filter(Boolean).join(', ')}
                  meta={when ? <span>{when}</span> : undefined}
                  eyebrow={words[1] ?? undefined}
                  onClick={() => onOpen(c.code)}
                />
              );
            })}
          </div>
        ) : null}
        {query.isSuccess && items.length === 0 ? (
          <Card padding="none">
            {scope === 'upcoming' && side === 'influencer' && onBrowse ? (
              <EmptyState icon="calendar" title={t('home.nothingBooked')} body={t('home.nothingBookedBody')} action={<Button onClick={onBrowse}>{t('home.browse')}</Button>} />
            ) : (
              <EmptyState icon="calendar" title={t('bookings.emptyTitle', { scope: scopeName(scope) })} body={t('bookings.emptyBody')} />
            )}
          </Card>
        ) : null}
      </div>
    </div>
  );
}

const scopeName = (s: Scope) =>
  ({ today: t('house.scopeToday'), upcoming: t('bookings.scopeUpcoming'), requests: t('bookings.scopeRequests'), delivery: t('bookings.scopeDelivery'), past: t('bookings.scopePast') })[s].toLowerCase();
