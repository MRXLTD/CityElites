import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Cover, Icon, PageHeader, Pill, Sheet, Skeleton, Switch, TextArea, TextField, useToast } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { Problem } from '../Problem';
import { audienceLine, eventLabel, formatDay, formatSlot, isPlatform, platformName, reuseLabel, statusLabel } from '../format';
import { StandingSeal, isTop } from '../standing';
import { RewardsList } from '../rewards';
import { BookingQuestions, RatingCard, RescheduleCard } from './BookingExtras';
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
  const [labelled, setLabelled] = useState(false);
  const [changes, setChanges] = useState('');

  if (query.isPending) return <div className="p-5"><Skeleton className="h-64 rounded-xl" /></div>;
  if (query.isError) return <div className="p-5"><Banner>{errorMessage(query.error)}</Banner></div>;

  const c = query.data;
  const actions = c.available_actions as string[];
  const brandSide = c.my_role === 'brand';
  const other = (brandSide ? c.creator.name : c.brand.name) ?? '';
  const failure = [cancel, accept, decline, approve, startConversation].find((m) => m.isError)?.error;

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader title={c.offer.title} eyebrow={other} onBack={onBack} backLabel={t('common.back')} actions={<Pill tone={statusTone(c.status)} size="bar">{statusLabel(c.status)}</Pill>} />
      <div className="flex flex-col gap-5 px-5 md:px-8">
        {/* Laid out like the invitation it came from (user decision 2026-12-18). */}
        <Cover src={c.offer.cover_url} images={c.offer.images} label={c.offer.title} photoLabel={(n) => t('discover.photoN', { n })} />

        {/* What the page was opened for comes first. */}
        <BookingQuestions c={c} />

        <Card tone="list" padding="none" className="text-sm">
          <Line label={t('bookings.when')} value={c.slot ? formatSlot(c.slot.starts_at, c.slot.any_time) : t('bookings.tbc')} />
          {c.location ? (
            <Line
              label={t('bookings.where')}
              value={c.location.address}
              href={c.location.lat != null && c.location.lng != null ? `https://www.openstreetmap.org/?mlat=${c.location.lat}&mlon=${c.location.lng}#map=17/${c.location.lat}/${c.location.lng}` : undefined}
              hrefLabel={t('bookings.openMap')}
            />
          ) : null}
          <Line label={t('invitation.guests')} value={brandSide ? (c.party_size > 1 ? t('bookings.creatorPlus', { count: c.party_size - 1 }) : t('bookings.creatorAlone')) : c.party_size > 1 ? t('bookings.party', { count: c.party_size }) : t('bookings.justYou')} />
          {typeLabel(c.offer.collaboration_type) ? <Line label={t('bookings.type')} value={typeLabel(c.offer.collaboration_type)!} /> : null}
          {c.offer.collaboration_type !== 'attendance' ? <Line label={t('bookings.reuse')} value={reuseLabel(c.offer.content_reuse, brandSide)} /> : null}
          {brandSide && c.answer_by ? <Line label={t('bookings.answerBy')} value={formatSlot(c.answer_by)} /> : null}
          {c.deliver_by ? <Line label={t('bookings.deliverBy')} value={formatDay(c.deliver_by)} /> : c.status === 'confirmed' && c.offer.collaboration_type !== 'attendance' ? <Line label={t('bookings.deliverWithin')} value={t('bookings.deliverDays', { count: c.offer.deliver_days })} /> : null}
          {c.checked_in_by ? <Line label={t('bookings.scannedBy')} value={c.checked_in_by} /> : null}
        </Card>

        {(() => {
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
              <Avatar name={name} src={(brandSide ? c.creator.image_url : c.brand.image_url) ?? undefined} elite={isTop(badge)} />
              <span className="min-w-0 flex-1">
                <span className="flex items-center gap-2">
                  <span className="truncate font-display text-lg">{name}</span>
                  <StandingSeal badge={badge} />
                </span>
                {brandSide ? (
                  <span className="block text-sm text-fg-muted">
                    {audienceLine(c.creator.followers)}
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
        {/* The note that came with the request or the invitation: both sides see it. */}
        {c.intro_note ? (
          <section aria-labelledby="booking-note" className="flex flex-col gap-2">
            <h2 id="booking-note" className="ch-caps text-xs text-fg-muted">{t('bookings.note', { name: (c.initiated_by === 'brand' ? c.brand.name : c.creator.name) ?? '' })}</h2>
            <Card padding="md" className="text-sm leading-relaxed whitespace-pre-line">{c.intro_note}</Card>
          </section>
        ) : null}

        {c.been_before && actions.includes('accept') ? <Banner tone="accent">{t('bookings.beenBefore', { name: other })}</Banner> : null}
        {failure ? <Problem error={failure} /> : null}

        {c.reschedule ? <RescheduleCard c={c} /> : null}

        {c.changes?.open ? (
          <Banner tone="accent">
            <span className="block font-display">{c.my_role === 'brand' ? t('bookings.changesSent') : t(c.content_approval ? 'bookings.changesAsked' : 'bookings.missingAsked', { brand: c.brand.name ?? '' })}</span>
            <span className="block whitespace-pre-line">{c.changes.note}</span>
          </Banner>
        ) : null}

        {/* What the law asks of the creator, until the content is delivered (user decision 2026-12-25). */}
        {!brandSide && c.offer.collaboration_type !== 'attendance' && ['confirmed', 'checked_in'].includes(c.status) ? (
          <Card padding="md" className="flex gap-4">
            <Icon name="flag" size="sm" className="mt-1 shrink-0 text-accent" />
            <div className="flex flex-col gap-1">
              <h2 className="font-display text-lg">{t('bookings.adTitle')}</h2>
              <p className="text-sm leading-relaxed text-fg-muted">{t('bookings.adBody')}</p>
            </div>
          </Card>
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
              {c.delivery.ad_labelled && brandSide ? (
                <p className="flex items-center gap-2 text-fg-muted">
                  <Icon name="check" size="sm" className="text-accent" />
                  {t('bookings.adMarked', { name: other })}
                </p>
              ) : null}
              {c.my_role === 'brand' && c.status === 'delivered' ? (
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
            </>
          ) : null}
          {actions.includes('accept') ? (
            <Button onClick={() => accept.mutate()} disabled={accept.isPending}>
              <Icon name="check" size="sm" />
              {t('bookings.accept')}
            </Button>
          ) : null}
          {actions.includes('decline') ? (
            <Button variant="secondary" onClick={() => decline.mutate()} disabled={decline.isPending}>
              <Icon name="close" size="sm" />
              {t('bookings.decline')}
            </Button>
          ) : null}
          {actions.includes('start_conversation') ? (
            // Opens the thread for both sides before deciding (user decision 2026-12-18).
            <Button variant="secondary" onClick={() => startConversation.mutate(undefined, { onSuccess: () => onConversation?.() })} disabled={startConversation.isPending}>
              <Icon name="chat" size="sm" />
              {t('bookings.startConversation')}
            </Button>
          ) : null}
          {actions.includes('deliver') ? (
            <Button
              onClick={() => {
                setUrl(c.delivery?.url ?? '');
                setNote(c.delivery?.note ?? '');
                setLabelled(c.delivery?.ad_labelled ?? false);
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
              {t(c.content_approval ? 'bookings.requestChanges' : 'bookings.missing')}
            </Button>
          ) : null}
          {/* Nothing to open yet while the brand can still start it. */}
          {onConversation && !actions.includes('start_conversation') ? (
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

        {c.offer.description ? <p className="text-base leading-relaxed text-fg-muted">{c.offer.description}</p> : null}
        {c.offer.brief ? (
          <section className="flex flex-col gap-2">
            <h2 className="ch-caps text-xs text-fg-muted">{t('bookings.brief')}</h2>
            <p className="whitespace-pre-line leading-relaxed">{c.offer.brief}</p>
          </section>
        ) : null}
        <RewardsList rewards={c.offer.rewards} brand={c.brand.name ?? ''} title={brandSide ? t('builder.rewards') : undefined} />

        {/* The history stays on the brand's side only; creators see the booking as it is now. */}
        {brandSide && c.events && c.events.length > 0 ? (
          <section>
            <h2 className="mb-3 font-display text-lg ch-head">{t('bookings.timeline')}</h2>
            <ol className="flex flex-col gap-3 border-l border-border-strong pl-5">
              {c.events.filter((e) => !['pass_issued', 'pass_burned', 'rated'].includes(e.type)).map((e, i) => (
                <li key={i} className="relative text-sm">
                  <span aria-hidden="true" className="absolute -left-6.5 top-1.5 size-2 rounded-round bg-accent" />
                  <p className="font-display">{eventLabel(e.type)}</p>
                  {e.note ? <p className="mt-0.5 whitespace-pre-line text-fg-muted">“{e.note}”</p> : null}
                  <p className="text-xs text-fg-muted">{[e.starts_at ? formatSlot(e.starts_at, e.any_time) : null, formatSlot(e.at), e.by].filter(Boolean).join(' · ')}</p>
                </li>
              ))}
            </ol>
          </section>
        ) : null}
      </div>

      <Sheet open={confirm} onOpenChange={setConfirm} title={t('bookings.cancelConfirm')} closeLabel={t('common.close')}>
        {c.cancels_late ? <Banner className="mb-4">{t(brandSide ? 'bookings.cancelLateBrand' : 'bookings.cancelLate')}</Banner> : null}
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
          <div className="flex items-center gap-4 rounded-md bg-surface px-4 py-3.5 ring-1 ring-inset ring-border">
            <label htmlFor="ad-labelled" className="min-w-0 flex-1">
              <span className="block font-display text-base">{t('bookings.adTick')}</span>
              <span className="mt-0.5 block text-sm text-fg-muted">{t('bookings.adTickHint')}</span>
            </label>
            <Switch id="ad-labelled" label={t('bookings.adTick')} checked={labelled} onCheckedChange={setLabelled} />
          </div>
          {deliver.isError ? <Banner>{errorMessage(deliver.error)}</Banner> : null}
          <Button
            size="lg"
            disabled={deliver.isPending || !labelled}
            onClick={() =>
              deliver.mutate(
                { url: url || undefined, note: note || undefined, ad_labelled: true },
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

      <Sheet open={sendingBack} onOpenChange={setSendingBack} title={t(c.content_approval ? 'bookings.requestChanges' : 'bookings.missing')} closeLabel={t('common.close')}>
        <div className="flex flex-col gap-4">
          <p className="text-sm text-fg-muted">{t(c.content_approval ? 'bookings.requestChangesBody' : 'bookings.missingBody', { creator: c.creator.name ?? '' })}</p>
          <TextArea label={t(c.content_approval ? 'bookings.requestChangesNote' : 'bookings.missingNote')} value={changes} onChange={(e) => setChanges(e.target.value)} rows={4} maxLength={1000} />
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

function Line({ label, value, href, hrefLabel }: { label: string; value: string; href?: string; hrefLabel?: string }) {
  return (
    <div className="flex items-center justify-between gap-4 px-4 py-3.5">
      <span className="text-fg-muted">{label}</span>
      {href ? (
        <a href={href} target="_blank" rel="noopener noreferrer" title={hrefLabel} className="text-right font-display text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
          {value}
        </a>
      ) : (
        <span className="text-right font-display">{value}</span>
      )}
    </div>
  );
}

const typeLabel = (type: string | null | undefined): string | null =>
  type === 'review' ? t('builder.typeReview') : type === 'advertisement' ? t('builder.typeAd') : type === 'attendance' ? t('builder.typeAttendance') : null;

const statusTone = (s: string) => (['confirmed', 'completed', 'checked_in'].includes(s) ? 'positive' : ['declined', 'cancelled', 'no_show', 'not_delivered', 'expired'].includes(s) ? 'negative' : 'accent');
