import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, Checkbox, Column, Columns, DateField, Icon, PageHeader, SkeletonForm, StepBars, Stepper, TextArea, TextField, cx } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { NichePicker } from '../account/NichePicker';
import { typeIcons } from '../typeIcons';
import { errorMessage } from '../errors';
import { datesLine, shortCount, whoseLine } from '../format';
import { PhotoCardTop } from '../photo/PhotoTop';
import { useGo } from '../links';
import { UpgradeCard } from '../plans/UpgradeCard';
import { Problem, SeePlans } from '../Problem';
import { RewardsEditor, rewardsFromState, rewardsLine, rewardsToState, type RewardType } from '../rewards';
import { useMe } from '../session';
import { isTop } from '../standing';
import { Chips } from './Chips';
import { ContentEditor, type Piece } from './editor/ContentEditor';
import { ContentLanguages, Deadline, Part, ReachCard, SwitchCard, WherePicker, fits, type OwnPlace } from './editor/parts';
import { SlotList, slotHours, slotMoment, type SlotDraft } from './editor/SlotEditor';
import { GalleryEditor, type GalleryItem } from './GalleryEditor';
import { InstantFor } from './InstantBook';
import { StatusChoice } from './Perks';
import type { Places } from './PlacePicker';
import { useDraftCreators, useHouseInvitation, useHouseOptions, usePublish, useReach, type BuilderBody, type HouseInvitation, type InstantStatus, type MinStatus, type Options, type ReachDraft } from './queries';

export type InvitationType = 'review' | 'advertisement' | 'attendance' | 'gift';
const TYPES: InvitationType[] = ['review', 'advertisement', 'attendance', 'gift'];
/** Offer::GUESTS_MAX, Offer::GIFT_DETAILS_MAX, the server's shortest name, at most as many at once. */
export const GUESTS_MAX = 5;
export const GIFT_DETAILS_MAX = 1000;
export const TITLE_MIN = 5;
const INVITES_MAX = 10;
const STEPS = 4;
const NEXT = ['editor.next.receive', 'editor.next.who', 'editor.next.look'] as const;

/** `from`: another invitation to repeat; everything but the dates is copied (user decision 2026-12-25). */
export function BuilderScreen({ onBack, onPublished, from }: { onBack: () => void; onPublished: (code: string) => void; from?: string }) {
  const options = useHouseOptions();
  const source = useHouseInvitation(from ?? '', !!from);
  if (options.isPending || (from && source.isPending)) return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('builder.eyebrow')} title={t(from ? 'builder.repeatTitle' : 'builder.title')} onBack={onBack} backLabel={t('common.back')} />
      <div className="px-5 md:px-8"><SkeletonForm left={[1, 2]} right={[1, 2, 1]} /></div>
    </div>
  );
  if (options.isError) return <div className="p-5"><Banner>{errorMessage(options.error)}</Banner></div>;
  return <Builder options={options.data} source={source.data} onBack={onBack} onPublished={onPublished} />;
}

/** In the order one thinks (user decision 2026-12-30): what I offer, what they receive and create, when, where and who, a last look. */
function Builder({ options: o, source, onBack, onPublished }: { options: Options; source?: HouseInvitation; onBack: () => void; onPublished: (code: string) => void }) {
  const publish = usePublish();
  const me = useMe().data;
  const waiting = me?.brand_waiting ?? false;
  const staff = me?.access === 'staff';
  const go = useGo();
  // As many live invitations as the plan includes: said before anything is filled in.
  const full = o.plan.full !== null;
  const [step, setStep] = useState(1);
  // What the plan leaves out of a new invitation, also when an older one is repeated (user decision 2026-12-31).
  const leftOut = (feature: string) => o.plan.upgrades.find((u) => u.feature === feature);
  const noAds = leftOut('advertisements');
  const [type, setType] = useState<InvitationType>(source?.collaboration_type === 'advertisement' && noAds ? 'review' : ((source?.collaboration_type as InvitationType | undefined) ?? 'review'));
  const [photos, setPhotos] = useState<GalleryItem[]>(source?.images ?? []);
  const [title, setTitle] = useState(source?.title ?? '');
  const [description, setDescription] = useState(source?.description ?? '');
  const [rewards, setRewards] = useState<Partial<Record<RewardType, string>>>(source ? rewardsToState(source.rewards) : { experience: '' });
  const [content, setContent] = useState<Piece[]>((source?.content ?? []).map((c) => ({ platform: c.platform, format: c.format, count: c.count })));
  const [brief, setBrief] = useState(source?.brief ?? '');
  const [languages, setLanguages] = useState<string[]>((source?.languages ?? []).map((l) => l.code));
  const [deliverDays, setDeliverDays] = useState(source?.deliver_days ?? o.deliver_days.standard);
  const [giftBy, setGiftBy] = useState(source?.gift?.by ?? o.gift_by[0]?.by ?? 'post');
  const [giftDetails, setGiftDetails] = useState(source?.gift?.details ?? '');
  const [slots, setSlots] = useState<SlotDraft[]>([]);
  const [places, setPlaces] = useState<Places>({ all: source?.location_mode !== 'specific', ids: source?.locations.filter((l) => !l.own).map((l) => l.id) ?? [] });
  const [own, setOwn] = useState<OwnPlace | null>(null);
  const [guests, setGuests] = useState(source?.guests_allowed ?? 1);
  const [minStatus, setMinStatus] = useState<string | null>(leftOut('by_status') ? null : (source?.min_status ?? null));
  const [niches, setNiches] = useState<number[]>(source?.niche_ids ?? []);
  const [atOnce, setAtOnce] = useState(source?.gift?.first_come ?? source?.slots.some((s) => s.instant_book) ?? false);
  const [atOnceFor, setAtOnceFor] = useState<string | null>(null);
  const [repeats, setRepeats] = useState(source?.repeat_allowed ?? false);
  const [others, setOthers] = useState(source?.allow_ineligible_to_apply ?? false);
  const [invited, setInvited] = useState<string[]>([]);

  const gift = type === 'gift';
  const creates = type === 'review' || type === 'advertisement';
  const somewhere = !gift || giftBy === 'pickup';
  const chosen = o.locations.filter((l) => places.all || places.ids.includes(l.id));
  const pieces = creates ? content : [];
  const reach: ReachDraft = { content: pieces as ReachDraft['content'], languages: (creates ? languages : []) as ReachDraft['languages'], niche_ids: niches, min_status: minStatus as MinStatus };
  const count = useReach(reach).data?.count;
  const nears = !somewhere || own ? [] : places.all ? undefined : places.ids;
  const locked = (['invites', 'suggestions'] as const).find((f) => o.plan.upgrades.some((u) => u.feature === f));
  const people = useDraftCreators({ ...reach, location_ids: nears }, step === STEPS && o.plan.invites).data ?? [];

  // What each step still needs, in words (nothing: on to the next one).
  const promised = rewardsFromState(rewards);
  const missing: (string | null)[] = [
    photos.length === 0 ? t('editor.needPhoto') : title.trim().length < TITLE_MIN ? t('editor.needName') : null,
    promised.length === 0 || promised.some((r) => !r.details.trim()) ? t('editor.needReward')
      : creates && pieces.length === 0 && brief.trim().length < o.limits.description_min ? t('editor.needContent')
        : brief.trim() && creates && brief.trim().length < o.limits.description_min ? t('editor.needBrief', { count: o.limits.description_min })
          : gift && giftBy === 'code' && !giftDetails.trim() ? t('editor.needCode') : null,
    slots.length === 0 ? t(gift ? 'editor.needUntil' : 'editor.needDate') : somewhere && !own && (chosen.length === 0 || (gift && o.remote)) ? t('editor.needPlace') : null,
    null,
  ];
  const needs = missing[step - 1];

  // In braces: newer browsers answer with a promise, which React would call as the clean-up.
  useEffect(() => {
    window.scrollTo(0, 0);
  }, [step]);
  const back = () => (step === 1 ? onBack() : setStep(step - 1));

  const submit = () => {
    const body: BuilderBody = {
      images: photos.map((p) => p.key),
      title: title.trim(),
      description: description.trim() || undefined,
      collaboration_type: type,
      rewards: promised,
      ...(creates ? { content: pieces as BuilderBody['content'], brief: brief.trim() || undefined, languages: languages as BuilderBody['languages'], deliver_days: deliverDays } : {}),
      ...(gift ? { gift_by: giftBy as BuilderBody['gift_by'], gift_details: giftDetails.trim() || undefined, gift_first_come: atOnce } : { guests_allowed: guests, repeat_allowed: repeats }),
      niche_ids: niches,
      min_status: minStatus as MinStatus,
      allow_ineligible_to_apply: others,
      ...(somewhere && own?.place_id ? { place_id: own.place_id } : places.all || !somewhere ? { location_mode: 'all' as const } : { location_mode: 'specific' as const, location_ids: places.ids }),
      invite: invited.length ? invited : undefined,
      slots: slots.map((s) => ({ ...slotMoment(s), capacity: s.capacity, party_size_max: gift ? 1 : guests + 1, instant_book: atOnce, instant_status: atOnce && !gift ? (atOnceFor as InstantStatus) : null })),
    };
    publish.mutate(body, { onSuccess: (inv) => onPublished(inv.code) });
  };

  const what = (
    <Part title={t('editor.offer')}>
      <div role="radiogroup" aria-label={t('editor.offer')} className="grid grid-cols-2 gap-3">
        {TYPES.map((x) => (
          <button
            key={x}
            type="button"
            role="radio"
            aria-checked={type === x}
            // Without a place of their own nobody can come by (user decision 2026-12-30).
            disabled={x === 'attendance' && o.remote}
            onClick={() => {
              if (x === 'advertisement' && noAds) return staff ? undefined : go('/settings/plan');
              setType(x);
              // A gift is rarely a dinner.
              if ((x === 'gift') !== gift) setRewards(x === 'gift' ? { product: '' } : { experience: '' });
            }}
            className="tap ch-chip flex flex-col items-start rounded-lg p-4 text-left outline-focus transition-colors transition-base focus-visible:outline-2 disabled:opacity-40 data-locked:opacity-40"
            data-locked={x === 'advertisement' && noAds ? '' : undefined}
          >
            <Icon name={typeIcons[x]!} />
            <span className="mt-3 block font-display text-lg">{t(`editor.types.${x}`)}</span>
            <span className="block text-sm opacity-80">{x === 'attendance' && o.remote ? t('editor.attendanceRemote') : x === 'advertisement' && noAds ? t('plan.includedIn', { plan: noAds.plan }) : t(`editor.typeHints.${x}`)}</span>
          </button>
        ))}
      </div>
    </Part>
  );

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader eyebrow={t('builder.eyebrow')} title={t(source ? 'builder.repeatTitle' : 'builder.title')} subtitle={source && step === 1 ? t('builder.repeatHint') : undefined} onBack={back} backLabel={t(step === 1 ? 'common.close' : 'common.back')} />
      <form
        className="flex flex-col gap-8 px-5 md:px-8"
        onSubmit={(e) => {
          e.preventDefault();
          if (needs) return;
          if (step < STEPS) setStep(step + 1);
          else if (!waiting && !full) submit();
        }}
      >
        <StepBars step={step} of={STEPS} label={t('editor.step', { step, of: STEPS })} />
        {waiting ? <Banner tone="warning">{t('setup.waitingPublish')}</Banner> : null}
        {!waiting && full ? <Banner tone="warning">{o.plan.full}<SeePlans /></Banner> : null}

        {step === 1 ? (
          <Columns>
            <Column>
              {what}
              <Part small title={t('builder.photos')}><GalleryEditor items={photos} onChange={setPhotos} /></Part>
            </Column>
            <Column>
              <TextField label={t('builder.name')} value={title} onChange={(e) => setTitle(e.target.value)} minLength={TITLE_MIN} maxLength={60} />
              <TextArea label={t('editor.description')} value={description} onChange={(e) => setDescription(e.target.value)} maxLength={o.limits.description_max} />
            </Column>
          </Columns>
        ) : null}

        {step === 2 ? (
          <Columns>
            <Column>
              <Part title={t('editor.receive')}><RewardsEditor value={rewards} onChange={setRewards} /></Part>
              {creates ? <Part title={t('editor.create')} hint={content.length ? undefined : t('editor.tapWhat')}><ContentEditor kinds={o.content} value={content} onChange={setContent} /></Part> : null}
              {gift ? <GiftHow options={o} by={giftBy} details={giftDetails} onBy={setGiftBy} onDetails={setGiftDetails} /> : null}
            </Column>
            {creates ? (
              <Column>
                <TextArea label={t('facts.whatToShow')} value={brief} onChange={(e) => setBrief(e.target.value)} minLength={o.limits.description_min} maxLength={o.limits.description_max} placeholder={t('editor.showExample')} />
                <Part small title={t('editor.language')}><ContentLanguages languages={o.languages} chosen={languages} onChange={setLanguages} /></Part>
                <Part small title={t('editor.due')}><Deadline days={deliverDays} limits={o.deliver_days} onChange={setDeliverDays} /></Part>
              </Column>
            ) : null}
          </Columns>
        ) : null}

        {step === 3 ? (
          <Columns>
            <Column>
              {gift ? (
                <Part title={t('editor.untilWhen')}><GiftUntil slot={slots[0]} onChange={(s) => setSlots(s ? [s] : [])} /></Part>
              ) : (
                <Part title={t('editor.when')}><SlotList slots={slots} places={own ? [] : chosen} hours={own ? null : o.hours} onChange={setSlots} /></Part>
              )}
              {somewhere ? <Part small title={t('bookings.where')}><WherePicker remote={o.remote} pickup={gift} locations={o.locations} hours={o.hours} dates={gift ? [] : slots.map(slotHours)} value={places} own={own} onChange={setPlaces} onOwn={setOwn} /></Part> : null}
              {gift ? null : <GuestsRow value={guests} onChange={setGuests} />}
            </Column>
            <Column>
              <Part title={t('editor.eligible')}>
                <StatusChoice was={null} value={minStatus} everyone={t('editor.everyone')} onChange={setMinStatus} />
                <ReachCard draft={reach} />
              </Part>
              <Part small title={t('builder.niches')} hint={t('editor.nichesHint', { max: o.limits.max_niches })}><NichePicker niches={o.niches} chosen={niches} max={o.limits.max_niches} onChange={setNiches} /></Part>
              {gift || o.plan.instant_book || atOnce ? (
                <SwitchCard id="at-once" title={t(gift ? 'editor.giftAtOnce' : 'editor.atOnce')} hint={t('editor.atOnceHint')} checked={atOnce} onChange={setAtOnce}>
                  {gift ? null : <InstantFor on={atOnce} value={atOnceFor} onChange={setAtOnceFor} />}
                </SwitchCard>
              ) : <UpgradeCard feature="instant_book" shape="row" />}
              <SwitchCard id="others" title={t('editor.others')} hint={t('editor.othersHint')} checked={others} onChange={setOthers} />
              {gift ? null : <SwitchCard id="repeats" title={t('editor.again')} hint={t('editor.againHint')} checked={repeats} onChange={setRepeats} />}
            </Column>
          </Columns>
        ) : null}

        {step === STEPS ? (
          <Columns>
            <Column>
              <PhotoCardTop heading={false} images={photos.map((p) => p.url)} title={title} eyebrow={whoseLine(null, type)} facts={[{ icon: gift ? 'route' : 'calendar', text: (gift ? o.gift_by.find((g) => g.by === giftBy)?.label : datesLine(slots.map((x) => ({ starts_at: slotMoment(x).starts_at, any_time: x.any })))) ?? '' }, { icon: 'gift', text: rewardsLine(promised) }]} />
              {count === undefined ? null : <p className="px-1 text-sm text-fg-muted">{fits(count)}</p>}
            </Column>
            {people.length ? (
              <Column>
                <section className="flex flex-col gap-3">
                  <div className="flex items-baseline justify-between gap-4">
                    <h2 className="font-display text-2xl ch-head tracking-tight">{t('editor.inviteNow')}</h2>
                    <button type="button" onClick={() => setInvited(invited.length === people.length ? [] : people.slice(0, INVITES_MAX).map((p) => p.username))} className="tap -my-2 py-2 text-sm text-fg-muted outline-focus hover:text-fg focus-visible:outline-2">{t(invited.length === people.length ? 'editor.none' : 'editor.allOfThem')}</button>
                  </div>
                  <PeopleToInvite people={people} chosen={invited} onChange={setInvited} />
                  <p className="text-center text-sm text-fg-muted">{t('editor.inviteHint')}</p>
                </section>
              </Column>
            ) : locked ? <Column><UpgradeCard feature={locked} /></Column> : null}
          </Columns>
        ) : null}

        {publish.isError ? <Problem error={publish.error} /> : null}
        <div className="flex flex-col gap-3 md:items-end">
          {step === 2 && creates && content.length ? <p aria-live="polite" className="text-center text-sm text-fg-muted">{[contentWords(content, o), count === undefined ? null : fits(count)].filter(Boolean).join(' · ')}</p> : null}
          {needs ? <p className="text-center text-sm text-fg-muted">{needs}</p> : null}
          <Button type="submit" size="lg" className="md:w-auto md:min-w-80" disabled={!!needs || (step === STEPS && (publish.isPending || waiting || full))}>
            {step < STEPS ? t(NEXT[step - 1] ?? 'editor.next.look') : publish.isPending ? t('builder.publishing') : invited.length ? t('editor.publishInvite', { count: invited.length }) : t('builder.publish')}
          </Button>
        </div>
      </form>
    </div>
  );
}

/** "1 Reel, 3 Stories", from what is chosen so far. */
export function contentWords(pieces: Piece[], o: Options): string {
  return pieces
    .map((p) => {
      const choice = o.content.flatMap((k) => k.choices).find((c) => c.platform === p.platform && c.formats.some((f) => f.format === p.format));
      const label = choice?.formats.find((f) => f.format === p.format)?.label ?? p.format;
      return `${p.count} × ${p.platform ? `${choice?.label ?? ''} ` : ''}${label}`;
    })
    .join(', ');
}

export function GuestsRow({ value, onChange }: { value: number; onChange: (n: number) => void }) {
  return (
    <Card padding="none" className="flex items-center justify-between gap-4 px-4 py-3">
      <span className="min-w-0">
        <span className="block">{t('facts.guests')}</span>
        <span className="block text-sm text-fg-muted">{t('editor.guestsHint')}</span>
      </span>
      <Stepper label={t('facts.guests')} value={value} max={GUESTS_MAX} onChange={onChange} more={t('invitation.more')} less={t('invitation.fewer')} />
    </Card>
  );
}

/** A gift: how it reaches them, and what only its owner will see. */
export function GiftHow({ options, by, details, onBy, onDetails }: { options: Options; by: string; details: string; onBy: (by: string) => void; onDetails: (text: string) => void }) {
  return (
    <Part title={t('editor.giftHow')}>
      <Chips items={options.gift_by.map((g) => ({ value: g.by, label: g.label }))} selected={[by]} onToggle={onBy} />
      {by === 'post' ? <p className="px-1 text-sm text-fg-muted">{t('editor.giftPost')}</p> : (
        <TextArea label={t(by === 'code' ? 'editor.giftCode' : 'editor.giftPickup')} hint={t('editor.giftSecret')} rows={3} maxLength={GIFT_DETAILS_MAX} value={details} onChange={(e) => onDetails(e.target.value)} />
      )}
    </Part>
  );
}

function GiftUntil({ slot, onChange }: { slot: SlotDraft | undefined; onChange: (slot: SlotDraft | null) => void }) {
  const [count, setCount] = useState(slot?.capacity ?? 1);
  const day = slot?.day ?? '';
  const make = (d: string, n: number) => (d ? onChange({ day: d, at: '', any: true, from: '', until: '', capacity: n, instant_book: false, instant_status: null }) : onChange(null));
  return (
    <div className="ch-fields">
      <DateField label={t('editor.lastDay')} wrong={t('common.dateWrong')} value={day} onChange={(d) => make(d, count)} />
      <TextField label={t('editor.howMany')} icon="gift" type="number" min={1} max={200} value={count ? String(count) : ''} onChange={(e) => { const n = Number(e.target.value); setCount(n); make(day, Math.max(1, n)); }} />
    </div>
  );
}

type Person = { username: string; name: string; image_url: string | null; audience: number; badge: { tier: string; label: string } | null };

/** Creators who fit, to tick. */
export function PeopleToInvite({ people, chosen, onChange }: { people: Person[]; chosen: string[]; onChange: (usernames: string[]) => void }) {
  return (
    <Card tone="list" padding="none">
      {people.map((p) => {
        const on = chosen.includes(p.username);
        const flip = () => onChange(on ? chosen.filter((u) => u !== p.username) : [...chosen, p.username].slice(0, INVITES_MAX));
        return (
          <div key={p.username} className={cx('flex items-center gap-3 py-2 pr-2 pl-4', !on && chosen.length >= INVITES_MAX && 'opacity-50')}>
            <button type="button" tabIndex={-1} aria-hidden="true" onClick={flip} className="flex min-w-0 flex-1 items-center gap-3 text-left">
              <Avatar size="sm" name={p.name} src={p.image_url ?? undefined} elite={isTop(p.badge)} />
              <span className="min-w-0">
                <span className="block truncate font-display">{p.name}</span>
                <span className="block text-sm text-fg-muted">{[p.badge?.label, shortCount(p.audience)].filter(Boolean).join(' · ')}</span>
              </span>
            </button>
            <Checkbox label={p.name} checked={on} onCheckedChange={flip} />
          </div>
        );
      })}
    </Card>
  );
}
