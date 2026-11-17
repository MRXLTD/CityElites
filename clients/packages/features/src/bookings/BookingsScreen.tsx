import { t } from '@collabhub/i18n';
import { Avatar, Banner, Card, EmptyState, ListRow, PageHeader, Pill, SegmentedControl, Skeleton, Icon } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { formatSlot, statusLabel } from '../format';
import { useCollaborations, type Scope } from './queries';

const tone = (s: string) => (['confirmed', 'completed', 'checked_in'].includes(s) ? 'positive' : ['declined', 'cancelled', 'no_show', 'expired'].includes(s) ? 'negative' : 'accent');

export function BookingsScreen({ onOpen }: { onOpen: (id: number) => void }) {
  const [scope, setScope] = useState<Scope>('upcoming');
  const query = useCollaborations(scope);
  const items = query.data?.data ?? [];

  return (
    <div className="mx-auto max-w-3xl pb-8">
      <PageHeader title={t('bookings.title')} />
      <div className="overflow-x-auto px-5">
        <SegmentedControl
          label={t('bookings.title')}
          value={scope}
          onValueChange={setScope}
          options={[
            { value: 'upcoming', label: t('bookings.scopeUpcoming') },
            { value: 'requests', label: t('bookings.scopeRequests') },
            { value: 'delivery', label: t('bookings.scopeDelivery') },
            { value: 'past', label: t('bookings.scopePast') },
          ]}
        />
      </div>
      <div className="mt-5 px-5">
        {query.isPending ? <Skeleton className="h-24 rounded-lg" /> : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {items.length > 0 ? (
          <Card padding="none" className="divide-y divide-border">
            {items.map((c) => (
              <ListRow
                key={c.id}
                title={c.offer.title}
                subtitle={`${c.my_role === 'brand' ? c.creator.name : c.brand.name}${c.slot ? ` · ${formatSlot(c.slot.starts_at)}` : ''}`}
                leading={<Avatar name={(c.my_role === 'brand' ? c.creator.name : c.brand.name) ?? ''} src={(c.my_role === 'brand' ? c.creator.image_url : c.brand.image_url) ?? undefined} />}
                trailing={
                  <>
                    <Pill tone={tone(c.status)}>{statusLabel(c.status)}</Pill>
                    <Icon name="chevron" size="sm" className="text-fg-muted" />
                  </>
                }
                onClick={() => onOpen(c.id)}
              />
            ))}
          </Card>
        ) : null}
        {query.isSuccess && items.length === 0 ? (
          <Card padding="none">
            <EmptyState icon="ticket" title={t('bookings.emptyTitle', { scope: scopeName(scope) })} body={t('bookings.emptyBody')} />
          </Card>
        ) : null}
      </div>
    </div>
  );
}

const scopeName = (s: Scope) =>
  ({ upcoming: t('bookings.scopeUpcoming'), requests: t('bookings.scopeRequests'), delivery: t('bookings.scopeDelivery'), past: t('bookings.scopePast') })[s].toLowerCase();
