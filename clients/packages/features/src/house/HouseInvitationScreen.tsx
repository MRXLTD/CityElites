import { t } from '@collabhub/i18n';
import { Avatar, Banner, BarButton, Button, Card, ListRow, PageHeader, Pill, Skeleton, Switch, TextField, useToast } from '@collabhub/ui';
import { useState } from 'react';
import { EditInvitationSheet } from './EditInvitationSheet';
import { EditSlotSheet } from './EditSlotSheet';
import { errorMessage } from '../errors';
import { audienceLine, countLine, formatDays, formatSlot, formatTime, reuseLabel, shortCount, slotFields } from '../format';
import { StandingSeal, isTop } from '../standing';
import { ExtraCard, RewardsList, rewardsLine } from '../rewards';
import { useMe } from '../session';
import { Problem } from '../Problem';
import { GalleryEditor } from './GalleryEditor';
import { InstantBook, InstantFor } from './InstantBook';
import { TonightCard } from './TonightSheet';
import { useAddSlot, useCloseSlot, useHouseInvitation, useHouseOptions, useRemoveSlot, useSetStatus, useSetImages, useSuggestions, type HouseInvitation, type InstantStatus } from './queries';

export function HouseInvitationScreen({ code, onBack, onRequests, onRepeat, onOpenProfile }: { code: string; onBack: () => void; onRequests: () => void; onRepeat: () => void; onOpenProfile: (username: string) => void }) {
  const query = useHouseInvitation(code);
  const status = useSetStatus(code);
  const add = useAddSlot(code);
  const remove = useRemoveSlot();
  const close = useCloseSlot();
  const [when, setWhen] = useState('');
  const [at, setAt] = useState('');
  const [capacity, setCapacity] = useState('2');
  const [instant, setInstant] = useState(false);
  const [instantFor, setInstantFor] = useState<string | null>(null);
  const statuses = useHouseOptions().data?.statuses ?? [];
  const [editing, setEditing] = useState(false);
  const [slot, setSlot] = useState<HouseInvitation['slots'][number] | null>(null);
  const images = useSetImages(code);
  const me = useMe();
  const toast = useToast();
  const suggested = useSuggestions(code, query.data?.is_live === true);

  if (query.isPending) return <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>;
  if (query.isError) return <div className="p-5"><Banner>{errorMessage(query.error)}</Banner></div>;
  const inv = query.data;
  const failure = status.error ?? add.error ?? remove.error ?? close.error;
  const live = inv.status === 'active';

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('invitations.eyebrow')} title={inv.title} subtitle={rewardsLine(inv.rewards)} onBack={onBack} backLabel={t('common.back')} actions={
          <>
            <Pill size="bar" tone={live ? 'positive' : 'warning'}>{live ? t('invitations.live') : t('invitations.paused')}</Pill>
            <BarButton icon="pencil" label={t('builder.edit')} onClick={() => setEditing(true)} />
          </>
        }
      />
      <div className="flex flex-col gap-5 px-5 md:px-8">
        <GalleryEditor
          items={inv.images}
          busy={images.isPending}
          onChange={(next) =>
            images.mutate(
              next.map((p) => p.key),
              { onSuccess: () => toast.show(t('builder.saved')), onError: (e) => toast.show(errorMessage(e), 'error') },
            )
          }
        />
        {inv.description ? <p className="text-base leading-relaxed text-fg-muted">{inv.description}</p> : null}
        <Card className="flex items-center justify-between gap-4">
          <div>
            <p className="text-sm font-display">{countLine(inv.counts.requests, 'invitations.requestsCountOne', 'invitations.requestsCount', 'invitations.requestsNone')}</p>
            <p className="text-xs text-fg-muted">{countLine(inv.counts.upcoming, 'invitations.bookedOne', 'invitations.bookedCount', 'invitations.bookedNone')}</p>
          </div>
          <Button size="sm" variant="secondary" onClick={onRequests}>
            {t('house.requestsTitle')}
          </Button>
        </Card>

        <div className="flex items-center gap-3 text-sm font-display">
          <Switch id="live-switch" checked={live} onCheckedChange={(v) => status.mutate(v ? 'active' : 'inactive')} label={t('invitations.live')} />
          <label htmlFor="live-switch">{live ? t('invitations.live') : t('invitations.paused')}</label>
        </div>
        {failure ? <Problem error={failure} /> : null}

        {live ? <TonightCard inv={inv} /> : null}

        <section className="flex flex-col gap-3">
          <h2 className="font-display text-lg ch-head">{t('invitations.dates')}</h2>
          <Card tone="list" padding="none">
            {inv.slots.map((s) => (
              <div key={s.id} className="flex items-center justify-between gap-3 px-4 py-3.5 text-sm">
                <div>
                  <p className="font-display">{isTonight(s) ? `${t('invitations.tonight')} · ${formatTime(s.starts_at)}` : formatSlot(s.starts_at, s.any_time)}</p>
                  <p className="text-xs text-fg-muted">
                    {[
                      t('invitations.taken', { held: s.held, capacity: s.capacity }),
                      s.pending > 0 ? t('invitations.waiting', { count: s.pending }) : null,
                      s.instant_book && !s.tonight ? (s.instant_status ? t('invitations.instantFrom', { status: statuses.find((x) => x.status === s.instant_status)?.label ?? '' }) : t('invitations.instant')) : null,
                      s.location_id && inv.locations.length > 1 ? inv.locations.find((l) => l.id === s.location_id)?.label : null,
                      s.closed ? t('invitations.dateClosed') : null,
                    ]
                      .filter(Boolean)
                      .join(' · ')}
                  </p>
                </div>
                <span className="flex shrink-0 items-center gap-1">
                  {new Date(s.starts_at).getTime() > Date.now() ? (
                    <Button size="sm" variant="quiet" aria-label={t('invitations.editDateOf', { date: formatSlot(s.starts_at, s.any_time) })} onClick={() => setSlot(s)}>{t('invitations.edit')}</Button>
                  ) : null}
                  {new Date(s.starts_at).getTime() > Date.now() ? (
                    <Button size="sm" variant="quiet" aria-label={t(s.closed ? 'invitations.openDateOf' : 'invitations.closeDateOf', { date: formatSlot(s.starts_at, s.any_time) })} disabled={close.isPending} onClick={() => close.mutate({ id: s.id, closed: !s.closed })}>
                      {t(s.closed ? 'invitations.openDate' : 'invitations.closeDate')}
                    </Button>
                  ) : null}
                  {s.held + s.pending === 0 && inv.slots.length > 1 ? (
                    <Button size="sm" variant="quiet" aria-label={t('invitations.removeDateOf', { date: formatSlot(s.starts_at, s.any_time) })} disabled={remove.isPending} onClick={() => remove.mutate(s.id)}>
                      {t('invitations.removeDate')}
                    </Button>
                  ) : null}
                </span>
              </div>
            ))}
          </Card>
          <div className="flex flex-col gap-3 rounded-lg bg-surface p-4 ring-1 ring-border">
            <div className="grid gap-3 md:grid-cols-3">
              <TextField label={t('builder.date')} icon="calendar" type="date" value={when} onChange={(e) => setWhen(e.target.value)} />
              <TextField label={t('builder.time')} hint={t('builder.timeHint')} icon="time" type="time" value={at} onChange={(e) => setAt(e.target.value)} />
              <TextField label={t('builder.places')} icon="user" type="number" min={1} value={capacity} onChange={(e) => setCapacity(e.target.value)} />
            </div>
            <div className="text-sm font-display">
              <InstantBook id="instant-new" checked={instant} onChange={setInstant} />
            </div>
            <InstantFor on={instant} value={instantFor} onChange={setInstantFor} />
            <Button
              disabled={!when || add.isPending}
              onClick={() =>
                add.mutate(
                  { ...slotFields(when, at), capacity: Number(capacity) || 1, party_size_max: inv.guests_allowed + 1, instant_book: instant, instant_status: instant ? (instantFor as InstantStatus) : null },
                  { onSuccess: () => { setWhen(''); setAt(''); } },
                )
              }
            >
              {t('invitations.addDate')}
            </Button>
          </div>
        </section>

        {suggested.data?.length ? (
          <section className="flex flex-col gap-3">
            <div>
              <h2 className="font-display text-lg ch-head">{t('invitations.suggested')}</h2>
              <p className="text-sm text-fg-muted">{t('invitations.suggestedHint')}</p>
            </div>
            <Card tone="list" padding="none">
              {suggested.data.map((m) => (
                <ListRow key={m.code} title={m.name} subtitle={[m.city, m.niches[0]].filter(Boolean).join(' · ')} detail={m.trip ? t('trips.inCity', { city: m.trip.city, dates: formatDays(m.trip.starts_on, m.trip.ends_on) }) : audienceLine(m.audience)} leading={<Avatar name={m.name} src={m.image_url ?? undefined} elite={isTop(m.badge)} />} trailing={<StandingSeal badge={m.badge} />} onClick={() => onOpenProfile(m.username)} />
              ))}
            </Card>
          </section>
        ) : null}

        {/* What creators read, in their order: reach and guests, what they receive, the brief. */}
        <Card tone="list" padding="none" className="text-sm">
          {inv.min_status_label ? <Row label={t('invitation.openTo')} value={inv.min_status_label} /> : null}
          {inv.min_followers ? <Row label={t('invitation.reach')} value={t('invitation.reachValue', { count: shortCount(inv.min_followers) })} /> : null}
          <Row label={t('builder.guests')} value={inv.guests_allowed > 0 ? String(inv.guests_allowed) : t('invitations.noGuests')} />
          {inv.collaboration_type !== 'attendance' ? (
            <>
              <Row label={t('bookings.deliverWithin')} value={t('bookings.deliverDays', { count: inv.deliver_days })} />
              <Row label={t('bookings.reuse')} value={reuseLabel(inv.content_reuse, true)} />
            </>
          ) : null}
        </Card>
        <RewardsList rewards={inv.rewards} brand={me.data?.display_name ?? ''} title={t('builder.rewards')} />
        {inv.extra ? <ExtraCard extra={inv.extra} /> : null}
        {inv.brief ? (
          <section className="flex flex-col gap-2">
            <h2 className="ch-caps text-xs text-fg-muted">{t('builder.brief')}</h2>
            <p className="whitespace-pre-line leading-relaxed">{inv.brief}</p>
          </section>
        ) : null}
        <Button size="lg" variant="secondary" onClick={onRepeat}>
          {t('builder.repeat')}
        </Button>
      </div>
      <EditSlotSheet slot={slot} onClose={() => setSlot(null)} />
      <EditInvitationSheet inv={inv} open={editing} onOpenChange={setEditing} />
    </div>
  );
}

/** A place for tonight, as long as it is that day. */
const isTonight = (s: HouseInvitation['slots'][number]) => s.tonight && new Date(s.starts_at).toDateString() === new Date().toDateString();

function Row({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-center justify-between gap-4 px-4 py-3.5">
      <span className="text-fg-muted">{label}</span>
      <span className="text-right font-display">{value}</span>
    </div>
  );
}
