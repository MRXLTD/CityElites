import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, Card, Icon, PageHeader, Pill, Skeleton, Switch, TextField, Cover, useToast } from '@collabhub/ui';
import { useRef, useState } from 'react';
import { EditInvitationSheet } from './EditInvitationSheet';
import { errorMessage } from '../errors';
import { formatSlot } from '../format';
import { valueLabel } from '../discover/DiscoverScreen';
import { useAddSlot, useHouseInvitation, useRemoveSlot, useSetStatus, useUploadCover } from './queries';

export function HouseInvitationScreen({ code, onBack, onRequests }: { code: string; onBack: () => void; onRequests: () => void }) {
  const query = useHouseInvitation(code);
  const status = useSetStatus(code);
  const add = useAddSlot(code);
  const remove = useRemoveSlot();
  const [when, setWhen] = useState('');
  const [capacity, setCapacity] = useState('2');
  const [instant, setInstant] = useState(false);
  const [editing, setEditing] = useState(false);
  const cover = useUploadCover(code);
  const coverInput = useRef<HTMLInputElement>(null);
  const toast = useToast();

  if (query.isPending) return <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>;
  if (query.isError) return <div className="p-5"><Banner>{errorMessage(query.error)}</Banner></div>;
  const inv = query.data;
  const failure = status.error ?? add.error ?? remove.error;
  const live = inv.status === 'active';

  return (
    <div className="mx-auto max-w-3xl pb-10">
      <PageHeader title={inv.title} subtitle={valueLabel(inv.payment)} onBack={onBack} backLabel={t('common.back')} actions={
          <>
            <Pill tone={live ? 'positive' : 'warning'}>{live ? t('invitations.live') : t('invitations.paused')}</Pill>
            <BarButton icon="gear" label={t('builder.edit')} onClick={() => setEditing(true)} />
          </>
        }
      />
      <div className="flex flex-col gap-5 px-5 md:px-8">
        <div className="relative">
          <Cover src={inv.cover_url} />
          <input
            ref={coverInput}
            type="file"
            accept="image/*"
            className="sr-only"
            aria-label={t('builder.changeCover')}
            onChange={(e) => {
              const file = e.target.files?.[0];
              if (file) cover.mutate(file, { onSuccess: () => toast.show(t('builder.saved')), onError: (er) => toast.show(errorMessage(er), 'error') });
              e.target.value = '';
            }}
          />
          <Button size="sm" variant="quiet" className="absolute bottom-3 right-3 shadow-md" disabled={cover.isPending} onClick={() => coverInput.current?.click()}>
            <Icon name="plus" size="sm" />
            {t('builder.changeCover')}
          </Button>
        </div>
        {inv.description ? <p className="text-base leading-relaxed text-fg-muted">{inv.description}</p> : null}
        <Card className="flex items-center justify-between gap-4">
          <div>
            <p className="text-sm font-display">{t('invitations.requestsCount', { count: inv.counts.requests })}</p>
            <p className="text-xs text-fg-muted">{t('invitations.bookedCount', { count: inv.counts.upcoming })}</p>
          </div>
          <Button size="sm" variant="secondary" onClick={onRequests}>
            {t('house.requestsTitle')}
          </Button>
        </Card>

        <div className="flex items-center gap-3 text-sm font-display">
          <Switch id="live-switch" checked={live} onCheckedChange={(v) => status.mutate(v ? 'active' : 'inactive')} label={t('invitations.live')} />
          <label htmlFor="live-switch">{live ? t('invitations.live') : t('invitations.paused')}</label>
        </div>
        {failure ? <Banner>{errorMessage(failure)}</Banner> : null}

        <section className="flex flex-col gap-3">
          <h2 className="font-display text-lg ch-head">{t('invitations.dates')}</h2>
          <Card tone="list" padding="none">
            {inv.slots.map((s) => (
              <div key={s.id} className="flex items-center justify-between gap-3 px-4 py-3.5 text-sm">
                <div>
                  <p className="font-display">{formatSlot(s.starts_at)}</p>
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
            <div className="flex items-center gap-3 text-sm font-display">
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
      <EditInvitationSheet inv={inv} open={editing} onOpenChange={setEditing} />
    </div>
  );
}
