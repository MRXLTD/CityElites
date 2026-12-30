import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, EmptyState, PageHeader, PhotoCard, SegmentedControl, Skeleton } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { countLine, datesLine } from '../format';
import { useHouseInvitations } from './queries';

export function InvitationsScreen({ onOpen, onNew, onScan }: { onOpen: (code: string) => void; onNew: () => void; onScan: () => void }) {
  const [scope, setScope] = useState<'live' | 'ended' | 'all'>('live');
  const query = useHouseInvitations(scope);
  const items = query.data?.data ?? [];

  return (
    <div className="mx-auto max-w-6xl pb-8">
      <PageHeader
        eyebrow={t(`invitations.captions.${scope}`)}
        title={t(`invitations.titles.${scope}`)}
        actions={
          <>
            <span className="flex gap-2 md:hidden">
              <BarButton accent icon="plus" label={t('invitations.new')} onClick={onNew} />
              <BarButton icon="scan" label={t('house.scan')} onClick={onScan} />
            </span>
            <Button size="bar" className="max-md:hidden" onClick={onNew}>
              {t('invitations.new')}
            </Button>
          </>
        }
        tabs={
          <SegmentedControl
            block
            label={t('invitations.title')}
            value={scope}
            onValueChange={setScope}
            options={[
              { value: 'live', label: t('invitations.live') },
              { value: 'ended', label: t('invitations.ended') },
              { value: 'all', label: t('invitations.all') },
            ]}
          />
        }
      />
      {/* Small cards, two in a row on phones (user decision 2026-12-30). */}
      <div className="grid grid-cols-2 gap-3 px-5 pt-6 md:grid-cols-3 md:gap-4 md:px-8 lg:grid-cols-4">
        {query.isPending ? [0, 1].map((i) => <Skeleton key={i} className="ch-card-photo rounded-lg" />) : null}
        {query.isError ? <Banner className="col-span-full">{errorMessage(query.error)}</Banner> : null}
        {items.map((inv) => (
          <PhotoCard
            key={inv.id}
            shape="small"
            src={inv.images[0]?.url ?? inv.cover_url}
            {...(inv.status !== 'active' ? { tag: t('invitations.paused'), tagState: 'warning' as const } : inv.counts.requests > 0 ? { tag: countLine(inv.counts.requests, 'invitations.requestsCountOne', 'invitations.requestsCount') } : {})}
            title={inv.title}
            facts={[
              { icon: 'calendar', text: datesLine(inv.slots, true) ?? t('invitations.noDates') },
              { icon: 'users', text: countLine(inv.counts.upcoming, 'invitations.bookedOne', 'invitations.bookedCount', 'invitations.bookedNone') },
            ]}
            onClick={() => onOpen(inv.code)}
          />
        ))}
      </div>
      {query.isSuccess && items.length === 0 ? (
        <EmptyState icon="star" title={t('invitations.emptyTitle')} body={t('invitations.emptyBody')} action={<Button onClick={onNew}>{t('invitations.new')}</Button>} />
      ) : null}
    </div>
  );
}
