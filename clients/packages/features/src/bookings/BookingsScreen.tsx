import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, EmptyState, ListRow, PageHeader, Pill, SegmentedControl, Skeleton, Icon } from '@collabhub/ui';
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
      <PageHeader title={t(`bookings.titles.${scope}`)} />
      <div className="overflow-x-auto px-5 md:px-8">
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
      </div>
      <div className="mt-5 px-5 md:px-8">
        {query.isPending ? <Skeleton className="h-24 rounded-lg" /> : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {items.length > 0 ? (
          <Card tone="list" padding="none">
            {items.map((c) => (
              <ListRow
                key={c.id}
                title={c.my_role === 'brand' ? (c.creator.name ?? '') : c.offer.title}
                subtitle={`${c.my_role === 'brand' ? c.offer.title : c.brand.name}${c.slot ? ` · ${formatSlot(c.slot.starts_at, c.slot.any_time)}` : ''}`}
                leading={<Avatar name={(c.my_role === 'brand' ? c.creator.name : c.brand.name) ?? ''} src={(c.my_role === 'brand' ? c.creator.image_url : c.brand.image_url) ?? undefined} elite={c.my_role === 'brand' && isTop(c.creator.badge)} />}
                trailing={
                  <>
                    <Pill tone={tone(c.status)}>{statusLabel(c.status)}</Pill>
                    <Icon name="chevron" size="sm" className="text-fg-muted" />
                  </>
                }
                onClick={() => onOpen(c.code)}
              />
            ))}
          </Card>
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
