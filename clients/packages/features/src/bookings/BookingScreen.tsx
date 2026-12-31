import { t } from '@collabhub/i18n';
import { Avatar, Banner, BarButton, Button, Card, Column, Columns, FactTile, FactTiles, FoldRows, Icon, Rating, PageHeader, PersonLine, Pill, Sheet, TextArea, useToast, usePhone, useWide, SkeletonDetail, type FoldRow } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { CreateTile, ReceiveTile, RemoteTile, WhatToShow, WhenTile, WhereTile, rewardFits } from '../facts';
import { Problem } from '../Problem';
import { Similar } from '../discover/Similar';
import { useInbox } from '../inbox/queries';
import { PhotoCardTop, usePhotoTop, type PhotoTopProps } from '../photo/PhotoTop';
import { audienceLine, formatDay, formatSlot, isPlatform, platformName, slotLine, statusLabel, statusTone, whoseLine } from '../format';
import { StandingSeal, isTop } from '../standing';
import { RewardsList, rewardsLine } from '../rewards';
import { BookingQuestions, RatingCard, RescheduleCard } from './BookingExtras';
import { CalendarButton } from './CalendarSheet';
import { DeliverSheet, DeliveryCard } from './Delivery';
import { GiftCard } from './GiftParts';
import { useAction, useCollabPost, useCollaboration } from './queries';

/** Nothing more happens to these: the conversation is the last thing on their page (user decision 2026-12-30). */
const OVER = ['completed', 'declined', 'expired', 'cancelled', 'no_show', 'not_delivered'];

/**
 * A booking, for both sides (user decision 2026-12-30, picture 2A): the title, the
 * date and the status on the photo, then who it is with, what there is to do, and the
 * same four answers as on the invitation.
 */
export function BookingScreen({ code, onBack, onPass, onOpenProfile, onConversation, onOpenInvitation }: { code: string; onBack: () => void; onPass: () => void; onOpenProfile?: (username: string) => void; onConversation?: () => void; /** Creators: another invitation, when this one came to nothing. */ onOpenInvitation?: (code: string) => void }) {
  const query = useCollaboration(code);
  const cancel = useAction(code, 'cancel');
  const accept = useAction(code, 'accept');
  const decline = useAction(code, 'decline');
  const complete = useAction(code, 'complete');
  const requestChanges = useCollabPost<{ note: string }>(code, 'changes');
  const startConversation = useCollabPost(code, 'conversation');
  const start = useCollabPost(code, 'start');
  const unread = (useInbox().data ?? []).find((row) => row.code === code)?.unread ?? 0;
  const toast = useToast();
  const wide = useWide();
  const phone = usePhone();
  const [ask, setAsk] = useState<'cancel' | 'complete' | 'changes' | null>(null);
  const [delivering, setDelivering] = useState(false);
  const [changes, setChanges] = useState('');

  // A button in the list opened it for this.
  const show = new URLSearchParams(window.location.search).get('show');
  const c = query.data;
  const ready = c !== undefined;
  useEffect(() => {
    if (!ready || !show) return;
    // Once: a reload or Back must not do it again.
    window.history.replaceState(window.history.state, '', window.location.pathname);
    if (show === 'deliver') setDelivering(true);
    else document.getElementById(`booking-${show}`)?.scrollIntoView({ block: 'center' });
  }, [ready, show]);
  // Whatever the conversation shows leads there, a no and a cancellation too (user decisions 2026-12-30 and 31).
  const posted = () => onConversation?.();
  const images = c?.offer.images.length ? c.offer.images : c?.offer.cover_url ? [c.offer.cover_url] : [];
  const top: PhotoTopProps = {
    images,
    eyebrow: c ? whoseLine(c.brand.name, c.offer.collaboration_type) : null,
    facts: !c ? [] : [
      c.gift ? { icon: 'gift', text: c.gift.label } : { icon: 'calendar', wide: true, text: c.slot ? slotLine(c.slot) : t('bookings.tbc') },
      ...(c.remote ? [{ icon: 'route' as const, text: t('locations.remote') }] : c.location ? [{ icon: 'pin' as const, text: c.location.label }] : []),
      ...(c.gift ? [] : [{ icon: 'gift' as const, text: rewardsLine(c.offer.rewards) }]),
    ],
    title: c?.offer.title ?? '',
    detail: !c ? null : c.gift ? c.gift.label : c.slot ? slotLine(c.slot) : t('bookings.tbc'),
    // A small tag, so it has its colour (user decision 2026-12-30).
    tag: c ? <Pill state={statusTone(c.status)}>{statusLabel(c.status)}</Pill> : null,
  };
  const { photo, hero } = usePhotoTop(top);

  if (query.isPending) return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader loading title={t('app.loading')} onBack={onBack} backLabel={t('common.back')} />
      <div className="px-5 md:px-8"><SkeletonDetail person /></div>
    </div>
  );
  if (query.isError || !c) return <div className="p-5"><Banner>{errorMessage(query.error)}</Banner></div>;

  const actions: string[] = c.available_actions;
  const brandSide = c.my_role === 'brand';
  const over = OVER.includes(c.status);
  const other = (brandSide ? c.creator.name : c.brand.name) ?? '';
  const first = brandSide ? other.split(' ')[0]! : other;
  const failure = [cancel, accept, decline, complete, start, startConversation].find((m) => m.isError)?.error;
  const username = brandSide ? c.creator.handle : c.brand.username;
  const open = onOpenProfile && username ? () => onOpenProfile(username) : undefined;

  // The other side stands the same on every opened page: a plain line under the photo (user decision 2026-12-30).
  const person = brandSide ? (
    <PersonLine
      photo={<Avatar size="sm" name={other} src={c.creator.image_url ?? undefined} elite={isTop(c.creator.badge)} />}
      name={other}
      detail={
        <>
          {audienceLine(c.creator.followers)}
          {c.creator.platforms.map((x) => String(x)).filter(isPlatform).map((x) => (
            <Icon key={x} name={x} size="sm" label={platformName(x)} className="ml-2 inline-block align-middle" />
          ))}
        </>
      }
      onOpen={open}
      end={<StandingSeal badge={c.creator.badge} />}
    />
  ) : (
    <PersonLine
      photo={<Avatar size="sm" name={other} src={c.brand.image_url ?? undefined} />}
      name={other}
      onOpen={open}
      end={c.brand.rating ? <Rating value={c.brand.rating} /> : null}
    />
  );

  // What it was opened for, right below who it is with; on a desktop under the photo.
  const main = [
    actions.includes('pass') ? (
      <Button key="pass" onClick={onPass}>
        <Icon name="card" size="sm" />
        {t('bookings.showCard')}
      </Button>
    ) : null,
    // In place of the card, with a brand that has no place of its own.
    actions.includes('start') ? (
      <Button key="start" disabled={start.isPending} onClick={() => start.mutate(undefined, { onSuccess: () => { toast.show(t('bookings.started')); posted(); } })}>
        <Icon name="play" size="sm" />
        {t('bookings.start')}
      </Button>
    ) : null,
    actions.includes('accept') ? (
      <Button key="accept" onClick={() => accept.mutate(undefined, { onSuccess: posted })} disabled={accept.isPending}>{t('bookings.accept')}</Button>
    ) : null,
    actions.includes('decline') ? (
      <Button key="decline" variant="secondary" onClick={() => decline.mutate(undefined, { onSuccess: posted })} disabled={decline.isPending}>{t('bookings.decline')}</Button>
    ) : null,
    actions.includes('deliver') ? (
      <Button key="deliver" onClick={() => setDelivering(true)}>
        <Icon name="send" size="sm" />
        {c.changes?.open ? t('bookings.resubmit') : t('bookings.deliver')}
      </Button>
    ) : null,
    // At any time from the check-in on (user decision 2026-12-30).
    actions.includes('complete') ? (
      <Button key="complete" variant={c.status === 'delivered' ? 'primary' : 'secondary'} disabled={complete.isPending} onClick={() => (c.status === 'delivered' ? complete.mutate(undefined, { onSuccess: () => { toast.show(t('bookings.completedToast')); posted(); } }) : setAsk('complete'))}>
        <Icon name="check" size="sm" />
        {t(c.status === 'delivered' && c.content_approval ? 'bookings.completeDelivered' : 'bookings.complete')}
      </Button>
    ) : null,
    actions.includes('request_changes') ? (
      <Button key="changes" variant="secondary" onClick={() => setAsk('changes')}>{t(c.content_approval ? 'bookings.requestChanges' : 'bookings.missing')}</Button>
    ) : null,
    // Over, and the brand lets creators come again (user decision 2026-12-31).
    c.may_ask_again && onOpenInvitation ? (
      <Button key="again" onClick={() => onOpenInvitation(c.offer.code)}>{t('bookings.askAgain')}</Button>
    ) : null,
  ].filter(Boolean);
  const buttons = main.length ? (
    <div className="flex flex-col gap-2.5">
      <div className="flex flex-wrap gap-3 [&>button]:grow [&>button]:basis-0 [&>button]:justify-center [&>button]:whitespace-nowrap">{main}</div>
      {c.answer_by ? <p className="text-center text-sm text-fg-muted">{t(actions.includes('accept') ? 'bookings.answerUntil' : 'bookings.answeredBy', { date: formatSlot(c.answer_by) })}</p> : null}
    </div>
  ) : c.answer_by ? <p className="text-center text-sm text-fg-muted">{t('bookings.answeredBy', { date: formatSlot(c.answer_by) })}</p> : null;

  const due = c.deliver_by && !c.deliver_flexible ? t('facts.by', { date: formatDay(c.deliver_by) }) : null;
  const tiles = (
    <FactTiles>
      {c.gift ? (
        <FactTile icon="gift" label={t(brandSide ? 'facts.howItReachesThem' : 'facts.howItReaches')} value={c.gift.label} />
      ) : (
        <WhenTile slot={c.slot} people={c.party_size} action={c.calendar ? <CalendarButton calendar={c.calendar} /> : undefined} />
      )}
      {c.remote ? <RemoteTile /> : c.location ? <WhereTile place={c.location} /> : null}
      <ReceiveTile rewards={c.offer.rewards} brand={brandSide} />
      <CreateTile of={c.offer} brand={brandSide} due={due} />
    </FactTiles>
  );

  const facts = (
    <>
      {/* What the page was opened for comes before the facts. */}
      <BookingQuestions c={c} onPosted={posted} />
      {c.walk_in && actions.includes('accept') ? <Banner tone="warning">{t('bookings.walkIn', { name: other })}</Banner> : null}
      {c.been_before && actions.includes('accept') ? <Banner tone="warning">{t('bookings.beenBefore', { name: other })}</Banner> : null}
      {c.asked_before ? <Banner tone="neutral">{t(`bookings.before.${c.asked_before}`, { name: other })}</Banner> : null}
      {/* The note that came with the request or the invitation: both sides see it. */}
      {c.intro_note ? (
        <Card padding="md" className="flex flex-col gap-2" role="group" aria-labelledby="booking-note">
          <h2 id="booking-note" className="ch-caps text-2xs text-fg-muted">{t('bookings.note', { name: (c.initiated_by === 'brand' ? c.brand.name : c.creator.name) ?? '' })}</h2>
          <p className="leading-relaxed whitespace-pre-line">{c.intro_note}</p>
        </Card>
      ) : null}
      {c.reschedule ? <RescheduleCard c={c} onPosted={posted} /> : null}
    </>
  );

  const details = (
    <>
      {c.changes?.open ? (
        <Banner tone="warning">
          <span className="block font-display">{brandSide ? t('bookings.changesSent') : t(c.content_approval ? 'bookings.changesAsked' : 'bookings.missingAsked', { brand: c.brand.name ?? '' })}</span>
          <span className="block whitespace-pre-line">{c.changes.note}</span>
        </Banner>
      ) : null}
      {brandSide ? null : <WhatToShow of={c.offer} />}
      {/* What the law asks of the creator, until the content is delivered (user decision 2026-12-25). */}
      {!brandSide && !c.gift && c.offer.collaboration_type !== 'attendance' && ['confirmed', 'checked_in'].includes(c.status) ? (
        <Card padding="md" className="flex gap-4">
          <Icon name="flag" size="sm" className="mt-1 shrink-0 text-accent" />
          <div className="flex flex-col gap-1">
            <h2 className="font-display text-lg">{t('bookings.adTitle')}</h2>
            <p className="text-sm leading-relaxed text-fg-muted">{t('bookings.adBody')}</p>
          </div>
        </Card>
      ) : null}
      <DeliveryCard c={c} />
      <RatingCard c={c} />
      {rewardFits(c.offer.rewards) ? null : <RewardsList rewards={c.offer.rewards} brand={c.brand.name ?? ''} title={brandSide ? t('facts.theyReceive') : undefined} />}
    </>
  );

  // Read as it stands, nothing to unfold (user decision 2026-12-30). A brand has what it asked for beside what was delivered, once there is something.
  const texts = (
    <>
      {brandSide && !c.delivery ? <WhatToShow of={c.offer} title={t('facts.whatYouAsked')} /> : null}
      {c.offer.description ? (
        <section className="flex flex-col gap-2">
          <h2 className="font-display text-xl ch-head tracking-tight">{t('facts.about')}</h2>
          <p className="leading-relaxed whitespace-pre-line text-fg-muted">{c.offer.description}</p>
        </section>
      ) : null}
    </>
  );

  const rows: FoldRow[] = [
    ...(c.checked_in_by ? [{ key: 'scanned', title: t('bookings.scannedBy'), value: c.checked_in_by }] : []),
  ];

  // Opens the thread for both sides before deciding (user decision 2026-12-18).
  const write = actions.includes('start_conversation') && onConversation ? () => startConversation.mutate(undefined, { onSuccess: () => onConversation() }) : undefined;
  // One's own question is taken back, a booking is cancelled.
  const cancelWord = t(['requested', 'waitlisted'].includes(c.status) ? 'bookings.withdraw' : 'bookings.cancel');
  // Buttons, never small links: in the right column on a desktop, at the foot of a phone's page (user decision 2026-12-30).
  const controls = (c.reschedule || !actions.includes('reschedule') || !c.reschedule_options.length) && !write && !actions.includes('cancel') ? null : (
    <div className="flex flex-col gap-3 [&>button]:w-full [&>button]:justify-center">
      {c.reschedule ? null : <RescheduleCard c={c} onPosted={posted} />}
      {write ? (
        <Button variant="secondary" disabled={startConversation.isPending} onClick={write}>
          <Icon name="chat" size="sm" />
          {t('bookings.writeFirst', { name: first })}
        </Button>
      ) : null}
      {actions.includes('cancel') ? (
        <Button variant="secondary" onClick={() => setAsk('cancel')}>
          <Icon name="close" size="sm" />
          {cancelWord}
        </Button>
      ) : null}
    </div>
  );

  const rest = (
    <>
      {texts}
      <FoldRows rows={rows} />
      {failure && !main.length ? <Problem error={failure} /> : null}
      {/* Nothing came of it: what else there is (user decision 2026-12-25). */}
      {!brandSide && onOpenInvitation && ['declined', 'expired'].includes(c.status) ? <Similar code={c.offer.code} onOpen={onOpenInvitation} /> : null}
      {wide ? null : controls}
      {over && onConversation ? (
        <div className="flex flex-col gap-2.5">
          <Button variant="secondary" onClick={onConversation}>
            <Icon name="chat" size="sm" />
            {t('bookings.openConversation')}
          </Button>
          {c.conversation_until ? <p className="text-center text-sm text-fg-muted">{t('bookings.conversationUntil', { date: formatDay(c.conversation_until) })}</p> : null}
        </div>
      ) : null}
    </>
  );

  const above = (
    <>
      {failure && main.length ? <Problem error={failure} /> : null}
      {buttons}
    </>
  );

  return (
    <div className="relative mx-auto max-w-6xl pb-10">
      {photo}
      <PageHeader
        title={c.offer.title}
        onBack={onBack}
        backLabel={t('common.back')}
        actions={!over && onConversation && !actions.includes('start_conversation') ? <BarButton icon="chat" label={unread ? t('bookings.conversationNew', { count: unread }) : t('bookings.conversation')} count={unread} onClick={onConversation} /> : undefined}
        hero={phone ? hero : <span aria-hidden="true" />}
      />
      {wide ? (
        <Columns layout="aside" gap="close" className="relative px-8">
          <Column>
            <PhotoCardTop {...top} />
            {above}
          </Column>
          <Column place="aside">
            {person}
            {facts}
            {tiles}
            <GiftCard c={c} onPosted={posted} />
            {controls}
          </Column>
          <Column place="rest">
            {details}
            {rest}
          </Column>
        </Columns>
      ) : (
        <div className="relative flex flex-col gap-5 px-5 md:px-8">
          {phone ? null : <PhotoCardTop {...top} />}
          {person}
          {facts}
          {above}
          {tiles}
          <GiftCard c={c} onPosted={posted} />
          {details}
          {rest}
        </div>
      )}

      <Sheet open={ask === 'cancel'} onOpenChange={(on) => !on && setAsk(null)} title={t('bookings.cancelConfirm')} closeLabel={t('common.close')}>
        {c.cancels_late ? <Banner className="mb-4">{t(brandSide ? 'bookings.cancelLateBrand' : 'bookings.cancelLate')}</Banner> : null}
        <div className="flex gap-3">
          <Button variant="secondary" onClick={() => setAsk(null)}>{t('bookings.cancelKeep')}</Button>
          <Button onClick={() => cancel.mutate(undefined, { onSuccess: () => { setAsk(null); posted(); } })} disabled={cancel.isPending}>{t('bookings.cancelDo')}</Button>
        </div>
      </Sheet>

      <Sheet open={ask === 'complete'} onOpenChange={(on) => !on && setAsk(null)} title={t('bookings.completeConfirm')} description={c.delivery ? undefined : t('bookings.completeBody', { name: other })} closeLabel={t('common.close')}>
        <Button size="lg" disabled={complete.isPending} onClick={() => complete.mutate(undefined, { onSuccess: () => { setAsk(null); toast.show(t('bookings.completedToast')); posted(); }, onError: (e) => toast.show(errorMessage(e), 'error') })}>{t('bookings.complete')}</Button>
      </Sheet>

      <DeliverSheet c={c} onPosted={posted} open={delivering} onOpenChange={setDelivering} />

      <Sheet open={ask === 'changes'} onOpenChange={(on) => !on && setAsk(null)} title={t(c.content_approval ? 'bookings.requestChanges' : 'bookings.missing')} closeLabel={t('common.close')}>
        <div className="flex flex-col gap-4">
          <p className="text-sm text-fg-muted">{t(c.content_approval ? 'bookings.requestChangesBody' : 'bookings.missingBody', { creator: c.creator.name ?? '' })}</p>
          <TextArea label={t(c.content_approval ? 'bookings.requestChangesNote' : 'bookings.missingNote')} value={changes} onChange={(e) => setChanges(e.target.value)} rows={4} minLength={3} maxLength={1000} />
          {requestChanges.isError ? <Banner>{errorMessage(requestChanges.error)}</Banner> : null}
          <Button
            size="lg"
            disabled={requestChanges.isPending || changes.trim().length < 3}
            onClick={() =>
              requestChanges.mutate(
                { note: changes.trim() },
                {
                  onSuccess: () => {
                    setAsk(null);
                    setChanges('');
                    toast.show(t('bookings.changesSentToast'));
                    posted();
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
