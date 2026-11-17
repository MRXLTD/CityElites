import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, EmptyState, ListRow, PageHeader, Skeleton } from '@collabhub/ui';
import { useAction } from '../bookings/queries';
import { useMe } from '../session';
import { errorMessage } from '../errors';
import { formatSlot } from '../format';
import { useDesk } from './queries';

type Collaboration = NonNullable<ReturnType<typeof useDesk>['data']>['requests'][number];

export function creatorLine(c: Collaboration): string {
  const parts = [t('house.followers', { count: c.creator.followers.toLocaleString('en-GB') })];
  if (c.creator.platforms.length) parts.push(t('house.onPlatforms', { platforms: c.creator.platforms.map(String).join(', ') }));
  return parts.join(' ');
}

function RequestRow({ c, onOpen }: { c: Collaboration; onOpen: (id: number) => void }) {
  const accept = useAction(c.id, 'accept');
  const decline = useAction(c.id, 'decline');
  const failure = accept.error ?? decline.error;
  return (
    <div className="flex flex-col gap-3 px-4 py-4">
      <button type="button" onClick={() => onOpen(c.id)} className="flex items-center gap-3 text-left outline-focus focus-visible:outline-2">
        <Avatar name={c.creator.name ?? ''} src={c.creator.image_url ?? undefined} />
        <span className="min-w-0 flex-1">
          <span className="block truncate text-sm font-semibold">{c.creator.name}</span>
          <span className="block truncate text-xs text-fg-muted">{c.offer.title}{c.slot ? ` · ${formatSlot(c.slot.starts_at)}` : ''}</span>
          <span className="mt-1 block text-xs text-fg-muted">{creatorLine(c)}</span>
        </span>
      </button>
      {failure ? <Banner>{errorMessage(failure)}</Banner> : null}
      <div className="flex gap-2">
        <Button size="sm" onClick={() => accept.mutate()} disabled={accept.isPending || decline.isPending}>
          {t('bookings.accept')}
        </Button>
        <Button size="sm" variant="secondary" onClick={() => decline.mutate()} disabled={accept.isPending || decline.isPending}>
          {t('bookings.decline')}
        </Button>
      </div>
    </div>
  );
}

export function DeskScreen({ onOpenRequest, onSeeRequests, onScan }: { onOpenRequest: (id: number) => void; onSeeRequests: () => void; onScan: () => void }) {
  const desk = useDesk();
  const me = useMe();
  if (desk.isPending) return <div className="p-5"><Skeleton className="h-64 rounded-xl" /></div>;
  if (desk.isError) return <div className="p-5"><Banner>{errorMessage(desk.error)}</Banner></div>;
  const d = desk.data;
  const stats: [string, number][] = [
    [t('house.statRequests'), d.counts.requests],
    [t('house.statToday'), d.counts.today],
    [t('house.statUpcoming'), d.counts.upcoming],
    [t('house.statApprove'), d.counts.to_approve],
  ];

  return (
    <div className="mx-auto max-w-4xl pb-8">
      <PageHeader title={t('house.deskGreeting', { name: d.business_name })} subtitle={t('house.deskSubtitle')} />
      <div className="flex flex-col gap-6 px-5">
        {me.data && !me.data.profile_complete ? (
          <Banner tone="accent">
            <span className="block font-semibold">{t('setup.brandTitle')}</span>
            <span className="block">{t('setup.brandBody')}</span>
            <a href="/onboarding/location" className="mt-2 inline-block font-semibold underline">
              {t('setup.brandAction')}
            </a>
          </Banner>
        ) : null}
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
          {stats.map(([label, n]) => (
            <Card key={label} padding="md" className="flex flex-col gap-1">
              <span className="font-display text-4xl font-extrabold leading-none tracking-tight">{n}</span>
              <span className="text-xs font-medium text-fg-muted">{label}</span>
            </Card>
          ))}
        </div>

        <section className="flex flex-col gap-3">
          <div className="flex items-center justify-between">
            <h2 className="font-display text-lg font-bold">{t('house.arrivalsToday')}</h2>
            {d.arrivals.length > 0 ? (
              <Button size="sm" onClick={onScan}>
                {t('house.scan')}
              </Button>
            ) : null}
          </div>
          {d.arrivals.length === 0 ? (
            <p className="text-sm text-fg-muted">{t('house.noArrivals')}</p>
          ) : (
            <Card padding="none" className="divide-y divide-border">
              {d.arrivals.map((c) => (
                <ListRow
                  key={c.id}
                  title={c.creator.name ?? ''}
                  subtitle={`${c.offer.title} · ${c.slot ? formatSlot(c.slot.starts_at) : ''}`}
                  leading={<Avatar name={c.creator.name ?? ''} src={c.creator.image_url ?? undefined} />}
                  onClick={() => onOpenRequest(c.id)}
                />
              ))}
            </Card>
          )}
        </section>

        <section className="flex flex-col gap-3">
          <div className="flex items-center justify-between">
            <h2 className="font-display text-lg font-bold">{t('house.requestsWaiting')}</h2>
            <button type="button" onClick={onSeeRequests} className="text-sm font-semibold text-accent outline-focus focus-visible:outline-2">
              {t('house.seeAll')}
            </button>
          </div>
          {d.requests.length === 0 ? (
            <Card padding="none">
              <EmptyState icon="check" title={t('house.allClear')} body="" />
            </Card>
          ) : (
            <Card padding="none" className="divide-y divide-border">
              {d.requests.map((c) => (
                <RequestRow key={c.id} c={c} onOpen={onOpenRequest} />
              ))}
            </Card>
          )}
        </section>
      </div>
    </div>
  );
}
