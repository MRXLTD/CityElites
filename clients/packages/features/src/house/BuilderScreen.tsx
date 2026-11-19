import { t } from '@collabhub/i18n';
import { Banner, Button, Cover, Icon, PageHeader, Skeleton, Switch, TextArea, TextField } from '@collabhub/ui';
import { useRef, useState } from 'react';
import { CoverPicker, type CoverPickerHandle } from './CoverPicker';
import { errorMessage } from '../errors';
import { useHouseOptions, usePublish, useStageCover, type BuilderBody } from './queries';

type Slot = { starts_at: string; capacity: number; instant_book: boolean };
const PLATFORMS = ['instagram', 'tiktok', 'youtube'] as const;

function Chips<T extends string | number>({ items, selected, onToggle }: { items: { value: T; label: string }[]; selected: T[]; onToggle: (v: T) => void }) {
  return (
    <div className="flex flex-wrap gap-2">
      {items.map((it) => (
        <button
          key={String(it.value)}
          type="button"
          aria-pressed={selected.includes(it.value)}
          onClick={() => onToggle(it.value)}
          className="ch-caps rounded-control bg-transparent px-4 py-2.5 text-xs text-fg ring-1 ring-border-strong outline-focus transition-colors transition-base focus-visible:outline-2 aria-pressed:bg-action-gradient aria-pressed:text-action-fg aria-pressed:ring-0"
        >
          {it.label}
        </button>
      ))}
    </div>
  );
}

const toggle = <T,>(list: T[], v: T): T[] => (list.includes(v) ? list.filter((x) => x !== v) : [...list, v]);

function Group({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <section className="flex flex-col gap-3">
      <h2 className="ch-caps text-xs text-fg-muted">{title}</h2>
      {children}
    </section>
  );
}

export function BuilderScreen({ onBack, onPublished }: { onBack: () => void; onPublished: (code: string) => void }) {
  const options = useHouseOptions();
  const publish = usePublish();
  const stage = useStageCover();
  const picker = useRef<CoverPickerHandle>(null);
  const [cover, setCover] = useState<{ token: string; url: string } | null>(null);
  const [coverMissing, setCoverMissing] = useState(false);
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [brief, setBrief] = useState('');
  const [type, setType] = useState<'review' | 'advertisement'>('review');
  const [payment, setPayment] = useState<'comped' | 'cash' | 'both'>('comped');
  const [cashAmount, setCashAmount] = useState('');
  const [cashDescription, setCashDescription] = useState('');
  const [compedDescription, setCompedDescription] = useState('');
  const [minFollowers, setMinFollowers] = useState('');
  const [platforms, setPlatforms] = useState<string[]>(['instagram']);
  const [niches, setNiches] = useState<number[]>([]);
  const [guests, setGuests] = useState(1);
  const [allowAll, setAllowAll] = useState(true);
  const [locationIds, setLocationIds] = useState<number[]>([]);
  const [allowIneligible, setAllowIneligible] = useState(false);
  const [slots, setSlots] = useState<Slot[]>([{ starts_at: '', capacity: 2, instant_book: false }]);

  if (options.isPending) return <div className="p-5"><Skeleton className="h-96 rounded-xl" /></div>;
  if (options.isError) return <div className="p-5"><Banner>{errorMessage(options.error)}</Banner></div>;
  const o = options.data;
  const min = o.limits.description_min;
  const needsCash = payment !== 'comped';
  const needsComped = payment !== 'cash';

  const submit = () => {
    if (!cover) {
      setCoverMissing(true);
      document.getElementById('builder-cover')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    const body: BuilderBody = {
      cover: cover.token,
      title,
      description,
      brief,
      collaboration_type: type,
      payment_type: payment,
      cash_amount: needsCash ? Number(cashAmount) : undefined,
      cash_description: needsCash ? cashDescription : undefined,
      comped_description: needsComped ? compedDescription : undefined,
      min_followers: Number(minFollowers),
      platforms: platforms as BuilderBody['platforms'],
      niche_ids: niches,
      allow_ineligible_to_apply: allowIneligible,
      guests_allowed: guests,
      location_mode: allowAll ? 'all' : 'specific',
      location_ids: allowAll ? undefined : locationIds,
      slots: slots.filter((s) => s.starts_at).map((s) => ({ starts_at: s.starts_at, capacity: s.capacity, party_size_max: guests + 1, instant_book: s.instant_book })),
    };
    publish.mutate(body, { onSuccess: (inv) => onPublished(inv.code) });
  };

  return (
    <div className="mx-auto max-w-3xl pb-12">
      <PageHeader title={t('builder.title')} onBack={onBack} backLabel={t('common.back')} />
      <form
        className="flex flex-col gap-8 px-5 md:px-8"
        onSubmit={(e) => {
          e.preventDefault();
          submit();
        }}
      >
        <section id="builder-cover" className="flex flex-col gap-3">
          <h2 className="ch-caps text-xs text-fg-muted">{t('builder.cover')}</h2>
          {cover ? (
            <div className="relative">
              <Cover src={cover.url} alt={t('builder.cover')} />
              <Button size="sm" variant="quiet" className="absolute right-3 bottom-3 shadow-md" onClick={() => picker.current?.open()}>
                <Icon name="plus" size="sm" />
                {t('builder.changeCover')}
              </Button>
            </div>
          ) : (
            <button
              type="button"
              onClick={() => picker.current?.open()}
              className="tap flex aspect-video w-full flex-col items-center justify-center gap-2 rounded-lg bg-surface text-fg-muted ring-1 ring-border-strong ring-inset outline-focus focus-visible:outline-2 lg:aspect-21/9"
            >
              <Icon name="plus" />
              <span className="ch-caps text-xs text-fg">{t('builder.addCover')}</span>
              <span className="text-xs">{t('builder.coverHint')}</span>
            </button>
          )}
          {coverMissing && !cover ? <Banner>{t('builder.coverRequired')}</Banner> : null}
          <CoverPicker
            ref={picker}
            busy={stage.isPending}
            onCropped={(file) =>
              stage.mutateAsync(file).then((r) => {
                setCover({ token: r.cover, url: r.url });
                setCoverMissing(false);
              })
            }
          />
        </section>

        <Group title={t('builder.name')}>
          <TextField label={t('builder.name')} icon="star" value={title} onChange={(e) => setTitle(e.target.value)} maxLength={60} required />
          <TextArea label={t('builder.description')} hint={t('builder.minChars', { count: min })} value={description} onChange={(e) => setDescription(e.target.value)} maxLength={o.limits.description_max} />
          <TextArea label={t('builder.brief')} hint={t('builder.minChars', { count: min })} value={brief} onChange={(e) => setBrief(e.target.value)} maxLength={o.limits.description_max} />
        </Group>

        <Group title={t('builder.type')}>
          <Chips
            items={[
              { value: 'review', label: t('builder.typeReview') },
              { value: 'advertisement', label: t('builder.typeAd') },
            ]}
            selected={[type]}
            onToggle={setType}
          />
        </Group>

        <Group title={t('builder.payment')}>
          <Chips
            items={[
              { value: 'comped', label: t('builder.comped') },
              { value: 'cash', label: t('builder.cash') },
              { value: 'both', label: t('builder.both') },
            ]}
            selected={[payment]}
            onToggle={setPayment}
          />
          {needsComped ? <TextArea label={t('builder.compedDescription')} rows={3} value={compedDescription} onChange={(e) => setCompedDescription(e.target.value)} /> : null}
          {needsCash ? (
            <>
              <TextField label={t('builder.cashAmount')} icon="plus" type="number" min={1} value={cashAmount} onChange={(e) => setCashAmount(e.target.value)} />
              <TextArea label={t('builder.cashDescription')} rows={3} value={cashDescription} onChange={(e) => setCashDescription(e.target.value)} />
            </>
          ) : null}
        </Group>

        <Group title={t('builder.minFollowers')}>
          <TextField label={t('builder.minFollowers')} icon="user" type="number" min={o.limits.min_followers} hint={`≥ ${o.limits.min_followers.toLocaleString('en-GB')}`} value={minFollowers} onChange={(e) => setMinFollowers(e.target.value)} />
          <Chips items={PLATFORMS.map((p) => ({ value: p as string, label: p[0]!.toUpperCase() + p.slice(1) }))} selected={platforms} onToggle={(v) => setPlatforms((l) => toggle(l, v))} />
        </Group>

        <Group title={t('builder.niches')}>
          <Chips items={o.niches.map((n) => ({ value: n.id, label: n.name }))} selected={niches} onToggle={(v) => setNiches((l) => toggle(l, v))} />
        </Group>

        <Group title={t('builder.guests')}>
          <Chips items={[0, 1, 2, 3].map((n) => ({ value: n, label: String(n) }))} selected={[guests]} onToggle={setGuests} />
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
              <TextField label={t('builder.date')} icon="calendar" type="datetime-local" value={s.starts_at} onChange={(e) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, starts_at: e.target.value } : x)))} />
              <TextField label={t('builder.places')} icon="user" type="number" min={1} value={String(s.capacity)} onChange={(e) => setSlots((l) => l.map((x, j) => (j === i ? { ...x, capacity: Number(e.target.value) || 1 } : x)))} />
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
          <Button variant="secondary" onClick={() => setSlots((l) => [...l, { starts_at: '', capacity: 2, instant_book: false }])}>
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
