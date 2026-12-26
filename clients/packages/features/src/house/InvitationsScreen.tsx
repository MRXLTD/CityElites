import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, EmptyState, PageHeader, PhotoCard, Pill, SegmentedControl, Skeleton } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { nextDay, countLine } from '../format';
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
      <div className="grid grid-cols-2 gap-x-4 gap-y-10 px-5 pt-5 md:px-8 lg:grid-cols-3 lg:gap-x-8 lg:gap-y-14">
        {query.isPending ? [0, 1].map((i) => <Skeleton key={i} className="aspect-3/4 rounded-lg" />) : null}
        {query.isError ? <Banner className="sm:col-span-2 xl:col-span-3">{errorMessage(query.error)}</Banner> : null}
        {items.map((inv) => (
          <PhotoCard
            key={inv.id}
            src={inv.cover_url}
            images={inv.images.map((p) => p.url)}
            photoLabel={(n) => t('discover.photoN', { n })}
            tag={inv.status !== 'active' ? t('invitations.paused') : undefined}
            tagState="warning"
            title={inv.title}
            meta={
              <>
                {nextDay(inv.slots) ? <span>{nextDay(inv.slots)}</span> : null}
                <span>{countLine(inv.counts.upcoming, 'invitations.bookedOne', 'invitations.bookedCount', 'invitations.bookedNone')}</span>
              </>
            }
            footer={
              <>
                <span>{countLine(inv.slots.length, 'invitations.datesCountOne', 'invitations.datesCount')}</span>
                {inv.counts.requests > 0 ? <Pill tone="accent" className="bg-fg text-bg">{countLine(inv.counts.requests, 'invitations.requestsCountOne', 'invitations.requestsCount')}</Pill> : null}
              </>
            }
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
