import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, EmptyState, PageHeader, PhotoCard, SegmentedControl, SkeletonCard, TabPager } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { countLine, datesLine } from '../format';
import { UpgradeCard } from '../plans/UpgradeCard';
import { useHouseInvitations } from './queries';

const SCOPES = ['live', 'ended', 'all'] as const;
type Scope = (typeof SCOPES)[number];

export function InvitationsScreen({ onOpen, onNew, onScan }: { onOpen: (code: string) => void; onNew: () => void; onScan: () => void }) {
  const [scope, setScope] = useState<Scope>('live');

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
      <TabPager tabs={SCOPES} value={scope} onValueChange={setScope}>
        {(open) => <InvitationList scope={open} onOpen={onOpen} onNew={onNew} />}
      </TabPager>
    </div>
  );
}

/** One of the three pages. */
function InvitationList({ scope, onOpen, onNew }: { scope: Scope; onOpen: (code: string) => void; onNew: () => void }) {
  const query = useHouseInvitations(scope);
  const items = query.data?.data ?? [];
  return (
    <div className="pb-1">
      {/* As in Discover, with the next photos beside the cover (user decision 2026-12-30). */}
      <div className="grid gap-4 px-5 pt-6 md:grid-cols-2 md:px-8 xl:grid-cols-3">
        {query.isPending ? [0, 1, 2, 3].map((i) => <SkeletonCard key={i} />) : null}
        {query.isError ? <Banner className="col-span-full">{errorMessage(query.error)}</Banner> : null}
        {items.map((inv) => (
          <PhotoCard
            key={inv.id}
            shape="large"
            src={inv.cover_url}
            images={inv.images.map((i) => i.url)}
            {...(inv.status !== 'active' ? { tag: t('invitations.paused'), tagState: 'warning' as const } : inv.counts.requests > 0 ? { tag: countLine(inv.counts.requests, 'invitations.requestsCountOne', 'invitations.requestsCount') } : {})}
            title={inv.title}
            facts={[
              { icon: 'calendar', text: datesLine(inv.slots, true) ?? t('invitations.noDates') },
              { icon: 'users', text: countLine(inv.counts.upcoming, 'invitations.bookedOne', 'invitations.bookedCount', 'invitations.bookedNone') },
            ]}
            onClick={() => onOpen(inv.code)}
          />
        ))}
        {/* The place beside the ones the plan includes. */}
        {query.isSuccess && scope === 'live' && items.length ? <UpgradeCard feature="live_invitations" /> : null}
      </div>
      {query.isSuccess && items.length === 0 ? (
        <EmptyState icon="star" title={t('invitations.emptyTitle')} body={t('invitations.emptyBody')} action={<Button onClick={onNew}>{t('invitations.new')}</Button>} />
      ) : null}
    </div>
  );
}
