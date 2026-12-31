import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Column, Columns, FactTile, FactTiles, FoldRows, Icon, PersonLine, Rating, Pill, QuietLink, Sheet, Stepper, TextArea, useToast, useWide, SkeletonDetail, type FoldRow } from '@collabhub/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { typeIcons } from '../typeIcons';
import { AddressLink, CreateTile, PlaceCard, ReceiveTile, RemoteTile, WhatToShow, rewardFits } from '../facts';
import { formatDay, formatSlot, slotTime, statusLabel, statusTone, whoseLine } from '../format';
import { SaveButton } from '../house/SaveButton';
import { PhotoCardTop } from '../photo/PhotoTop';
import { RewardsList } from '../rewards';
import { mainFacts, tagOf } from './invitationTag';
import { ReportSheet } from '../trust/ReportSheet';
import { useInvitation, useSavedBrands } from './queries';
import { Similar } from './Similar';

/**
 * One invitation and the request form: the drawer that opens over Discover
 * (on a desktop a window with two columns). Its photo is a card with the title and
 * the tag on it, then the same four answers as on a booking (user decisions 2026-12-30).
 */
export function InvitationScreen({ code, onBack, onBooked, onAsked, onOpenBrand, onOpenOther }: { code: string; onBack: () => void; /** To the booking there is. */ onBooked: (collaborationCode: string) => void; /** Just asked or booked: to its conversation (user decision 2026-12-31). */ onAsked: (collaborationCode: string) => void; onOpenBrand?: (username: string) => void; /** Another invitation, from "You might also like". */ onOpenOther?: (code: string) => void }) {
  const api = useApi();
  const toast = useToast();
  const qc = useQueryClient();
  const query = useInvitation(code);
  const saved = useSavedBrands().data;
  const [slotId, setSlotId] = useState<number | null>(null);
  const [party, setParty] = useState(1);
  const [locationId, setLocationId] = useState<number | null>(null);
  const [note, setNote] = useState('');
  const [reporting, setReporting] = useState(false);

  // A single date is chosen for you (user decision 2026-12-19).
  const chosen = slotId ?? (query.data?.slots.length === 1 ? query.data.slots[0]!.id : null);
  const slot = query.data?.slots.find((s) => s.id === chosen);

  const request = useMutation({
    mutationFn: async () =>
      unwrap(
        await api.POST('/invitations/{offer}/requests', {
          params: { path: { offer: code } },
          body: { slot_id: chosen ?? undefined, party_size: party, note: note || undefined, location_id: locationId ?? undefined },
        }),
      ),
    onSuccess: (c) => {
      void qc.invalidateQueries({ queryKey: ['invitations'] });
      void qc.invalidateQueries({ queryKey: ['invitation', code] });
      void qc.invalidateQueries({ queryKey: ['collaborations'] });
      toast.show(t(c.status === 'confirmed' ? 'invitation.booked' : c.status === 'waitlisted' ? 'invitation.waitlisted' : 'invitation.requested'));
      void qc.invalidateQueries({ queryKey: ['inbox'] });
      onAsked(c.code);
    },
  });

  const beside = useWide();

  const wrap = (title: string, body: React.ReactNode, footer?: React.ReactNode) => (
    <Sheet open onOpenChange={(o) => !o && onBack()} title={title} closeLabel={t('common.close')} bare wide footer={footer}>
      {body}
    </Sheet>
  );

  if (query.isPending) return wrap(t('app.loading'), <div className="pt-1.5 lg:pt-5"><SkeletonDetail /></div>);
  if (query.isError) return wrap(t('app.loading'), <div className="px-5 pt-16 pb-8"><Banner tone="neutral">{errorMessage(query.error)}</Banner></div>);

  const inv = query.data;
  const gift = inv.gift;
  const maxParty = gift ? 1 : (slot?.party_size_max ?? inv.guests_allowed + 1);
  // By post or as a code it needs no place.
  // Of a brand without a place the server takes the nearest city by itself.
  const needsLocation = !inv.remote && inv.locations.length > 1 && (!gift || gift.by === 'pickup');
  const place = inv.remote ? undefined : inv.locations.length === 1 ? inv.locations[0]! : inv.locations.find((l) => l.id === locationId);
  const fits = inv.eligibility?.eligible ?? true;
  const may = !inv.opens_at && (inv.eligibility?.may_request ?? true);
  const canSubmit = (!inv.my_collaboration || inv.may_repeat) && slot !== undefined && (!needsLocation || locationId !== null) && may;
  // A full date has a waitlist; some are booked at once.
  const waits = slot?.remaining === 0;
  const atOnce = !waits && (gift ? gift.first_come : slot?.instant_book === true);
  const full = inv.slots.length > 0 && inv.slots.every((s) => s.remaining === 0);
  const over = ['declined', 'expired'].includes(inv.my_collaboration?.status ?? '');
  const answered = !!inv.my_collaboration && !inv.may_repeat;

  // Only the brand can ask them: no dates and no button that would lead nowhere.
  const closed = !fits && !inv.eligibility?.may_request;

  // The button says for which day.
  const day = slot && !gift ? formatDay(slot.starts_at, slot.any_time) : null;
  const words = waits
    ? t('invitation.waitlist')
    : gift
      ? t(atOnce ? 'invitation.getGift' : 'invitation.askGift')
      : day
        ? t(atOnce ? 'invitation.bookDay' : 'invitation.requestDay', { date: day })
        : t('invitation.request');
  const cta = closed || answered ? undefined : (
    <Button size="lg" disabled={!canSubmit || request.isPending} onClick={() => request.mutate()}>
      {request.isPending ? t(atOnce ? 'invitation.booking' : 'invitation.requesting') : words}
    </Button>
  );

  const { tag, tagIcon, tagState = 'accent' } = tagOf(inv);
  const cover = (
    <PhotoCardTop
      heading={false}
      images={inv.images.length ? inv.images : inv.cover_url ? [inv.cover_url] : []}
      eyebrow={whoseLine(inv.brand.name, inv.collaboration_type)}
      title={inv.title}
      facts={[...(inv.remote ? [{ icon: 'route' as const, text: t('locations.remote') }] : inv.locations.length === 1 && (!gift || gift.by === 'pickup') ? [{ icon: 'pin' as const, text: inv.locations[0]!.label }] : []), ...mainFacts(inv).map((f) => ({ ...f, wide: f.icon === 'calendar' }))]}
      muted={!fits}
      tag={tag ? <Pill state={tagState} className="gap-1.5">{tagIcon ? <Icon name={tagIcon} size="xs" /> : null}{tag}</Pill> : null}
    />
  );
  const kept = saved?.some((b) => b.username === inv.brand.username) ?? false;
  const brand = (
    <div className="flex items-center gap-1">
      <div className="min-w-0 flex-1">
        <PersonLine
          photo={<Avatar size="sm" name={inv.brand.name} src={inv.brand.image_url ?? undefined} />}
          name={inv.brand.name}
          onOpen={onOpenBrand ? () => onOpenBrand(inv.brand.username) : undefined}
          end={inv.brand.rating ? <Rating value={inv.brand.rating} /> : null}
        />
      </div>
      {saved ? <SaveButton brand username={inv.brand.username} name={inv.brand.name} saved={kept} /> : null}
    </div>
  );

  // The dates still ahead: how many, and from when.
  const ahead = inv.slots.filter((s) => new Date(s.starts_at).getTime() > Date.now());
  const one = ahead.length === 1 ? ahead[0]! : undefined;
  const tiles = (
    <FactTiles>
      {gift ? (
        <FactTile icon="gift" label={t('facts.howItReaches')} value={gift.label} detail={t('facts.until', { date: formatDay(gift.until, true) })} />
      ) : (
        <FactTile
          icon="calendar"
          label={t('bookings.when')}
          value={one ? formatDay(one.starts_at, one.any_time) : ahead[0] ? t('invitation.datesCount', { count: ahead.length }) : t('bookings.tbc')}
          detail={one ? slotTime(one) : ahead[0] ? t('discover.from', { day: formatDay(ahead[0].starts_at, ahead[0].any_time) }) : null}
        />
      )}
      {inv.remote ? <RemoteTile /> : inv.locations.length && (!gift || gift.by === 'pickup') ? (
        <FactTile icon="pin" label={t('bookings.where')} value={inv.locations.length > 1 ? t('invitation.placesCount', { count: inv.locations.length }) : <AddressLink address={inv.locations[0]!.address}>{inv.locations[0]!.label}</AddressLink>} detail={inv.locations.length > 1 ? [...new Set(inv.locations.map((l) => l.city).filter(Boolean))].join(', ') : null} />
      ) : null}
      <ReceiveTile rewards={inv.rewards} />
      <CreateTile of={inv} />
    </FactTiles>
  );

  const notice = inv.my_collaboration?.by_brand && !over ? (
    <Banner tone="notice">{t('invitation.invitedYou', { brand: inv.brand.name })}</Banner>
  ) : inv.eligibility && (!inv.eligibility.eligible || inv.opens_at || inv.early_as) ? (
    // Being eligible is the rule and says nothing. Quiet grey for whoever does not fit, may they ask or not (user decisions 2026-12-30).
    <Banner tone={inv.eligibility.eligible ? 'notice' : 'neutral'}>
      {inv.eligibility.eligible ? (inv.opens_at ? t('invitation.opensAt', { date: formatSlot(inv.opens_at) }) : t('invitation.early', { member: inv.early_as ?? '' })) : t(inv.eligibility.may_request ? 'invitation.byRequest' : 'invitation.byInvitation')}
    </Banner>
  ) : null;

  const mine = answered && inv.my_collaboration ? (
    // What it is at the left with its own icon, how it stands above the way to it (user decision 2026-12-30).
    <Card tone="glass" className="flex items-center justify-between gap-3">
      <div className="flex min-w-0 items-center gap-3">
        <span className="flex size-11 shrink-0 items-center justify-center rounded-round bg-surface-raised text-accent"><Icon name={typeIcons[inv.collaboration_type ?? ''] ?? 'mail'} /></span>
        <p className="font-display text-lg leading-tight">{t(inv.my_collaboration.by_brand ? 'invitation.yourInvitation' : 'invitation.yourRequest')}</p>
      </div>
      <div className="flex shrink-0 flex-col items-end gap-2">
        <Pill state={statusTone(inv.my_collaboration.status)}>{statusLabel(inv.my_collaboration.status)}</Pill>
        <Button variant="secondary" size="sm" onClick={() => onBooked(inv.my_collaboration!.code)}>{t('invitation.viewBooking')}</Button>
      </div>
    </Card>
  ) : null;

  const dates = closed || answered || gift ? null : (
    <section className="flex flex-col gap-3">
      <h3 className="font-display text-xl ch-head tracking-tight">{t('invitation.chooseDate')}</h3>
      {inv.slots.length === 0 ? <p className="text-sm text-fg-muted">{t('invitation.noSlots')}</p> : null}
      {/* Phones: one row to swipe, from edge to edge. */}
      <div className="tap no-scrollbar -mx-5 flex gap-2 overflow-x-auto px-5 py-px lg:mx-0 lg:flex-wrap lg:px-0">
        {inv.slots.map((s) => (
          <button
            key={s.id}
            type="button"
            aria-pressed={chosen === s.id}
            onClick={() => {
              setSlotId(s.id);
              setParty(1);
            }}
            className="shrink-0 rounded-md ch-chip px-4 py-3 text-left font-display text-base outline-focus transition-colors transition-base focus-visible:outline-2"
          >
            <span className="block">{formatDay(s.starts_at, s.any_time)}</span>
            <span className="block text-xs font-medium opacity-80">{slotTime(s)}</span>
            <span className="block text-xs font-medium opacity-80">
              {[s.remaining > 0 ? t('discover.spotsLeft', { count: s.remaining }) : t('discover.full'), s.instant_book ? t('discover.instantTag') : null].filter(Boolean).join(' · ')}
            </span>
          </button>
        ))}
      </div>
      {waits || atOnce ? <p className="text-sm text-fg-muted">{t(waits ? 'invitation.waitlistHint' : 'invitation.bookHint')}</p> : null}
    </section>
  );

  const asks = closed || answered ? null : (
    <>
      {maxParty > 1 ? (
        <div className="flex items-center justify-between gap-4 rounded-lg bg-surface px-4 py-3 ring-1 ring-border">
          <span>{t('invitation.partySize')}</span>
          <Stepper label={t('invitation.partySize')} value={party - 1} max={maxParty - 1} onChange={(n) => setParty(n + 1)} less={t('invitation.fewer')} more={t('invitation.more')} />
        </div>
      ) : null}
      {needsLocation ? (
        <section className="flex flex-col gap-2">
          <h3 className="font-display text-xl ch-head tracking-tight">{t('invitation.location')}</h3>
          <div className="flex flex-wrap gap-2">
            {inv.locations.map((l) => (
              <button key={l.id} type="button" aria-pressed={locationId === l.id} onClick={() => setLocationId(l.id)} className="ch-caps rounded-control ch-chip px-4 py-2.5 text-xs outline-focus focus-visible:outline-2">
                {l.label}
              </button>
            ))}
          </div>
        </section>
      ) : null}
      <TextArea label={t('invitation.note')} placeholder={t('invitation.notePlaceholder')} maxLength={500} rows={3} value={note} onChange={(e) => setNote(e.target.value)} />
      {request.isError ? <Banner>{errorMessage(request.error)}</Banner> : null}
    </>
  );

  const rows: FoldRow[] = [
    ...(inv.guests_allowed > 0 && !gift ? [{ key: 'guests', title: t('invitation.guests'), value: inv.guests_allowed === 1 ? t('facts.guestsOne') : t('facts.guestsMany', { count: inv.guests_allowed }) }] : []),
    // What the brand asks for is not held against whoever lacks it (user decision 2026-12-30).
    ...(fits && inv.min_status ? [{ key: 'open', title: t('invitation.openTo'), value: inv.min_status.label }] : []),
  ];
  const about = (
    <>
      <WhatToShow of={inv} />
      {place && (!gift || gift.by === 'pickup') ? <PlaceCard place={place} /> : null}
      {rewardFits(inv.rewards) ? null : <RewardsList rewards={inv.rewards} brand={inv.brand.name} />}
    </>
  );
  const description = inv.description ? <p className="leading-relaxed text-fg-muted">{inv.description}</p> : null;
  const beenThere = inv.ask === 'repeat' ? <Banner tone="warning">{t('invitation.beenThere')}</Banner> : null;
  const end = (
    <>
      {(full || over || closed) && onOpenOther ? <Similar code={code} onOpen={onOpenOther} /> : null}
      <QuietLink onClick={() => setReporting(true)}>{t('report.invitation')}</QuietLink>
    </>
  );

  return wrap(
    inv.title,
    <>
      {beside ? (
        // On a desktop the answers, the dates and the note stand beside the photo and what it is about (user decision 2026-12-30).
        <Columns layout="aside" gap="close" className="pt-5">
          <Column>
            {cover}
            {notice}
            {description}
            {about}
          </Column>
          <Column place="aside">
            <div className="pr-12">{brand}</div>
            {mine}
            {tiles}
            {beenThere}
            {dates}
            {asks}
            <FoldRows rows={rows} />
          </Column>
          <Column place="across">{end}</Column>
        </Columns>
      ) : (
        <div className="mt-1.5 flex flex-col gap-5 lg:mt-5">
          {cover}
          {brand}
          {notice}
          {mine}
          {tiles}
          {description}
          {beenThere}
          {dates}
          {about}
          {asks}
          <FoldRows rows={rows} />
          {end}
        </div>
      )}
      <ReportSheet open={reporting} onOpenChange={setReporting} subject={{ kind: 'invitation', code }} title={t('report.invitation')} name={inv.brand.name} />
    </>,
    cta && beside ? <div className="ml-auto w-2/5">{cta}</div> : cta,
  );
}
