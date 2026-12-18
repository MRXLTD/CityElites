import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Icon, PageHeader, Pill, Sheet, Skeleton, TextArea, TextField, useToast } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { eventLabel, formatSlot, isPlatform, platformName, statusLabel } from '../format';
import { StandingSeal } from '../standing';
import { RatingCard, RescheduleCard } from './BookingExtras';
import { PinAction } from './PinAction';
import { useAction, useCollabPost, useCollaboration, useDeliver } from './queries';

export function BookingScreen({ code, onBack, onPass, onOpenProfile, onConversation }: { code: string; onBack: () => void; onPass: () => void; onOpenProfile?: (username: string) => void; onConversation?: () => void }) {
  const query = useCollaboration(code);
  const cancel = useAction(code, 'cancel');
  const accept = useAction(code, 'accept');
  const decline = useAction(code, 'decline');
  const approve = useAction(code, 'approve');
  const deliver = useDeliver(code);
  const requestChanges = useCollabPost<{ note: string }>(code, 'changes');
  const startConversation = useCollabPost(code, 'conversation');
  const toast = useToast();
  const [confirm, setConfirm] = useState(false);
  const [delivering, setDelivering] = useState(false);
  const [sendingBack, setSendingBack] = useState(false);
  const [url, setUrl] = useState('');
  const [note, setNote] = useState('');
  const [changes, setChanges] = useState('');

  if (query.isPending) return <div className="p-5"><Skeleton className="h-64 rounded-xl" /></div>;
  if (query.isError) return <div className="p-5"><Banner>{errorMessage(query.error)}</Banner></div>;

  const c = query.data;
  const actions = c.available_actions as string[];
  const other = (c.my_role === 'brand' ? c.creator.name : c.brand.name) ?? '';
  const failure = [cancel, accept, decline, approve, startConversation].find((m) => m.isError)?.error;

  return (
    <div className="mx-auto max-w-4xl pb-10">
      <PageHeader title={c.offer.title} subtitle={other} onBack={onBack} backLabel={t('common.back')} actions={<Pill tone="accent" size="bar">{statusLabel(c.status)}</Pill>} />
      <div className="flex flex-col gap-5 px-5 md:px-8">
        <Card tone="list" padding="none" className="text-sm">
          <Line label={t('bookings.when')} value={c.slot ? formatSlot(c.slot.starts_at, c.slot.any_time) : t('bookings.tbc')} />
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
                  <StandingSeal badge={badge} />
                </span>
                {brandSide ? (
                  <span className="block text-sm text-fg-muted">
                    {t('house.followers', { count: c.creator.followers.toLocaleString('en-GB') })}
                    {c.creator.platforms.map((x) => String(x)).filter(isPlatform).map((x) => (
                      <Icon key={x} name={x} size="sm" label={platformName(x)} className="ml-2 inline-block align-middle" />
                    ))}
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

        {c.changes?.open ? (
          <Banner tone="accent">
            <span className="block font-display">{c.my_role === 'brand' ? t('bookings.changesSent') : t('bookings.changesAsked', { brand: c.brand.name ?? '' })}</span>
            <span className="block whitespace-pre-line">{c.changes.note}</span>
          </Banner>
        ) : null}

        {c.delivery ? (
          <section aria-labelledby="booking-delivery" className="flex flex-col gap-3">
            <h2 id="booking-delivery" className="ch-caps text-xs text-fg-muted">
              {c.changes?.open ? t('bookings.deliveryPrevious') : t('bookings.delivery')}
              {c.delivery.rounds > 1 ? ` · ${t('bookings.deliveryRound', { count: c.delivery.rounds })}` : ''}
            </h2>
            <Card padding="md" className="flex flex-col gap-2 text-sm">
              {c.delivery.url ? (
                <a href={c.delivery.url} target="_blank" rel="noopener noreferrer" className="flex items-center gap-2 font-display break-all text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
                  <Icon name="link" size="sm" />
                  {c.delivery.url}
                </a>
              ) : null}
              {c.delivery.note ? <p className="whitespace-pre-line leading-relaxed">{c.delivery.note}</p> : null}
              {c.my_role === 'brand' && actions.includes('approve') ? (
                <p className="text-xs text-fg-muted">{c.content_approval ? t('bookings.reviewAd') : t('bookings.reviewReview')}</p>
              ) : null}
            </Card>
          </section>
        ) : null}

        <div className="flex flex-wrap gap-3 [&>button]:grow [&>button]:justify-center">
          {actions.includes('pass') ? (
            <>
              <Button onClick={onPass}>
                <Icon name="card" size="sm" />
                {t('bookings.showCard')}
              </Button>
              <PinAction code={c.code} />
            </>
          ) : null}
          {actions.includes('accept') ? (
            <Button onClick={() => accept.mutate()} disabled={accept.isPending}>
              <Icon name="check" size="sm" />
              {t('bookings.accept')}
            </Button>
          ) : null}
          {actions.includes('start_conversation') ? (
            // Opens the thread for both sides before deciding (user decision 2026-12-18).
            <Button variant="secondary" onClick={() => startConversation.mutate(undefined, { onSuccess: () => onConversation?.() })} disabled={startConversation.isPending}>
              <Icon name="chat" size="sm" />
              {t('bookings.startConversation')}
            </Button>
          ) : null}
          {actions.includes('decline') ? (
            <Button variant="secondary" onClick={() => decline.mutate()} disabled={decline.isPending}>
              <Icon name="close" size="sm" />
              {t('bookings.decline')}
            </Button>
          ) : null}
          {actions.includes('deliver') ? (
            <Button
              onClick={() => {
                setUrl(c.delivery?.url ?? '');
                setNote(c.delivery?.note ?? '');
                setDelivering(true);
              }}
            >
              <Icon name="send" size="sm" />
              {c.changes?.open ? t('bookings.resubmit') : t('bookings.deliver')}
            </Button>
          ) : null}
          {actions.includes('approve') ? (
            <Button onClick={() => approve.mutate()} disabled={approve.isPending}>
              <Icon name="check" size="sm" />
              {t('bookings.approve')}
            </Button>
          ) : null}
          {actions.includes('request_changes') ? (
            <Button variant="secondary" onClick={() => setSendingBack(true)}>
              <Icon name="pencil" size="sm" />
              {t('bookings.requestChanges')}
            </Button>
          ) : null}
          {onConversation ? (
            <Button variant="secondary" onClick={onConversation}>
              <Icon name="chat" size="sm" />
              {t('bookings.conversation')}
            </Button>
          ) : null}
          {!c.reschedule ? <RescheduleCard c={c} /> : null}
          {actions.includes('cancel') ? (
            <Button variant="quiet" onClick={() => setConfirm(true)}>
              <Icon name="close" size="sm" />
              {t('bookings.cancel')}
            </Button>
          ) : null}
        </div>

        <RatingCard c={c} />

        {c.events && c.events.length > 0 ? (
          <section>
            <h2 className="mb-3 font-display text-lg ch-head">{t('bookings.timeline')}</h2>
            <ol className="flex flex-col gap-3 border-l border-border-strong pl-5">
              {c.events.filter((e) => !['pass_issued', 'pass_burned', 'rated'].includes(e.type)).map((e, i) => (
                <li key={i} className="relative text-sm">
                  <span aria-hidden="true" className="absolute -left-6.5 top-1.5 size-2 rounded-round bg-accent" />
                  <p className="font-display">{eventLabel(e.type)}</p>
                  {e.note ? <p className="mt-0.5 whitespace-pre-line text-fg-muted">“{e.note}”</p> : null}
                  <p className="text-xs text-fg-muted">{e.starts_at ? `${formatSlot(e.starts_at, e.any_time)} · ` : ''}{formatSlot(e.at)}</p>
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

      <Sheet open={delivering} onOpenChange={setDelivering} title={c.changes?.open ? t('bookings.resubmit') : t('bookings.deliver')} closeLabel={t('common.close')}>
        <div className="flex flex-col gap-4">
          {c.changes?.open ? <Banner tone="accent">{c.changes.note}</Banner> : null}
          <TextField label={t('bookings.deliverUrl')} icon="link" type="url" value={url} onChange={(e) => setUrl(e.target.value)} />
          <TextArea label={t('bookings.deliverNote')} value={note} onChange={(e) => setNote(e.target.value)} rows={3} />
          {deliver.isError ? <Banner>{errorMessage(deliver.error)}</Banner> : null}
          <Button
            size="lg"
            disabled={deliver.isPending}
            onClick={() =>
              deliver.mutate(
                { url: url || undefined, note: note || undefined },
                {
                  onSuccess: () => {
                    setDelivering(false);
                    toast.show(t('bookings.delivered'));
                  },
                },
              )
            }
          >
            {c.changes?.open ? t('bookings.resubmit') : t('bookings.deliver')}
          </Button>
        </div>
      </Sheet>

      <Sheet open={sendingBack} onOpenChange={setSendingBack} title={t('bookings.requestChanges')} closeLabel={t('common.close')}>
        <div className="flex flex-col gap-4">
          <p className="text-sm text-fg-muted">{t('bookings.requestChangesBody', { creator: c.creator.name ?? '' })}</p>
          <TextArea label={t('bookings.requestChangesNote')} value={changes} onChange={(e) => setChanges(e.target.value)} rows={4} maxLength={1000} />
          {requestChanges.isError ? <Banner>{errorMessage(requestChanges.error)}</Banner> : null}
          <Button
            size="lg"
            disabled={requestChanges.isPending || changes.trim().length < 3}
            onClick={() =>
              requestChanges.mutate(
                { note: changes.trim() },
                {
                  onSuccess: () => {
                    setSendingBack(false);
                    setChanges('');
                    toast.show(t('bookings.changesSentToast'));
                  },
                },
              )
            }
          >
            {t('bookings.requestChangesSend')}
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
