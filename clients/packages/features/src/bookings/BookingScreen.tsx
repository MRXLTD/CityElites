import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Icon, PageHeader, Pill, Sheet, Skeleton, TextArea, TextField } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { eventLabel, formatSlot, statusLabel } from '../format';
import { RatingCard, RescheduleCard } from './BookingExtras';
import { useAction, useCollaboration, useDeliver } from './queries';

export function BookingScreen({ code, onBack, onPass, onOpenProfile }: { code: string; onBack: () => void; onPass: () => void; onOpenProfile?: (username: string) => void }) {
  const query = useCollaboration(code);
  const cancel = useAction(code, 'cancel');
  const accept = useAction(code, 'accept');
  const decline = useAction(code, 'decline');
  const approve = useAction(code, 'approve');
  const deliver = useDeliver(code);
  const [confirm, setConfirm] = useState(false);
  const [delivering, setDelivering] = useState(false);
  const [url, setUrl] = useState('');
  const [note, setNote] = useState('');

  if (query.isPending) return <div className="p-5"><Skeleton className="h-64 rounded-xl" /></div>;
  if (query.isError) return <div className="p-5"><Banner>{errorMessage(query.error)}</Banner></div>;

  const c = query.data;
  const actions = c.available_actions as string[];
  const other = (c.my_role === 'brand' ? c.creator.name : c.brand.name) ?? '';
  const failure = [cancel, accept, decline, approve, deliver].find((m) => m.isError)?.error;

  return (
    <div className="mx-auto max-w-3xl pb-10">
      <PageHeader title={c.offer.title} subtitle={other} onBack={onBack} backLabel={t('common.back')} actions={<Pill tone="accent">{statusLabel(c.status)}</Pill>} />
      <div className="flex flex-col gap-5 px-5 md:px-8">
        <Card tone="list" padding="none" className="text-sm">
          <Line label={t('bookings.when')} value={c.slot ? formatSlot(c.slot.starts_at) : t('bookings.tbc')} />
          {c.location ? <Line label={t('bookings.where')} value={c.location.address} /> : null}
          <Line label={t('invitation.guests')} value={t('bookings.party', { count: c.party_size })} />
        </Card>

        {(() => {
          const brandSide = c.my_role === 'brand';
          const name = (brandSide ? c.creator.name : c.brand.name) ?? '';
          const username = brandSide ? c.creator.handle : c.brand.username;
          const badge = brandSide ? c.creator.badge : null;
          return (
            <button
              type="button"
              disabled={!onOpenProfile || !username}
              onClick={() => onOpenProfile && username && onOpenProfile(username)}
              className="tap flex w-full items-center gap-4 rounded-lg bg-surface p-4 text-left ring-1 ring-border outline-focus transition-colors transition-base hover:bg-surface-raised focus-visible:outline-2"
            >
              <Avatar name={name} src={(brandSide ? c.creator.image_url : c.brand.image_url) ?? undefined} size="md" />
              <span className="min-w-0 flex-1">
                <span className="flex items-center gap-2">
                  <span className="truncate font-display text-lg">{name}</span>
                  {badge ? <Pill tone="accent">{badge.label}</Pill> : null}
                </span>
                {brandSide ? (
                  <span className="block text-sm text-fg-muted">
                    {t('house.followers', { count: c.creator.followers.toLocaleString('en-GB') })} · {c.creator.platforms.map(String).join(', ')}
                  </span>
                ) : username ? <span className="block text-sm text-fg-muted">@{username}</span> : null}
              </span>
              {onOpenProfile && username ? <Icon name="chevron" size="sm" className="text-fg-muted" /> : null}
            </button>
          );
        })()}
        {c.intro_note ? <Card padding="md" className="text-sm leading-relaxed">{c.intro_note}</Card> : null}

        {failure ? <Banner>{errorMessage(failure)}</Banner> : null}

        {c.reschedule ? <RescheduleCard c={c} /> : null}

        <div className="flex flex-wrap gap-3">
          {actions.includes('pass') ? <Button onClick={onPass}>{t('bookings.showPass')}</Button> : null}
          {actions.includes('accept') ? <Button onClick={() => accept.mutate()} disabled={accept.isPending}>{t('bookings.accept')}</Button> : null}
          {actions.includes('decline') ? <Button variant="secondary" onClick={() => decline.mutate()} disabled={decline.isPending}>{t('bookings.decline')}</Button> : null}
          {actions.includes('deliver') ? <Button onClick={() => setDelivering(true)}>{t('bookings.deliver')}</Button> : null}
          {actions.includes('approve') ? <Button onClick={() => approve.mutate()} disabled={approve.isPending}>{t('bookings.approve')}</Button> : null}
          {!c.reschedule ? <RescheduleCard c={c} /> : null}
          {actions.includes('cancel') ? <Button variant="quiet" onClick={() => setConfirm(true)}>{t('bookings.cancel')}</Button> : null}
        </div>

        <RatingCard c={c} />

        {c.events && c.events.length > 0 ? (
          <section>
            <h2 className="mb-3 font-display text-lg ch-head">{t('bookings.timeline')}</h2>
            <ol className="flex flex-col gap-3 border-l border-border-strong pl-5">
              {c.events.filter((e) => !['pass_issued', 'pass_burned', 'rated'].includes(e.type)).map((e, i) => (
                <li key={i} className="relative text-sm">
                  <span aria-hidden="true" className="absolute -left-6.5 top-1.5 size-2 rounded-pill bg-accent" />
                  <p className="font-display">{eventLabel(e.type)}</p>
                  <p className="text-xs text-fg-muted">{e.starts_at ? `${formatSlot(e.starts_at)} · ` : ''}{formatSlot(e.at)}</p>
                </li>
              ))}
            </ol>
          </section>
        ) : null}
      </div>

      <Sheet open={confirm} onOpenChange={setConfirm} title={t('bookings.cancelConfirm')} closeLabel={t('common.close')}>
        <div className="flex gap-3">
          <Button variant="secondary" onClick={() => setConfirm(false)}>{t('bookings.cancelKeep')}</Button>
          <Button onClick={() => cancel.mutate(undefined, { onSuccess: () => setConfirm(false) })} disabled={cancel.isPending}>{t('bookings.cancelDo')}</Button>
        </div>
      </Sheet>

      <Sheet open={delivering} onOpenChange={setDelivering} title={t('bookings.deliver')} closeLabel={t('common.close')}>
        <div className="flex flex-col gap-4">
          <TextField label={t('bookings.deliverUrl')} icon="link" type="url" value={url} onChange={(e) => setUrl(e.target.value)} />
          <TextArea label={t('bookings.deliverNote')} value={note} onChange={(e) => setNote(e.target.value)} rows={3} />
          <Button size="lg" disabled={deliver.isPending} onClick={() => deliver.mutate({ url: url || undefined, note: note || undefined }, { onSuccess: () => setDelivering(false) })}>
            {t('bookings.deliver')}
          </Button>
        </div>
      </Sheet>
    </div>
  );
}

function Line({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-center justify-between gap-4 px-4 py-3.5">
      <span className="text-fg-muted">{label}</span>
      <span className="text-right font-display">{value}</span>
    </div>
  );
}
