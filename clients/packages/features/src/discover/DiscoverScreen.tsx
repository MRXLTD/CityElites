import { t } from '@collabhub/i18n';
import { Banner, EmptyState, PageHeader, PhotoCard, Pill, SegmentedControl, Skeleton, TextField } from '@collabhub/ui';
import { useDeferredValue, useState } from 'react';
import { errorMessage } from '../errors';
import { formatDay } from '../format';
import { useInvitations } from './queries';

export function DiscoverScreen({ onOpen }: { onOpen: (id: number) => void }) {
  const [q, setQ] = useState('');
  const [view, setView] = useState<'all' | 'qualify'>('all');
  const deferred = useDeferredValue(q);
  const query = useInvitations({ q: deferred, eligible: view === 'qualify' });
  const items = query.data?.data ?? [];

  return (
    <div className="mx-auto max-w-6xl pb-8">
      <PageHeader title={t('discover.title')} subtitle={query.data ? t('discover.subtitle', { count: query.data.meta?.total ?? items.length }) : undefined} />
      <div className="flex flex-col gap-4 px-5">
        <TextField label={t('discover.search')} icon="search" type="search" value={q} onChange={(e) => setQ(e.target.value)} />
        <SegmentedControl
          label={t('discover.title')}
          value={view}
          onValueChange={setView}
          options={[
            { value: 'all', label: t('discover.allInvitations') },
            { value: 'qualify', label: t('discover.qualifyOnly') },
          ]}
        />
      </div>

      <div className="mt-6 grid gap-5 px-5 sm:grid-cols-2 xl:grid-cols-3">
        {query.isPending ? [0, 1, 2].map((i) => <Skeleton key={i} className="h-72 rounded-xl" />) : null}
        {query.isError ? <Banner className="sm:col-span-2 xl:col-span-3">{errorMessage(query.error)}</Banner> : null}
        {items.map((inv) => {
          const left = inv.slots.reduce((n, s) => n + s.remaining, 0);
          const instant = inv.slots.some((s) => s.instant_book && s.remaining > 0);
          return (
            <PhotoCard
              key={inv.id}
              src={inv.cover_url}
              tag={inv.eligibility?.eligible ? t('discover.youQualify') : undefined}
              eyebrow={inv.brand.name}
              title={inv.title}
              meta={
                <>
                  {inv.window_start ? <span>{formatDay(inv.window_start)}</span> : null}
                  {instant ? <span>{t('discover.instantBook')}</span> : null}
                </>
              }
              footer={
                <>
                  <span>{inv.slots.length ? (left > 0 ? t('discover.spotsLeft', { count: left }) : t('discover.full')) : ''}</span>
                  <Pill tone="neutral" className="bg-fg text-bg">
                    {valueLabel(inv.payment)}
                  </Pill>
                </>
              }
              onClick={() => onOpen(inv.id)}
            />
          );
        })}
      </div>
      {query.isSuccess && items.length === 0 ? (
        <EmptyState icon="compass" title={t('discover.emptyTitle')} body={t('discover.emptyBody')} />
      ) : null}
    </div>
  );
}

export function valueLabel(p: { type?: string | null; cash_amount?: number | null }): string {
  const cash = p.cash_amount ? `€${p.cash_amount}` : '';
  if (p.type === 'cash') return cash;
  if (p.type === 'both') return `${t('invitation.comped')} + ${cash}`;
  return t('invitation.comped');
}
