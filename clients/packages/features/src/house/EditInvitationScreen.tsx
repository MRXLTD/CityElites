import { t } from '@collabhub/i18n';
import { Banner, BarButton, Button, Card, Column, Columns, Icon, ListRow, PageHeader, Sheet, SkeletonForm, TextArea, TextField, cx, useToast } from '@collabhub/ui';
import { useState, type ReactNode } from 'react';
import { SaveButton } from '../account/Block';
import { NichePicker } from '../account/NichePicker';
import { useBlock } from '../account/useBlock';
import { deadline } from '../facts';
import { errorMessage } from '../errors';
import { slotLine } from '../format';
import { Problem } from '../Problem';
import { RewardsEditor, rewardsFromState, rewardsLine, rewardsToState } from '../rewards';
import { GiftHow, GuestsRow, TITLE_MIN, contentWords, type InvitationType } from './BuilderScreen';
import { ContentEditor, type Piece } from './editor/ContentEditor';
import { ContentLanguages, Deadline, Part, ReachCard, SwitchCard, WherePicker, fits, type OwnPlace } from './editor/parts';
import { SlotSheet, newSlot, placesLeft, slotDraft, slotHours, slotMoment, slotReady } from './editor/SlotEditor';
import { GalleryEditor } from './GalleryEditor';
import { StatusChoice } from './Perks';
import type { Places } from './PlacePicker';
import { useAddSlot, useCloseSlot, useHouseInvitation, useHouseOptions, useRemoveSlot, useSetImages, useUpdateInvitation, useUpdateSlot, type BuilderBody, type HouseInvitation, type InstantStatus, type MinStatus, type Options, type ReachDraft } from './queries';

type What = 'name' | 'description' | 'eligible' | 'dates' | 'places' | 'gift' | 'receive' | 'create' | 'guests' | 'due';
const TONES = { once: 'text-positive bg-positive/15', asked: 'text-warning bg-warning/15', fixed: 'text-fg-muted bg-surface-raised' } as const;

/**
 * Changing an invitation (user decision 2026-12-30, picture 3B): grouped by what happens
 * after a change: at once, those booked are asked, fixed. Each line opens on its own.
 */
export function EditInvitationScreen({ code, onBack }: { code: string; onBack: () => void }) {
  const query = useHouseInvitation(code);
  const options = useHouseOptions();
  if (query.isPending || options.isPending) return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader title={t('builder.editTitle')} onBack={onBack} backLabel={t('common.back')} />
      <div className="px-5 md:px-8"><SkeletonForm left={[1, 2]} right={[1, 2, 1]} /></div>
    </div>
  );
  if (query.isError || options.isError) return <div className="p-5"><Banner>{errorMessage(query.error ?? options.error)}</Banner></div>;
  return <Edit inv={query.data} o={options.data} onBack={onBack} />;
}

function Edit({ inv, o, onBack }: { inv: HouseInvitation; o: Options; onBack: () => void }) {
  const images = useSetImages(inv.code);
  const toast = useToast();
  const [open, setOpen] = useState<What | null>(null);
  const type = inv.collaboration_type as InvitationType;
  const gift = type === 'gift';
  const creates = type === 'review' || type === 'advertisement';
  const asked = inv.counts.asked;
  const ahead = inv.slots.filter((s) => new Date(s.starts_at).getTime() > Date.now());
  const booked = ahead.filter((s) => s.held + s.pending > 0);
  const places = inv.location_mode === 'all' ? t('builder.allLocations') : inv.locations.map((l) => l.label).join(', ');

  const row = (what: What, label: string, value: string) => <ListRow key={what} title={label} subtitle={value || t('editor.empty')} trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />} onClick={() => setOpen(what)} />;
  const group = (tone: keyof typeof TONES, title: string, note: string, rows: ReactNode) => (
    <section className="flex flex-col gap-3">
      <p className="flex flex-wrap items-center gap-x-3 gap-y-1 px-1 text-sm text-fg-muted">
        <span className={cx('rounded-pill px-3 py-1 font-medium', TONES[tone])}>{title}</span>
        {note}
      </p>
      <Card tone="list" padding="none">{rows}</Card>
    </section>
  );

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader title={t('builder.editTitle')} onBack={onBack} backLabel={t('editor.done')} actions={<BarButton icon="eye" label={t('editor.lookAtIt')} onClick={onBack} />} />
      <Columns className="px-5 md:px-8">
        <Column>
          <GalleryEditor
            items={inv.images}
            busy={images.isPending}
            onChange={(next) => images.mutate(next.map((p) => p.key), { onSuccess: () => toast.show(t('builder.saved')), onError: (e) => toast.show(errorMessage(e), 'error') })}
          />
        </Column>
        <Column>
          {group('once', t('editor.atOnceGroup'), t('editor.nobodyAgrees'), [
            row('name', t('builder.name'), inv.title),
            row('description', t('editor.description'), inv.description),
            row('eligible', t('editor.eligible'), [inv.min_status_label ?? t('editor.everyone'), inv.reach ? fits(inv.reach.eligible) : null].filter(Boolean).join(' · ')),
            row('dates', t(gift ? 'editor.untilWhen' : 'editor.datesPlaces'), ahead.length === 1 ? `${slotLine(ahead[0]!)} · ${placesLeft(ahead[0]!.capacity)}` : t('editor.datesSum', { dates: ahead.length, places: ahead.reduce((n, s) => n + s.capacity, 0) })),
            ...(gift ? [row('gift', t('editor.giftHow'), inv.gift?.label ?? '')] : []),
            ...(!gift || inv.gift?.by === 'pickup' ? [row('places', t('builder.locations'), places)] : []),
          ])}
          {group('asked', t('editor.askedGroup'), asked === 1 ? t('editor.bookedOne') : t('editor.bookedMany', { count: asked }), [
            row('receive', t('facts.theyReceive'), rewardsLine(inv.rewards)),
            ...(creates ? [row('create', t('facts.theyCreate'), inv.content_summary ?? inv.brief)] : []),
            ...(gift ? [] : [row('guests', t('facts.guests'), inv.guests_allowed ? t('editor.guestsEach', { count: inv.guests_allowed }) : t('invitations.noGuests'))]),
            ...(creates ? [row('due', t('editor.due'), deadline(inv.deliver_days))] : []),
          ])}
          {group('fixed', t('editor.fixedGroup'), t('editor.sinceLive'), [
            <Locked key="type" label={t('editor.type')} value={t(`editor.types.${type}`)} />,
            ...booked.map((s) => <Locked key={s.id} label={slotLine(s)} value={s.held === 0 ? t('editor.somebodyWaits') : s.held === 1 ? t('editor.oneBooked') : t('editor.manyBooked', { count: s.held })} />),
          ])}
        </Column>
      </Columns>
      <Sheet open={open !== null} onOpenChange={(on) => !on && setOpen(null)} title={open ? t(TITLES[open]) : ''} closeLabel={t('common.close')}>
        {open === 'dates' ? <Dates inv={inv} o={o} /> : open ? <One key={open} what={open} inv={inv} o={o} /> : null}
      </Sheet>
    </div>
  );
}

const TITLES = { name: 'builder.name', description: 'editor.description', eligible: 'editor.eligible', dates: 'editor.datesPlaces', places: 'builder.locations', gift: 'editor.giftHow', receive: 'facts.theyReceive', create: 'facts.theyCreate', guests: 'facts.guests', due: 'editor.due' } as const;

function Locked({ label, value }: { label: string; value: string }) {
  return <ListRow title={label} subtitle={value} className="text-fg-muted" trailing={<Icon name="lock" size="sm" className="text-fg-muted" />} />;
}

/** One thing to change: Save once something is different, then a grey Saved; who is asked is said before. */
function One({ what, inv, o }: { what: Exclude<What, 'dates'>; inv: HouseInvitation; o: Options }) {
  const update = useUpdateInvitation(inv.code);
  const saved = {
    title: inv.title,
    description: inv.description,
    rewards: rewardsToState(inv.rewards),
    content: (inv.content ?? []).map((c): Piece => ({ platform: c.platform, format: c.format, count: c.count })),
    brief: inv.brief,
    languages: inv.languages.map((l) => l.code),
    guests: inv.guests_allowed,
    days: inv.deliver_days,
    min: inv.min_status,
    niches: inv.niche_ids,
    others: inv.allow_ineligible_to_apply,
    again: inv.repeat_allowed,
    places: { all: inv.location_mode === 'all', ids: inv.locations.filter((l) => !l.own).map((l) => l.id) } as Places,
    own: (inv.locations.filter((l) => l.own).map((l): OwnPlace => ({ place_id: null, label: l.label }))[0] ?? null) as OwnPlace | null,
    details: inv.gift?.details ?? '',
    first: inv.gift?.first_come ?? false,
  };
  const body = (v: typeof saved): Partial<BuilderBody> => {
    switch (what) {
      case 'name': return { title: v.title.trim() };
      case 'description': return { description: v.description.trim() };
      case 'receive': return { rewards: rewardsFromState(v.rewards) };
      case 'create': return { content: v.content as BuilderBody['content'], brief: v.brief.trim() || null, languages: v.languages as BuilderBody['languages'] };
      case 'guests': return { guests_allowed: v.guests, repeat_allowed: v.again };
      case 'due': return { deliver_days: v.days };
      case 'eligible': return { min_status: v.min as MinStatus, niche_ids: v.niches, allow_ineligible_to_apply: v.others };
      case 'gift': return { gift_details: v.details.trim() || null, gift_first_come: v.first };
      case 'places': return v.own?.place_id ? { place_id: v.own.place_id } : v.places.all ? { location_mode: 'all' } : { location_mode: 'specific', location_ids: v.places.ids };
    }
  };
  const block = useBlock(saved, (v) => update.mutateAsync(body(v)));
  const { draft: d, set } = block;
  const min = o.limits.description_min;
  const promised = rewardsFromState(d.rewards);
  const creates = inv.collaboration_type === 'review' || inv.collaboration_type === 'advertisement';
  const ready = what === 'name' ? d.title.trim().length >= TITLE_MIN
    : what === 'receive' ? promised.length > 0 && promised.every((r) => r.details.trim())
      : what === 'create' ? (d.content.length > 0 && !d.brief.trim()) || d.brief.trim().length >= min
        : what === 'places' ? d.places.all || d.places.ids.length > 0 || d.own !== null
          : what === 'gift' ? inv.gift?.by !== 'code' || !!d.details.trim() : true;
  // Coming back is no part of what was agreed.
  const asks = ['receive', 'create', 'due'].includes(what) || (what === 'guests' && d.guests !== inv.guests_allowed);
  const reach: ReachDraft = { content: (creates ? d.content : []) as ReachDraft['content'], languages: d.languages as ReachDraft['languages'], niche_ids: d.niches, min_status: d.min as MinStatus };
  return (
    <form className="flex flex-col gap-5" onSubmit={(e) => { e.preventDefault(); if (ready) block.submit(); }}>
      {what === 'name' ? <TextField label={t('builder.name')} hideLabel value={d.title} minLength={5} maxLength={60} onChange={(e) => set({ title: e.target.value })} /> : null}
      {what === 'description' ? <TextArea label={t('editor.description')} rows={6} value={d.description} maxLength={o.limits.description_max} onChange={(e) => set({ description: e.target.value })} /> : null}
      {what === 'receive' ? <RewardsEditor value={d.rewards} onChange={(rewards) => set({ rewards })} /> : null}
      {what === 'create' ? (
        <>
          <ContentEditor kinds={o.content} value={d.content} onChange={(content) => set({ content })} />
          {d.content.length ? <p className="text-center text-sm text-fg-muted">{contentWords(d.content, o)}</p> : null}
          <TextArea label={t('facts.whatToShow')} rows={4} value={d.brief} minLength={min} maxLength={o.limits.description_max} hint={t('builder.minChars', { count: min })} onChange={(e) => set({ brief: e.target.value })} />
          <Part small title={t('editor.language')}><ContentLanguages languages={o.languages} chosen={d.languages} onChange={(languages) => set({ languages })} /></Part>
        </>
      ) : null}
      {what === 'guests' ? (
        <>
          <GuestsRow value={d.guests} onChange={(guests) => set({ guests })} />
          <SwitchCard id="again" title={t('editor.again')} hint={t('editor.againHint')} checked={d.again} onChange={(again) => set({ again })} />
        </>
      ) : null}
      {what === 'due' ? <Deadline days={d.days} limits={o.deliver_days} onChange={(days) => set({ days })} /> : null}
      {what === 'eligible' ? (
        <>
          <StatusChoice was={inv.min_status} value={d.min} everyone={t('editor.everyone')} onChange={(m) => set({ min: m })} />
          <ReachCard draft={reach} />
          <Part small title={t('builder.niches')} hint={t('editor.nichesHint', { max: o.limits.max_niches })}><NichePicker niches={o.niches} chosen={d.niches} max={o.limits.max_niches} onChange={(niches) => set({ niches })} /></Part>
          <SwitchCard id="others" title={t('editor.others')} hint={t('editor.othersHint')} checked={d.others} onChange={(others) => set({ others })} />
        </>
      ) : null}
      {what === 'places' ? <WherePicker remote={o.remote} pickup={inv.gift?.by === 'pickup'} locations={o.locations} hours={o.hours} dates={inv.collaboration_type === 'gift' ? [] : inv.slots.filter((s) => new Date(s.starts_at).getTime() > Date.now()).map((s) => slotHours(slotDraft(s)))} value={d.places} own={d.own} onChange={(places) => set({ places })} onOwn={(own) => set({ own, places: own ? { all: false, ids: [] } : d.places })} /> : null}
      {what === 'gift' ? (
        <>
          <GiftHow options={{ ...o, gift_by: o.gift_by.filter((g) => g.by === inv.gift?.by) }} by={inv.gift?.by ?? 'post'} details={d.details} onBy={() => undefined} onDetails={(details) => set({ details })} />
          <SwitchCard id="first" title={t('editor.giftAtOnce')} hint={t('editor.atOnceHint')} checked={d.first} onChange={(first) => set({ first })} />
        </>
      ) : null}
      {asks && inv.counts.asked > 0 ? (
        <div className="rounded-lg bg-surface p-4 ring-1 ring-warning">
          <p className="font-display text-lg">{inv.counts.asked === 1 ? t('editor.willAskOne') : t('editor.willAsk', { count: inv.counts.asked })}</p>
          <p className="mt-1 text-sm text-fg-muted">{t('editor.willAskBody')}</p>
        </div>
      ) : null}
      {block.error ? <Problem error={block.error} /> : null}
      <SaveButton block={block} ready={ready} />
    </form>
  );
}

/** The dates: each opens on its own, a new one below; one with nobody on it can go. */
function Dates({ inv, o }: { inv: HouseInvitation; o: Options }) {
  const add = useAddSlot(inv.code);
  const update = useUpdateSlot();
  const remove = useRemoveSlot();
  const close = useCloseSlot();
  const [at, setAt] = useState<number | 'new' | null>(null);
  const [blank] = useState(newSlot);
  const [drafts] = useState(() => new Map<string, ReturnType<typeof slotDraft>>());
  const gift = inv.collaboration_type === 'gift';
  const slots = inv.slots.filter((s) => new Date(s.starts_at).getTime() > Date.now());
  const slot = typeof at === 'number' ? slots.find((s) => s.id === at) : undefined;
  // The same object while the same date is open: a new one would undo what is typed.
  const draft = (s: (typeof slots)[number]) => {
    const key = JSON.stringify(s);
    return drafts.get(key) ?? drafts.set(key, slotDraft(s)).get(key)!;
  };
  const own = inv.locations.some((l) => l.own);
  const places = own ? [] : inv.locations.map((l) => ({ label: l.label, hours: o.locations.find((x) => x.id === l.id)?.hours ?? null }));
  const failure = close.error ?? remove.error;
  return (
    <div className="flex flex-col gap-4">
      {failure ? <Problem error={failure} /> : null}
      <Card tone="list" padding="none">
        {slots.map((s) => (
          <ListRow
            key={s.id}
            title={slotLine(s)}
            subtitle={[t('invitations.taken', { held: s.held, capacity: s.capacity }), s.pending ? t('invitations.waiting', { count: s.pending }) : null, s.instant_book && !gift ? t('invitations.instant') : null, s.closed ? t('invitations.dateClosed') : null].filter(Boolean).join(' · ')}
            trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />}
            onClick={() => { update.reset(); setAt(s.id); }}
          />
        ))}
      </Card>
      {gift ? null : (
        <Button variant="secondary" onClick={() => { add.reset(); setAt('new'); }}>
          <Icon name="plus" size="sm" />
          {t('builder.addDate')}
        </Button>
      )}
      <SlotSheet
        open={at !== null}
        initial={slot ? draft(slot) : blank}
        places={places}
        hours={own ? null : o.hours}
        instant={!gift}
        fixed={slot ? slot.held + slot.pending > 0 : false}
        held={slot?.held}
        busy={add.isPending || update.isPending || remove.isPending}
        error={at === 'new' ? add.error : update.error}
        onClose={() => setAt(null)}
        onSave={(d) => {
          if (!slotReady(d)) return;
          const rest = { capacity: d.capacity, party_size_max: slot?.party_size_max ?? inv.guests_allowed + 1, instant_book: d.instant_book, instant_status: d.instant_book ? (d.instant_status as InstantStatus) : null };
          const done = { onSuccess: () => setAt(null) };
          if (!slot) return add.mutate({ ...slotMoment(d), ...rest }, done);
          // An untouched moment goes back exactly as it was.
          const moment = slot.held + slot.pending > 0 ? { starts_at: slot.any_time ? slot.starts_at.slice(0, 10) : slot.starts_at, any_time: slot.any_time, any_from: slot.any_from, any_until: slot.any_until } : slotMoment(d);
          update.mutate({ id: slot.id, ...moment, ...rest }, done);
        }}
        onRemove={slot && slot.held + slot.pending === 0 && inv.slots.length > 1 ? () => remove.mutate(slot.id, { onSuccess: () => setAt(null) }) : undefined}
        closed={slot?.closed}
        onClosed={slot ? (closed) => close.mutate({ id: slot.id, closed }) : undefined}
      />
    </div>
  );
}
