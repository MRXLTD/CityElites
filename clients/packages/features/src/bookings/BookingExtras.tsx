import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, Sheet, Stars, TextArea, useToast, cx } from '@collabhub/ui';
import { useState, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { formatDay, formatSlot, reuseLabel } from '../format';
import { ExtraCard, RewardsList } from '../rewards';
import { useCollabPost, type useCollaboration } from './queries';

type C = NonNullable<ReturnType<typeof useCollaboration>['data']>;

/** Blind mutual rating: stars and, if they like, a comment (user decision 2026-12-25). */
export function RatingCard({ c }: { c: C }) {
  const rate = useCollabPost<{ stars: number; comment?: string }>(c.code, 'rating');
  const toast = useToast();
  const [stars, setStars] = useState(0);
  const [comment, setComment] = useState('');
  const open = (c.available_actions as string[]).includes('rate');
  const name = (c.my_role === 'brand' ? c.creator.name : c.brand.name) ?? '';
  const r = c.rating;
  if (!open && r.my_stars === null && r.their_stars === null) return null;
  const text = (n: number) => t('rating.stars', { count: n });
  const closes = r.closes_at ? formatDay(r.closes_at) : '';

  return (
    <Card className="flex flex-col gap-4">
      <div>
        <p className="font-display text-lg">{t('rating.title')}</p>
        {open ? <p className="text-sm text-fg-muted">{t('rating.ask', { name })}{closes ? ` ${t('rating.until', { date: closes })}` : ''}</p> : null}
      </div>
      {open ? (
        <form
          className="flex flex-col gap-4"
          onSubmit={(e) => {
            e.preventDefault();
            if (stars) rate.mutate({ stars, comment: comment.trim() || undefined }, { onError: (er) => toast.show(errorMessage(er), 'error') });
          }}
        >
          <Stars value={stars} onChange={setStars} label={t('rating.starsLabel')} text={text} />
          {stars ? <TextArea label={t('rating.comment')} hint={t('rating.commentHint', { name })} rows={3} maxLength={1000} value={comment} onChange={(e) => setComment(e.target.value)} /> : null}
          <Button type="submit" disabled={!stars || rate.isPending}>
            {t('rating.send')}
          </Button>
        </form>
      ) : (
        <div className="grid gap-4 sm:grid-cols-2">
          {r.my_stars !== null ? <Given label={t('rating.mine')} stars={r.my_stars} comment={r.my_comment} text={text} /> : null}
          {r.their_stars !== null ? <Given label={t('rating.theirs', { name })} stars={r.their_stars} comment={r.their_comment} text={text} /> : null}
          {r.their_stars === null ? <p className="text-sm text-fg-muted">{r.revealed ? t('rating.none', { name }) : t('rating.thanks', { name, date: closes })}</p> : null}
        </div>
      )}
    </Card>
  );
}

function Given({ label, stars, comment, text }: { label: string; stars: number; comment: string | null; text: (n: number) => string }) {
  return (
    <div className="flex flex-col items-start gap-2">
      <span className="ch-caps text-2xs text-fg-muted">{label}</span>
      <Stars value={stars} label={label} text={text} />
      {comment ? <p className="text-sm whitespace-pre-line text-fg">{comment}</p> : null}
    </div>
  );
}

/**
 * What a booking asks of you apart from its usual buttons: whether the visit
 * took place, an objection, content that is late, changed terms (user
 * decisions 2026-12-25).
 */
export function BookingQuestions({ c }: { c: C }) {
  const toast = useToast();
  const arrival = useCollabPost<{ came: boolean }>(c.code, 'arrival');
  const objection = useCollabPost<{ note: string }>(c.code, 'objection');
  const extend = useCollabPost<{ days: number }>(c.code, 'delivery/extend');
  const close = useCollabPost(c.code, 'delivery/close');
  const terms = useCollabPost<{ accept: boolean }>(c.code, 'terms');
  const [objecting, setObjecting] = useState(false);
  const [note, setNote] = useState('');
  const actions = c.available_actions as string[];
  const brand = c.my_role === 'brand';
  const name = (brand ? c.creator.name : c.brand.name) ?? '';
  const failed = { onError: (e: unknown) => toast.show(errorMessage(e), 'error') };
  const pair = 'grid gap-3 sm:grid-cols-2 [&>button]:justify-center';

  return (
    <>
      {actions.includes('arrived') ? (
        <Question title={t(brand ? 'bookings.arrivalTitleBrand' : 'bookings.arrivalTitleCreator', { name })} body={t('bookings.arrivalBody')}>
          <div className={pair}>
            <Button disabled={arrival.isPending} onClick={() => arrival.mutate({ came: true }, failed)}>{t(brand ? 'bookings.arrivalYesBrand' : 'bookings.arrivalYes')}</Button>
            <Button variant="secondary" disabled={arrival.isPending} onClick={() => arrival.mutate({ came: false }, failed)}>{t(brand ? 'bookings.arrivalNoBrand' : 'bookings.arrivalNo')}</Button>
          </div>
        </Question>
      ) : null}
      {actions.includes('object') ? (
        <Question title={t('bookings.objectTitle', { name })} body={t('bookings.objectBody')}>
          {objecting ? (
            <>
              <TextArea label={t('bookings.objectNote')} rows={3} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} />
              <Button disabled={note.trim().length < 3 || objection.isPending} onClick={() => objection.mutate({ note: note.trim() }, { ...failed, onSuccess: () => toast.show(t('bookings.objectSent')) })}>{t('bookings.objectSend')}</Button>
            </>
          ) : (
            <Button onClick={() => setObjecting(true)}>{t('bookings.object')}</Button>
          )}
        </Question>
      ) : null}
      {c.status === 'disputed' ? (
        <Question title={t('bookings.reviewingTitle')} body={t('bookings.reviewingBody')}>
          {c.objection ? <p className="text-sm whitespace-pre-line text-fg-muted">“{c.objection}”</p> : null}
        </Question>
      ) : null}
      {actions.includes('close_undelivered') ? (
        <Question title={t('bookings.overdueTitle', { name })} body={t('bookings.overdueBody')}>
          <div className="grid grid-cols-3 gap-2 [&>button]:justify-center">
            {[3, 7, 14].map((days) => (
              <Button key={days} size="sm" variant="secondary" disabled={extend.isPending} onClick={() => extend.mutate({ days }, { ...failed, onSuccess: () => toast.show(t('bookings.extended')) })}>{t('bookings.extend', { count: days })}</Button>
            ))}
          </div>
          <Button variant="quiet" disabled={close.isPending} onClick={() => close.mutate(undefined, failed)}>{t('bookings.closeUndelivered')}</Button>
        </Question>
      ) : null}
      {!brand && c.delivery_overdue ? <Banner>{t('bookings.overdueMine', { name })}</Banner> : null}
      {c.terms_waiting ? <Banner tone="accent">{t('bookings.termsWaiting', { name })}</Banner> : null}
      {c.terms_change && actions.includes('accept_terms') ? (
        <Question title={t('bookings.termsTitle', { name })} body={t('bookings.termsBody')}>
          {c.terms_change.changed.includes('brief') ? <Changed label={t('bookings.brief')}>{c.terms_change.brief}</Changed> : null}
          {c.terms_change.changed.includes('rewards') ? <RewardsList rewards={c.terms_change.rewards} brand={c.brand.name ?? ''} /> : null}
          {c.terms_change.changed.includes('extra') && c.terms_change.extra ? <ExtraCard extra={c.terms_change.extra} /> : null}
          {c.terms_change.changed.includes('guests_allowed') ? <Changed label={t('invitation.guests')}>{String(c.terms_change.guests_allowed)}</Changed> : null}
          {c.terms_change.changed.includes('content_reuse') ? <Changed label={t('bookings.reuse')}>{reuseLabel(c.terms_change.content_reuse, false)}</Changed> : null}
          <div className={pair}>
            <Button disabled={terms.isPending} onClick={() => terms.mutate({ accept: true }, failed)}>{t('bookings.termsAccept')}</Button>
            <Button variant="secondary" disabled={terms.isPending} onClick={() => terms.mutate({ accept: false }, failed)}>{t('bookings.termsKeep')}</Button>
          </div>
        </Question>
      ) : null}
    </>
  );
}

function Question({ title, body, children }: { title: string; body: string; children?: ReactNode }) {
  return (
    <Card className="flex flex-col gap-4 ring-accent">
      <div>
        <h2 className="font-display text-lg ch-head">{title}</h2>
        <p className="mt-1 text-sm text-fg-muted">{body}</p>
      </div>
      {children}
    </Card>
  );
}

function Changed({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div>
      <p className="ch-caps text-2xs text-fg-muted">{label}</p>
      <p className="mt-1 text-sm whitespace-pre-line">{children}</p>
    </div>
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
