import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, Sheet, useToast, cx } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { formatSlot } from '../format';
import { useCollabPost, type useCollaboration } from './queries';

type C = NonNullable<ReturnType<typeof useCollaboration>['data']>;

/** Blind mutual rating, as in the original app's rate sheet. */
export function RatingCard({ c }: { c: C }) {
  const rate = useCollabPost<{ positive: boolean }>(c.code, 'rating');
  const toast = useToast();
  const actions = c.available_actions as string[];
  const other = (c.my_role === 'brand' ? c.creator.name : c.brand.name) ?? '';
  const answer = (v: boolean) => (v ? t('rating.yes') : t('rating.no')).toLowerCase();
  const r = c.rating;
  if (!actions.includes('rate') && r.mine === null) return null;

  return (
    <Card className="flex flex-col gap-4">
      <div className="flex items-center gap-3">
        <span className="flex size-10 items-center justify-center rounded-round bg-accent-soft text-accent">
          <Icon name="star" />
        </span>
        <div className="min-w-0">
          <p className="font-display text-lg">{t('rating.title')}</p>
          <p className="text-sm text-fg-muted">{c.my_role === 'brand' ? t('rating.askBrand', { name: other }) : t('rating.askCreator', { name: other })}</p>
        </div>
      </div>
      {actions.includes('rate') ? (
        <div className="grid grid-cols-2 gap-3">
          {[true, false].map((v) => (
            <Button
              key={String(v)}
              variant={v ? 'primary' : 'secondary'}
              disabled={rate.isPending}
              onClick={() => rate.mutate({ positive: v }, { onSuccess: () => toast.show(t('rating.thanks')), onError: (e) => toast.show(errorMessage(e), 'error') })}
            >
              {v ? t('rating.yes') : t('rating.no')}
            </Button>
          ))}
        </div>
      ) : (
        <div className="flex flex-col gap-1 text-sm">
          {r.mine !== null ? <p className="text-fg">{t('rating.youSaid', { answer: answer(r.mine) })}</p> : null}
          {r.revealed && r.theirs !== null ? <p className="text-accent">{t('rating.theySaid', { name: other, answer: answer(r.theirs) })}</p> : <p className="text-fg-muted">{t('rating.thanks')}</p>}
        </div>
      )}
    </Card>
  );
}

/** Propose / answer another date (the original reschedule flow), within the invitation's open dates. */
export function RescheduleCard({ c }: { c: C }) {
  const toast = useToast();
  const propose = useCollabPost<{ slot_id: number }>(c.code, 'reschedule');
  const accept = useCollabPost(c.code, 'reschedule/accept');
  const decline = useCollabPost(c.code, 'reschedule/decline');
  const [open, setOpen] = useState(false);
  const [pick, setPick] = useState<number | null>(null);
  const actions = c.available_actions as string[];
  const other = (c.my_role === 'brand' ? c.creator.name : c.brand.name) ?? '';
  const failed = (e: unknown) => toast.show(errorMessage(e), 'error');

  if (c.reschedule) {
    const date = c.reschedule.starts_at ? formatSlot(c.reschedule.starts_at, c.reschedule.any_time) : '';
    return (
      <Card className="flex flex-col gap-3 ring-accent">
        <p className="flex items-center gap-2 font-display text-base">
          <Icon name="calendar" size="sm" className="text-accent" />
          {c.reschedule.by_me ? t('reschedule.pendingMine', { date }) : t('reschedule.pendingTheirs', { name: other, date })}
        </p>
        <div className="flex flex-wrap gap-2">
          {actions.includes('accept_reschedule') ? (
            <Button disabled={accept.isPending} onClick={() => accept.mutate(undefined, { onSuccess: () => toast.show(t('reschedule.accepted')), onError: failed })}>
              <Icon name="check" size="sm" />
              {t('reschedule.accept')}
            </Button>
          ) : null}
          {actions.includes('decline_reschedule') || actions.includes('withdraw_reschedule') ? (
            <Button variant="secondary" disabled={decline.isPending} onClick={() => decline.mutate(undefined, { onSuccess: () => toast.show(t('reschedule.declined'), 'info'), onError: failed })}>
              <Icon name="close" size="sm" />
              {actions.includes('withdraw_reschedule') ? t('reschedule.withdraw') : t('reschedule.decline')}
            </Button>
          ) : null}
        </div>
      </Card>
    );
  }
  if (!actions.includes('reschedule')) return null;

  return (
    <>
      {/* No other open date: dimmed and not tappable (user decision 2026-12-18). */}
      <Button variant="secondary" disabled={c.reschedule_options.length === 0} title={c.reschedule_options.length === 0 ? t('reschedule.none') : undefined} className={c.reschedule_options.length === 0 ? 'opacity-40' : undefined} onClick={() => setOpen(true)}>
        <Icon name="calendar" size="sm" />
        {t('reschedule.action')}
      </Button>
      <Sheet
        open={open}
        onOpenChange={setOpen}
        title={t('reschedule.title')}
        description={t('reschedule.hint')}
        closeLabel={t('common.close')}
        footer={
          c.reschedule_options.length ? (
            <Button
              size="lg"
              disabled={pick === null || propose.isPending}
              onClick={() => pick !== null && propose.mutate({ slot_id: pick }, { onSuccess: () => { setOpen(false); toast.show(t('reschedule.sent')); }, onError: failed })}
            >
              {t('reschedule.send')}
            </Button>
          ) : undefined
        }
      >
        {c.reschedule_options.length === 0 ? <Banner tone="accent">{t('reschedule.none')}</Banner> : null}
        <div role="radiogroup" aria-label={t('reschedule.title')} className="grid gap-2 sm:grid-cols-2">
          {c.reschedule_options.map((s) => (
            <button
              key={s.id}
              type="button"
              role="radio"
              aria-checked={pick === s.id}
              onClick={() => setPick(s.id)}
              className={cx(
                'tap rounded-md px-4 py-3 text-left font-display text-sm outline-focus ring-1 transition-colors transition-base active:scale-98 focus-visible:outline-2',
                pick === s.id ? 'bg-action-gradient text-action-fg ring-transparent' : 'bg-surface text-fg ring-border',
              )}
            >
              {formatSlot(s.starts_at, s.any_time)}
            </button>
          ))}
        </div>
      </Sheet>
    </>
  );
}
