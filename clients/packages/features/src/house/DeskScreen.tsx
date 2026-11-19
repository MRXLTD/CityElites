import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, EmptyState, ListRow, PageHeader, Pill, Skeleton, Stat } from '@collabhub/ui';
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

function RequestRow({ c, onOpen }: { c: Collaboration; onOpen: (code: string) => void }) {
  const accept = useAction(c.code, 'accept');
  const decline = useAction(c.code, 'decline');
  const failure = accept.error ?? decline.error;
  return (
    <div className="flex flex-col gap-3 px-4 py-4">
      <button type="button" onClick={() => onOpen(c.code)} className="flex items-center gap-3 text-left outline-focus focus-visible:outline-2">
        <Avatar name={c.creator.name ?? ''} src={c.creator.image_url ?? undefined} />
        <span className="min-w-0 flex-1">
          <span className="flex items-center gap-2">
            <span className="truncate font-display text-base">{c.creator.name}</span>
            {c.creator.badge ? <Pill tone="accent">{c.creator.badge.label}</Pill> : null}
          </span>
          <span className="mt-0.5 block truncate text-sm text-fg-muted">{c.offer.title}{c.slot ? ` · ${formatSlot(c.slot.starts_at)}` : ''}</span>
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

export function DeskScreen({ onOpenRequest, onSeeRequests, onScan, onSetup }: { onOpenRequest: (code: string) => void; onSeeRequests: () => void; onScan: () => void; onSetup: () => void }) {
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
    <div className="mx-auto max-w-5xl pb-8">
      <PageHeader title={t('house.deskGreeting', { name: d.business_name })} subtitle={t('house.deskSubtitle')} />
      <div className="flex flex-col gap-12 px-5 md:px-8">
        {me.data && !me.data.profile_complete ? (
          <Banner tone="accent">
            <span className="block font-display">{t('setup.brandTitle')}</span>
            <span className="block">{t('setup.brandBody')}</span>
            <button type="button" onClick={onSetup} className="mt-2 inline-block font-semibold underline outline-focus focus-visible:outline-2">
              {t('setup.brandAction')}
            </button>
          </Banner>
        ) : null}
        <div className="grid grid-cols-2 gap-x-6 gap-y-8 sm:grid-cols-4">
          {stats.map(([label, n]) => (
            <Stat key={label} value={n} label={label} />
          ))}
        </div>

        <section className="flex flex-col gap-3">
          <div className="flex items-center justify-between">
            <h2 className="font-display text-2xl ch-head tracking-tight">{t('house.arrivalsToday')}</h2>
            {d.arrivals.length > 0 ? (
              <Button size="sm" onClick={onScan}>
                {t('house.scan')}
              </Button>
            ) : null}
          </div>
          {d.arrivals.length === 0 ? (
            <p className="text-sm text-fg-muted">{t('house.noArrivals')}</p>
          ) : (
            <Card tone="list" padding="none">
              {d.arrivals.map((c) => (
                <ListRow
                  key={c.id}
                  title={c.creator.name ?? ''}
                  subtitle={`${c.offer.title} · ${c.slot ? formatSlot(c.slot.starts_at) : ''}`}
                  leading={<Avatar name={c.creator.name ?? ''} src={c.creator.image_url ?? undefined} />}
                  onClick={() => onOpenRequest(c.code)}
                />
              ))}
            </Card>
          )}
        </section>

        <section className="flex flex-col gap-3">
          <div className="flex items-center justify-between">
            <h2 className="font-display text-2xl ch-head tracking-tight">{t('house.requestsWaiting')}</h2>
            <button type="button" onClick={onSeeRequests} className="ch-caps text-xs text-accent outline-focus focus-visible:outline-2">
              {t('house.seeAll')}
            </button>
          </div>
          {d.requests.length === 0 ? (
            <Card padding="none">
              <EmptyState icon="check" title={t('house.allClear')} body="" />
            </Card>
          ) : (
            <Card tone="list" padding="none">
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
