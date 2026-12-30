import { t } from '@collabhub/i18n';
import { RewardsEditor, rewardsFromState, rewardsToState, type RewardType } from '../rewards';
import { Banner, Button, Column, Columns, DateField, Icon, PageHeader, Switch, TextArea, TextField, cx, SkeletonForm } from '@collabhub/ui';
import { useState } from 'react';
import { GalleryEditor, type GalleryItem } from './GalleryEditor';
import { InstantBook, InstantFor } from './InstantBook';
import { Chips } from './Chips';
import { ExtraEditor, StatusChips, extraBody, extraDraft, type ExtraDraft } from './Perks';
import { errorMessage } from '../errors';
import { Problem, SeePlans } from '../Problem';
import { useHouseInvitation, useHouseOptions, usePublish, type BuilderBody, type HouseInvitation, type InstantStatus, type MinStatus } from './queries';
import { NichePicker } from '../account/NichePicker';
import { platformName, reuseLabel, slotFields } from '../format';
import { useMe } from '../session';
import { PlacePicker, type Places } from './PlacePicker';

type Slot = { day: string; at: string; capacity: number; instant_book: boolean; instant_status: string | null };
const newSlot = (): Slot => ({ day: '', at: '', capacity: 2, instant_book: false, instant_status: null });
/** Terms::REUSE. */
const REUSE = ['none', 'own', 'ads'] as const;
type Reuse = (typeof REUSE)[number];
/** Offer::GUESTS_MAX. */
const GUESTS = [0, 1, 2, 3, 4, 5];

const toggle = <T,>(list: T[], v: T): T[] => (list.includes(v) ? list.filter((x) => x !== v) : [...list, v]);

/** A titled part of the form; without a title when its fields name themselves. */
function Group({ title, children }: { title?: string; children: React.ReactNode }) {
  return (
    <section className="flex flex-col gap-3">
      {title ? <h2 className="ch-caps text-xs text-fg-muted">{title}</h2> : null}
      {children}
    </section>
  );
}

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

type Options = NonNullable<ReturnType<typeof useHouseOptions>['data']>;

/** Short at first: photos, a name, what the creator gets and gives, where and when. The rest waits under More options. */
function Builder({ options: o, source, onBack, onPublished }: { options: Options; source?: HouseInvitation; onBack: () => void; onPublished: (code: string) => void }) {
  const publish = usePublish();
  const waiting = useMe().data?.brand_waiting ?? false;
  // As many live invitations as the plan includes: said before anything is filled in.
  const full = o.plan.full !== null;
  const [photos, setPhotos] = useState<GalleryItem[]>(source?.images ?? []);
  const [coverMissing, setCoverMissing] = useState(false);
  const [title, setTitle] = useState(source?.title ?? '');
  const [description, setDescription] = useState(source?.description ?? '');
  const [brief, setBrief] = useState(source?.brief ?? '');
  const [type, setType] = useState<'review' | 'advertisement' | 'attendance'>((source?.collaboration_type as 'review' | undefined) ?? 'review');
  const [rewards, setRewards] = useState<Partial<Record<RewardType, string>>>(source ? rewardsToState(source.rewards) : { experience: '' });
  const [minFollowers, setMinFollowers] = useState(String(source?.min_followers ?? o.limits.min_followers));
  const [platforms, setPlatforms] = useState<string[]>(source?.platforms ?? o.platforms.map(String));
  const [niches, setNiches] = useState<number[]>(source?.niche_ids ?? []);
  const [guests, setGuests] = useState(source?.guests_allowed ?? 1);
  const [deliverDays, setDeliverDays] = useState(source?.deliver_days ?? 14);
  const [reuse, setReuse] = useState<Reuse>((source?.content_reuse as Reuse | undefined) ?? 'none');
  const [repeats, setRepeats] = useState(source?.repeat_allowed ?? false);
  const [more, setMore] = useState(false);
  const [places, setPlaces] = useState<Places>({ all: source?.location_mode !== 'specific', ids: source?.locations.map((l) => l.id) ?? [] });
  const [allowIneligible, setAllowIneligible] = useState(source?.allow_ineligible_to_apply ?? false);
  const [minStatus, setMinStatus] = useState<string | null>(source?.min_status ?? null);
  const [extra, setExtra] = useState<ExtraDraft>(extraDraft(source?.extra));
  const [slots, setSlots] = useState<Slot[]>([newSlot()]);

  const min = o.limits.description_min;

  const submit = () => {
    if (photos.length === 0) {
      setCoverMissing(true);
      document.getElementById('builder-cover')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    const body: BuilderBody = {
      images: photos.map((p) => p.key),
      title,
      description: description.trim() || undefined,
      brief,
      collaboration_type: type,
      rewards: rewardsFromState(rewards),
      min_followers: Number(minFollowers),
      platforms: platforms as BuilderBody['platforms'],
      niche_ids: niches,
      allow_ineligible_to_apply: allowIneligible,
      guests_allowed: guests,
      deliver_days: deliverDays as never,
      content_reuse: reuse,
      repeat_allowed: repeats,
      min_status: minStatus as MinStatus,
      extra: extraBody(extra),
      location_mode: places.all ? 'all' : 'specific',
      location_ids: places.all ? undefined : places.ids,
      slots: slots.filter((s) => s.day).map((s) => ({ ...slotFields(s.day, s.at), capacity: s.capacity, party_size_max: guests + 1, instant_book: s.instant_book, instant_status: s.instant_book ? (s.instant_status as InstantStatus) : null })),
    };
    publish.mutate(body, { onSuccess: (inv) => onPublished(inv.code) });
  };

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader eyebrow={t('builder.eyebrow')} title={t(source ? 'builder.repeatTitle' : 'builder.title')} subtitle={source ? t('builder.repeatHint') : undefined} onBack={onBack} backLabel={t('common.back')} />
      <form
        className="flex flex-col gap-8 px-5 md:px-8"
        onSubmit={(e) => {
          e.preventDefault();
          if (!waiting && !full) submit();
        }}
      >
        {waiting ? <Banner tone="notice">{t('setup.waitingPublish')}</Banner> : null}
        {!waiting && full ? <Banner tone="notice">{o.plan.full}<SeePlans /></Banner> : null}
        <Columns>
        <Column>
        <section id="builder-cover" className="flex flex-col gap-3">
          <h2 className="ch-caps text-xs text-fg-muted">{t('builder.photos')}</h2>
          <GalleryEditor
            items={photos}
            onChange={(next) => {
              setPhotos(next);
              if (next.length) setCoverMissing(false);
            }}
          />
          {coverMissing && photos.length === 0 ? <Banner>{t('builder.coverRequired')}</Banner> : null}
        </section>

        <Group>
          <TextField label={t('builder.name')} icon="star" value={title} onChange={(e) => setTitle(e.target.value)} maxLength={60} required />
          <TextArea label={t('builder.brief')} hint={t('builder.minChars', { count: min })} value={brief} onChange={(e) => setBrief(e.target.value)} maxLength={o.limits.description_max} />
        </Group>

        </Column>

        <Column>
        <Group title={t('builder.rewards')}>
          <p className="-mt-1 px-1 text-xs text-fg-muted">{t('builder.rewardsHint')}</p>
          <RewardsEditor value={rewards} onChange={setRewards} />
        </Group>

        {o.locations.length > 1 ? (
          <Group title={t('builder.locations')}>
            <PlacePicker locations={o.locations} value={places} onChange={setPlaces} />
          </Group>
        ) : null}

        <Group title={t('builder.dates')}>
          {slots.map((s, i) => (
            <div key={i} className="flex flex-col gap-3 rounded-lg bg-surface p-4 ring-1 ring-border">
              <div className="ch-fields">
                <DateField label={t('builder.date')} wrong={t('common.dateWrong')} value={s.day} onChange={(day) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, day } : x)))} />
                <TextField label={t('builder.time')} hint={t('builder.timeHint')} icon="time" type="time" value={s.at} onChange={(e) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, at: e.target.value } : x)))} />
                <TextField label={t('builder.places')} icon="user" type="number" min={1} value={String(s.capacity)} onChange={(e) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, capacity: Number(e.target.value) || 1 } : x)))} />
              </div>
              <div className="flex min-h-9 items-center justify-between gap-3 text-sm font-display">
                <InstantBook id={`instant-${i}`} checked={s.instant_book} onChange={(v) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, instant_book: v } : x)))} />
                {slots.length > 1 ? (
                  <Button size="sm" variant="quiet" onClick={() => setSlots((l) => l.filter((_, j) => j !== i))}>
                    {t('builder.removeDate')}
                  </Button>
                ) : null}
              </div>
              <InstantFor on={s.instant_book} value={s.instant_status} onChange={(v) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, instant_status: v } : x)))} />
            </div>
          ))}
          <Button variant="secondary" onClick={() => setSlots((l) => [...l, newSlot()])}>
            {t('builder.addDate')}
          </Button>
        </Group>
        </Column>
        </Columns>

        <section className="flex flex-col gap-8 rounded-lg bg-surface p-4 ring-1 ring-border md:p-6">
          <button type="button" aria-expanded={more} onClick={() => setMore((x) => !x)} className="tap flex items-center gap-4 text-left outline-focus focus-visible:outline-2">
            <span className="min-w-0 flex-1">
              <span className="block font-display text-lg">{t('builder.more')}</span>
              <span className="mt-1 block text-sm text-fg-muted">{t('builder.moreHint')}</span>
            </span>
            <Icon name="chevron" className={cx('text-fg-muted transition-transform transition-base', more ? '-rotate-90' : 'rotate-90')} />
          </button>
          {more ? (
            <Columns>
              <Column>
              <TextArea label={t('builder.description')} value={description} onChange={(e) => setDescription(e.target.value)} maxLength={o.limits.description_max} />
              <Group title={t('builder.type')}>
                <Chips
                  items={[
                    { value: 'review', label: t('builder.typeReview') },
                    { value: 'advertisement', label: t('builder.typeAd') },
                    { value: 'attendance', label: t('builder.typeAttendance') },
                  ]}
                  selected={[type]}
                  onToggle={setType}
                />
              </Group>

              <Group title={t('builder.minFollowers')}>
                <TextField label={t('builder.minFollowers')} hideLabel icon="user" type="number" min={o.limits.min_followers} hint={t('builder.minFollowersHint', { count: o.limits.min_followers.toLocaleString('en-GB') })} value={minFollowers} onChange={(e) => setMinFollowers(e.target.value)} />
                <Chips items={o.platforms.map((p) => ({ value: String(p), label: platformName(String(p)) }))} selected={platforms} onToggle={(v) => setPlatforms((l) => toggle(l, v))} />
              </Group>

              <Group title={t('builder.niches')}>
                <NichePicker niches={o.niches} chosen={niches} max={o.limits.max_niches} onChange={setNiches} />
                <p className="text-sm text-fg-muted">{t('builder.nichesHint', { max: o.limits.max_niches })}</p>
              </Group>

              </Column>
              <Column>
              <Group title={t('builder.openTo')}>
                <StatusChips value={minStatus} everyone={t('builder.openToAll')} onChange={setMinStatus} />
                <p className="text-sm text-fg-muted">{t('builder.openToHint')}</p>
              </Group>

              <Group title={t('builder.guests')}>
                <Chips items={GUESTS.map((n) => ({ value: n, label: String(n) }))} selected={[guests]} onToggle={setGuests} />
              </Group>

              <Group title={t('builder.extra')}>
                <ExtraEditor value={extra} onChange={setExtra} />
              </Group>

              {type !== 'attendance' ? (
                <>
                  <Group title={t('builder.deliverDays')}>
                    <Chips items={[3, 7, 14, 30].map((n) => ({ value: n, label: t('builder.days', { count: n }) }))} selected={[deliverDays]} onToggle={setDeliverDays} />
                  </Group>
                  <Group title={t('builder.reuse')}>
                    <Chips items={REUSE.map((r) => ({ value: r, label: reuseLabel(r, true) }))} selected={[reuse]} onToggle={setReuse} />
                  </Group>
                </>
              ) : null}
              <div className="flex items-center gap-3 text-sm font-display">
                <Switch id="repeat-allowed" checked={repeats} onCheckedChange={setRepeats} label={t('builder.repeatAllowed')} />
                <label htmlFor="repeat-allowed">{t('builder.repeatAllowed')}</label>
              </div>
              <div className="flex items-center gap-3 text-sm font-display">
                <Switch id="allow-ineligible" checked={allowIneligible} onCheckedChange={setAllowIneligible} label={t('builder.allowIneligible')} />
                <label htmlFor="allow-ineligible">{t('builder.allowIneligible')}</label>
              </div>
              </Column>
            </Columns>
          ) : null}
        </section>

        {publish.isError ? <Problem error={publish.error} /> : null}
        <Button type="submit" size="lg" disabled={publish.isPending || waiting || full}>
          {publish.isPending ? t('builder.publishing') : t('builder.publish')}
        </Button>
      </form>
    </div>
  );
}
