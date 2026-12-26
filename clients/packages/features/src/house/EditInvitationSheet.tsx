import { t } from '@collabhub/i18n';
import { Banner, Button, SegmentedControl, Sheet, Switch, TextArea, TextField, cx, useToast } from '@collabhub/ui';
import { RewardsEditor, rewardsFromState, rewardsToState, type RewardType } from '../rewards';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { reuseLabel } from '../format';
import type { useHouseInvitation} from './queries';
import { PlacePicker, type Places } from './PlacePicker';
import { ExtraEditor, StatusChips, extraBody, extraDraft, noExtra, type ExtraDraft } from './Perks';
import { useHouseOptions, useUpdateInvitation } from './queries';

type Inv = NonNullable<ReturnType<typeof useHouseInvitation>['data']>;

/** The original edit-offer wizard as one drawer: every field the brand set when publishing. */
export function EditInvitationSheet({ inv, open, onOpenChange }: { inv: Inv; open: boolean; onOpenChange: (o: boolean) => void }) {
  const save = useUpdateInvitation(inv.code);
  const options = useHouseOptions();
  const toast = useToast();
  const [f, setF] = useState<Record<string, string>>({});
  const [allow, setAllow] = useState(false);
  const [rewards, setRewards] = useState<Partial<Record<RewardType, string>>>({});
  const [places, setPlaces] = useState<Places>({ all: true, ids: [] });
  const [deliverDays, setDeliverDays] = useState(14);
  const [reuse, setReuse] = useState('none');
  const [repeats, setRepeats] = useState(false);
  const [minStatus, setMinStatus] = useState<string | null>(null);
  const [extra, setExtra] = useState<ExtraDraft>(noExtra);
  const limits = options.data?.limits;
  const own = options.data?.locations ?? [];

  useEffect(() => {
    if (!open) return;
    setF({
      title: inv.title,
      description: inv.description,
      brief: inv.brief,
      min_followers: inv.min_followers != null ? String(inv.min_followers) : '',
      guests_allowed: String(inv.guests_allowed),
    });
    setAllow(inv.allow_ineligible_to_apply);
    setRewards(rewardsToState(inv.rewards));
    setDeliverDays(inv.deliver_days);
    setReuse(inv.content_reuse);
    setRepeats(inv.repeat_allowed);
    setMinStatus(inv.min_status);
    setExtra(extraDraft(inv.extra));
    setPlaces({ all: inv.location_mode === 'all', ids: inv.locations.map((l) => l.id) });
  }, [open, inv]);

  const set = (k: string) => (e: { target: { value: string } }) => setF((x) => ({ ...x, [k]: e.target.value }));
  const err = (k: string) => (save.error as { error?: { context?: { errors?: Record<string, string[]> } } } | null)?.error?.context?.errors?.[k]?.[0];
  const hint = limits ? t('builder.minChars', { count: limits.description_min }) : undefined;

  const submit = () =>
    save.mutate(
      {
        title: f.title ?? '',
        description: f.description ?? '',
        brief: f.brief ?? '',
        rewards: rewardsFromState(rewards),
        ...(f.min_followers ? { min_followers: Number(f.min_followers) } : {}),
        guests_allowed: Number(f.guests_allowed || 0),
        allow_ineligible_to_apply: allow,
        deliver_days: deliverDays,
        content_reuse: reuse,
        repeat_allowed: repeats,
        min_status: minStatus,
        extra: extraBody(extra),
        ...(own.length > 1 ? (places.all ? { location_mode: 'all' } : { location_mode: 'specific', location_ids: places.ids }) : {}),
      },
      { onSuccess: () => { onOpenChange(false); toast.show(t('builder.saved')); }, onError: (e) => toast.show(errorMessage(e), 'error') },
    );

  return (
    <Sheet
      open={open}
      onOpenChange={onOpenChange}
      title={t('builder.editTitle')}
      closeLabel={t('common.close')}
      footer={<Button size="lg" disabled={save.isPending} onClick={submit}>{t('builder.saveChanges')}</Button>}
    >
      <div className="flex flex-col gap-4">
        {inv.counts.upcoming > 0 ? <Banner tone="accent">{t('builder.termsNote')}</Banner> : null}
        <TextField label={t('builder.name')} value={f.title ?? ''} onChange={set('title')} maxLength={60} error={err('title')} />
        <TextArea label={t('builder.description')} value={f.description ?? ''} onChange={set('description')} maxLength={limits?.description_max} error={err('description')} />
        <TextArea label={t('builder.brief')} hint={hint} value={f.brief ?? ''} onChange={set('brief')} maxLength={limits?.description_max} error={err('brief')} />
        <div className="flex flex-col gap-2">
          <span className="ch-caps px-1 text-2xs text-fg-muted">{t('builder.rewards')}</span>
          <RewardsEditor value={rewards} onChange={setRewards} errors={(type) => err(`rewards.${rewardsFromState(rewards).findIndex((r) => r.type === type)}.details`)} />
          {err('rewards') ? <p className="px-1 text-xs text-negative">{err('rewards')}</p> : null}
        </div>
        <div className="grid grid-cols-2 gap-3">
          <TextField label={t('builder.minFollowers')} icon="user" type="number" min={limits?.min_followers} value={f.min_followers ?? ''} onChange={set('min_followers')} error={err('min_followers')} />
          <TextField label={t('builder.guests')} type="number" min={0} max={5} value={f.guests_allowed ?? ''} onChange={set('guests_allowed')} error={err('guests_allowed')} />
        </div>
        <div className="flex flex-col gap-2">
          <span className="ch-caps px-1 text-2xs text-fg-muted">{t('builder.openTo')}</span>
          <StatusChips value={minStatus} everyone={t('builder.openToAll')} onChange={setMinStatus} />
          <p className="px-1 text-xs text-fg-muted">{t('builder.openToHint')}</p>
        </div>
        <div className="flex flex-col gap-2">
          <span className="ch-caps px-1 text-2xs text-fg-muted">{t('builder.extra')}</span>
          <ExtraEditor value={extra} onChange={setExtra} />
        </div>
        {own.length > 1 ? (
          <div className="flex flex-col gap-2">
            <span className="ch-caps px-1 text-2xs text-fg-muted">{t('builder.locations')}</span>
            <PlacePicker locations={own} value={places} onChange={setPlaces} />
          </div>
        ) : null}
        {inv.collaboration_type !== 'attendance' ? (
          <>
            <div className="flex flex-col gap-2">
              <span className="ch-caps px-1 text-2xs text-fg-muted">{t('builder.deliverDays')}</span>
              <SegmentedControl block label={t('builder.deliverDays')} value={String(deliverDays)} onValueChange={(v) => setDeliverDays(Number(v))} options={[3, 7, 14, 30].map((n) => ({ value: String(n), label: t('builder.days', { count: n }) }))} />
            </div>
            <div role="radiogroup" aria-label={t('builder.reuse')} className="flex flex-col gap-2">
              <span className="ch-caps px-1 text-2xs text-fg-muted">{t('builder.reuse')}</span>
              {['none', 'own', 'ads'].map((r) => (
                <button key={r} type="button" role="radio" aria-checked={reuse === r} onClick={() => setReuse(r)} className={cx('tap rounded-md px-4 py-3 text-left text-sm outline-focus ring-1 focus-visible:outline-2', reuse === r ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border')}>
                  {reuseLabel(r, true)}
                </button>
              ))}
            </div>
          </>
        ) : null}
        <div className="flex items-center justify-between gap-4 rounded-md bg-surface px-4 py-3 ring-1 ring-border">
          <label htmlFor="repeat-edit" className="text-sm">{t('builder.repeatAllowed')}</label>
          <Switch id="repeat-edit" checked={repeats} onCheckedChange={setRepeats} label={t('builder.repeatAllowed')} />
        </div>
        <div className="flex items-center justify-between gap-4 rounded-md bg-surface px-4 py-3 ring-1 ring-border">
          <label htmlFor="allow-inel" className="text-sm">{t('builder.allowIneligible')}</label>
          <Switch id="allow-inel" checked={allow} onCheckedChange={setAllow} label={t('builder.allowIneligible')} />
        </div>
      </div>
    </Sheet>
  );
}
