import { t } from '@collabhub/i18n';
import { RewardsEditor, rewardsFromState, type RewardType } from '../rewards';
import { Banner, Button, PageHeader, Skeleton, Switch, TextArea, TextField } from '@collabhub/ui';
import { useState } from 'react';
import { GalleryEditor, type GalleryItem } from './GalleryEditor';
import { errorMessage } from '../errors';
import { useHouseOptions, usePublish, type BuilderBody } from './queries';
import { NichePicker } from '../account/NichePicker';
import { platformName, slotFields } from '../format';

type Slot = { day: string; at: string; capacity: number; instant_book: boolean };
/** Offer::GUESTS_MAX. */
const GUESTS = [0, 1, 2, 3, 4, 5];

/** Pills to pick from. */
function Chips<T extends string | number>({ items, selected, onToggle }: { items: { value: T; label: string }[]; selected: T[]; onToggle: (v: T) => void }) {
  return (
    <div className="flex flex-wrap gap-2">
      {items.map((it) => (
        <button
          key={String(it.value)}
          type="button"
          aria-pressed={selected.includes(it.value)}
          onClick={() => onToggle(it.value)}
          className="ch-caps rounded-control bg-transparent px-4 py-2.5 text-xs text-fg ring-1 ring-border-strong outline-focus transition-colors transition-base focus-visible:outline-2 disabled:opacity-40 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
        >
          {it.label}
        </button>
      ))}
    </div>
  );
}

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

export function BuilderScreen({ onBack, onPublished }: { onBack: () => void; onPublished: (code: string) => void }) {
  const options = useHouseOptions();
  const publish = usePublish();
  const [photos, setPhotos] = useState<GalleryItem[]>([]);
  const [coverMissing, setCoverMissing] = useState(false);
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [brief, setBrief] = useState('');
  const [type, setType] = useState<'review' | 'advertisement' | 'attendance'>('review');
  const [rewards, setRewards] = useState<Partial<Record<RewardType, string>>>({ experience: '' });
  const [minFollowers, setMinFollowers] = useState('');
  const [platforms, setPlatforms] = useState<string[]>(['instagram']);
  const [niches, setNiches] = useState<number[]>([]);
  const [guests, setGuests] = useState(1);
  const [allowAll, setAllowAll] = useState(true);
  const [locationIds, setLocationIds] = useState<number[]>([]);
  const [allowIneligible, setAllowIneligible] = useState(false);
  const [slots, setSlots] = useState<Slot[]>([{ day: '', at: '', capacity: 2, instant_book: false }]);

  if (options.isPending) return <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>;
  if (options.isError) return <div className="p-5"><Banner>{errorMessage(options.error)}</Banner></div>;
  const o = options.data;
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
      description,
      brief,
      collaboration_type: type,
      rewards: rewardsFromState(rewards),
      min_followers: Number(minFollowers),
      platforms: platforms as BuilderBody['platforms'],
      niche_ids: niches,
      allow_ineligible_to_apply: allowIneligible,
      guests_allowed: guests,
      location_mode: allowAll ? 'all' : 'specific',
      location_ids: allowAll ? undefined : locationIds,
      slots: slots.filter((s) => s.day).map((s) => ({ ...slotFields(s.day, s.at), capacity: s.capacity, party_size_max: guests + 1, instant_book: s.instant_book })),
    };
    publish.mutate(body, { onSuccess: (inv) => onPublished(inv.code) });
  };

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader title={t('builder.title')} onBack={onBack} backLabel={t('common.back')} />
      <form
        className="flex flex-col gap-8 px-5 md:px-8"
        onSubmit={(e) => {
          e.preventDefault();
          submit();
        }}
      >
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
          <TextArea label={t('builder.description')} hint={t('builder.minChars', { count: min })} value={description} onChange={(e) => setDescription(e.target.value)} maxLength={o.limits.description_max} />
          <TextArea label={t('builder.brief')} hint={t('builder.minChars', { count: min })} value={brief} onChange={(e) => setBrief(e.target.value)} maxLength={o.limits.description_max} />
        </Group>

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

        <Group title={t('builder.rewards')}>
          <p className="-mt-1 px-1 text-xs text-fg-muted">{t('builder.rewardsHint')}</p>
          <RewardsEditor value={rewards} onChange={setRewards} />
        </Group>

        <Group title={t('builder.minFollowers')}>
          <TextField label={t('builder.minFollowers')} hideLabel icon="user" type="number" min={o.limits.min_followers} hint={t('builder.minFollowersHint', { count: o.limits.min_followers.toLocaleString('en-GB') })} value={minFollowers} onChange={(e) => setMinFollowers(e.target.value)} />
          <Chips items={o.platforms.map((p) => ({ value: String(p), label: platformName(String(p)) }))} selected={platforms} onToggle={(v) => setPlatforms((l) => toggle(l, v))} />
        </Group>

        <Group title={t('builder.niches')}>
          <NichePicker niches={o.niches} chosen={niches} max={o.limits.max_niches} onChange={setNiches} />
          <p className="text-sm text-fg-muted">{t('builder.nichesHint', { max: o.limits.max_niches })}</p>
        </Group>

        <Group title={t('builder.guests')}>
          <Chips items={GUESTS.map((n) => ({ value: n, label: String(n) }))} selected={[guests]} onToggle={setGuests} />
        </Group>

        {o.locations.length > 1 ? (
          <Group title={t('builder.locations')}>
            <Chips
              items={[{ value: 0, label: t('builder.allLocations') }, ...o.locations.map((l) => ({ value: l.id, label: l.city ?? l.address }))]}
              selected={allowAll ? [0] : locationIds}
              onToggle={(v) => {
                if (v === 0) return setAllowAll(true);
                setAllowAll(false);
                setLocationIds((l) => toggle(l, v));
              }}
            />
          </Group>
        ) : null}

        <Group title={t('builder.dates')}>
          {slots.map((s, i) => (
            <div key={i} className="flex flex-col gap-3 rounded-lg bg-surface p-4 ring-1 ring-border">
              <div className="grid gap-3 md:grid-cols-3">
                <TextField label={t('builder.date')} icon="calendar" type="date" value={s.day} onChange={(e) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, day: e.target.value } : x)))} />
                <TextField label={t('builder.time')} hint={t('builder.timeHint')} icon="time" type="time" value={s.at} onChange={(e) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, at: e.target.value } : x)))} />
                <TextField label={t('builder.places')} icon="user" type="number" min={1} value={String(s.capacity)} onChange={(e) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, capacity: Number(e.target.value) || 1 } : x)))} />
              </div>
              <div className="flex items-center justify-between gap-3 text-sm font-display">
                <span className="flex items-center gap-3">
                  <Switch id={`instant-${i}`} checked={s.instant_book} onCheckedChange={(v) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, instant_book: v } : x)))} label={t('builder.instantBook')} />
                  <label htmlFor={`instant-${i}`}>{t('builder.instantBook')}</label>
                </span>
                {slots.length > 1 ? (
                  <Button size="sm" variant="quiet" onClick={() => setSlots((l) => l.filter((_, j) => j !== i))}>
                    {t('builder.removeDate')}
                  </Button>
                ) : null}
              </div>
            </div>
          ))}
          <Button variant="secondary" onClick={() => setSlots((l) => [...l, { day: '', at: '', capacity: 2, instant_book: false }])}>
            {t('builder.addDate')}
          </Button>
        </Group>

        <div className="flex items-center gap-3 text-sm font-display">
          <Switch id="allow-ineligible" checked={allowIneligible} onCheckedChange={setAllowIneligible} label={t('builder.allowIneligible')} />
          <label htmlFor="allow-ineligible">{t('builder.allowIneligible')}</label>
        </div>

        {publish.isError ? <Banner>{errorMessage(publish.error)}</Banner> : null}
        <Button type="submit" size="lg" disabled={publish.isPending}>
          {publish.isPending ? t('builder.publishing') : t('builder.publish')}
        </Button>
      </form>
    </div>
  );
}
