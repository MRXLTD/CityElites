import { t } from '@collabhub/i18n';
import { Banner, Button, Card, PageHeader, PhotoCard, Pill, Skeleton, Switch, TextField } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { formatSlot } from '../format';
import { valueLabel } from '../discover/DiscoverScreen';
import { useAddSlot, useHouseInvitation, useRemoveSlot, useSetStatus } from './queries';

export function HouseInvitationScreen({ id, onBack, onRequests }: { id: number; onBack: () => void; onRequests: () => void }) {
  const query = useHouseInvitation(id);
  const status = useSetStatus(id);
  const add = useAddSlot(id);
  const remove = useRemoveSlot();
  const [when, setWhen] = useState('');
  const [capacity, setCapacity] = useState('2');
  const [instant, setInstant] = useState(false);

  if (query.isPending) return <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>;
  if (query.isError) return <div className="p-5"><Banner>{errorMessage(query.error)}</Banner></div>;
  const inv = query.data;
  const failure = status.error ?? add.error ?? remove.error;
  const live = inv.status === 'active';

  return (
    <div className="mx-auto max-w-3xl pb-10">
      <PageHeader title={inv.title} onBack={onBack} backLabel={t('common.back')} actions={<Pill tone={live ? 'positive' : 'warning'}>{live ? t('invitations.live') : t('invitations.paused')}</Pill>} />
      <div className="flex flex-col gap-5 px-5">
        <PhotoCard src={inv.cover_url} title={inv.title} meta={<span>{valueLabel(inv.payment)}</span>} className="min-h-64" />
        <Card className="flex items-center justify-between gap-4">
          <div>
            <p className="text-sm font-semibold">{t('invitations.requestsCount', { count: inv.counts.requests })}</p>
            <p className="text-xs text-fg-muted">{t('invitations.bookedCount', { count: inv.counts.upcoming })}</p>
          </div>
          <Button size="sm" variant="secondary" onClick={onRequests}>
            {t('house.requestsTitle')}
          </Button>
        </Card>

        <div className="flex items-center gap-3 text-sm font-semibold">
          <Switch id="live-switch" checked={live} onCheckedChange={(v) => status.mutate(v ? 'active' : 'inactive')} label={t('invitations.live')} />
          <label htmlFor="live-switch">{live ? t('invitations.live') : t('invitations.paused')}</label>
        </div>
        {failure ? <Banner>{errorMessage(failure)}</Banner> : null}

        <section className="flex flex-col gap-3">
          <h2 className="font-display text-lg font-bold">{t('invitations.dates')}</h2>
          <Card padding="none" className="divide-y divide-border">
            {inv.slots.map((s) => (
              <div key={s.id} className="flex items-center justify-between gap-3 px-5 py-4 text-sm">
                <div>
                  <p className="font-semibold">{formatSlot(s.starts_at)}</p>
                  <p className="text-xs text-fg-muted">
                    {t('invitations.taken', { held: s.held, capacity: s.capacity })}
                    {s.pending > 0 ? ` · ${t('invitations.waiting', { count: s.pending })}` : ''}
                    {s.instant_book ? ` · ${t('invitations.instant')}` : ''}
                  </p>
                </div>
                <Button size="sm" variant="quiet" disabled={remove.isPending} onClick={() => remove.mutate(s.id)}>
                  {t('invitations.removeDate')}
                </Button>
              </div>
            ))}
          </Card>
          <div className="flex flex-col gap-3 rounded-lg bg-surface p-4 ring-1 ring-border">
            <TextField label={t('builder.date')} icon="calendar" type="datetime-local" value={when} onChange={(e) => setWhen(e.target.value)} />
            <TextField label={t('builder.places')} icon="user" type="number" min={1} value={capacity} onChange={(e) => setCapacity(e.target.value)} />
            <div className="flex items-center gap-3 text-sm font-semibold">
              <Switch id="instant-new" checked={instant} onCheckedChange={setInstant} label={t('builder.instantBook')} />
              <label htmlFor="instant-new">{t('builder.instantBook')}</label>
            </div>
            <Button
              disabled={!when || add.isPending}
              onClick={() =>
                add.mutate(
                  { starts_at: when, capacity: Number(capacity) || 1, party_size_max: inv.guests_allowed + 1, instant_book: instant },
                  { onSuccess: () => setWhen('') },
                )
              }
            >
              {t('invitations.addDate')}
            </Button>
          </div>
        </section>
      </div>
    </div>
  );
}
