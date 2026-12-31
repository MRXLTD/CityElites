import { t } from '@collabhub/i18n';
import { Banner, Button, Card, Icon, ListRow, PageHeader, Pill, Sheet, cx, useToast, QuietLink, SkeletonRows } from '@collabhub/ui';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { formatDay, money } from '../format';
import { useMe } from '../session';
import { CurrencySwitch, PeriodSwitch, priced, type Period, type PricedPlan } from './CurrencySwitch';
import { PlanPanel, topPlan } from './PlanPanel';
import { useBillingPage, useChangePlan, useCheckout, useEndPlan, useHousePlan, useKeepPlan, useRefreshPlan, type HousePlan, type OurPlan as Offered } from './queries';

type OurPlan = Offered & PricedPlan;

/** Payments that didn't come: Stripe tries again, the card may need a look. */
const owes = (d: HousePlan) => !!d.subscription && ['past_due', 'unpaid', 'paused'].includes(d.subscription.status);
/** The plan without a price: where a brand is that pays for none. */
const freeName = (d: HousePlan) => d.plans.find((p) => p.price_cents === 0)?.name ?? '';

/** What the brand is on, in a sentence: until when, what comes then and what it costs. */
function standsAt(d: HousePlan): string {
  const { current: now, subscription: sub } = d;
  const free = freeName(d);
  const until = now.until ? formatDay(now.until) : '';
  if (!sub) return now.until ? (free ? t('plan.free', { date: until, free }) : t('plan.freeNone', { date: until })) : now.slug === 'none' ? t('plan.none') : t('plan.nothing');
  if (owes(d)) return t('plan.owed');
  if (sub.ends_at) return free ? t('plan.ending', { date: until || formatDay(sub.ends_at), free }) : t('plan.endingNone', { date: until || formatDay(sub.ends_at) });
  const price = `${money(sub.sale?.price_cents ?? sub.price_cents, d.currency)} ${t(sub.period === 'year' ? 'plans.year' : 'plans.month')}`;
  if (sub.next && sub.renews_at) return t('plan.yearThen', { date: formatDay(sub.renews_at), next: sub.next.plan });
  const later = sub.sale?.until ? ` ${t('plan.saleUntil', { date: formatDay(sub.sale.until), price: money(sub.price_cents, d.currency) })}` : '';
  if (now.slug !== sub.slug && until) return t('plan.then', { date: until, next: sub.plan, price }) + later;
  const date = sub.renews_at ? formatDay(sub.renews_at) : '';
  return t(sub.status === 'trialing' ? 'plan.firstPayment' : 'plan.renews', { price, date }) + later;
}

/**
 * Settings → Your plan (user decision 2026-12-25): what the brand is on, the
 * plans, its invoices and its link for bringing in others. Money is only paid
 * on the payment provider's pages; `paid` and `changed` say that they come back
 * from one.
 */
export function PlanScreen({ onBack, paid, changed, onReturned, onApp }: { /** Opened from the iPhone app: back there. */ onApp?: () => void; onBack: () => void; paid?: string; changed?: boolean; onReturned: () => void }) {
  const me = useMe();
  const plan = useHousePlan();
  const refresh = useRefreshPlan();
  const toast = useToast();
  const back = useRef(false);

  useEffect(() => {
    if ((!paid && !changed) || back.current) return;
    back.current = true;
    refresh.mutate(paid, {
      onSuccess: (d) => (paid ? toast.show(t('plan.now', { plan: d.subscription?.plan ?? d.current.name })) : undefined),
      onError: (e) => toast.show(errorMessage(e), 'error'),
      onSettled: onReturned,
    });
  }, [paid, changed, refresh, toast, onReturned]);

  return (
    <div className="mx-auto max-w-6xl pb-12">
      <PageHeader eyebrow={me.data?.display_name} title={t('plan.title')} onBack={onBack} backLabel={t('common.back')} />
      <div className="flex flex-col gap-8 px-5 md:px-8">
        {plan.isPending || refresh.isPending ? <><SkeletonRows count={1} title /><SkeletonRows count={5} title /></> : null}
        {plan.isError ? <Banner>{errorMessage(plan.error)}</Banner> : null}
        {onApp ? <Button size="lg" variant="secondary" arrow={false} onClick={onApp}>{t('plan.backToApp')}</Button> : null}
        {plan.data && !refresh.isPending ? <Ours d={plan.data} /> : null}
      </div>
    </div>
  );
}

function Ours({ d }: { d: HousePlan }) {
  const checkout = useCheckout();
  const billing = useBillingPage();
  const keep = useKeepPlan();
  const toast = useToast();
  const [chosen, setChosen] = useState<OurPlan | 'end' | null>(null);
  const [currency, setCurrency] = useState(d.currency);
  const sub = d.subscription;
  const [per, setPer] = useState<Period>(sub?.period === 'year' ? 'year' : 'month');
  const plans: OurPlan[] = priced(d.plans, currency, per);
  const ends = !!sub?.ends_at;
  const go = { onSuccess: (url: string) => window.location.assign(url) };
  const busy = checkout.isPending || billing.isPending || keep.isPending;
  const error = checkout.error ?? billing.error ?? keep.error;
  const stay = () => keep.mutate(undefined, { onSuccess: () => toast.show(t('plan.kept', { plan: sub?.plan ?? '' })) });

  const foot = (p: OurPlan, onAccent: boolean): ReactNode => {
    const quiet = onAccent ? ('quiet' as const) : ('secondary' as const);
    // A paid year goes on by the month after it: that is what is chosen then.
    const mine = sub ? (sub.next ? p.slug === sub.next.slug && p.per === 'month' : p.slug === sub.slug && (p.per === sub.period || p.price_cents === 0)) : !d.current.until && p.slug === d.current.slug;
    // Chosen already, but a better plan still runs: it takes over when that one is over.
    if (mine && sub?.next) return <Mark>{t('plan.yoursFrom', { date: formatDay(sub.renews_at ?? '') })}</Mark>;
    // The one they are on says so at its top (user decision 2026-12-31).
    if (mine && !ends) return sub && p.slug !== d.current.slug && d.current.until ? <Mark>{t('plan.yoursFrom', { date: formatDay(d.current.until) })}</Mark> : null;
    if (p.price_cents === 0) {
      if (sub && !ends) return <Button variant={quiet} className="w-full" onClick={() => setChosen(p)}>{t('plan.change', { plan: p.name })}</Button>;
      return d.current.until ? <Small onAccent={onAccent}>{t('plan.from', { date: formatDay(d.current.until) })}</Small> : null;
    }
    if (!p.buyable) return null;
    if (mine) return <Button variant={quiet} className="w-full" disabled={busy} onClick={stay}>{t('plan.keep', { plan: p.name })}</Button>;
    if (sub) return <Button variant={quiet} className="w-full" onClick={() => setChosen(p)}>{p.slug === sub.slug ? t(sub.next ? 'plan.stayYear' : p.per === 'year' ? 'plan.payYear' : 'plan.payMonth') : t('plan.change', { plan: p.name })}</Button>;
    return (
      <div className="flex flex-col gap-3">
        <Button variant={onAccent ? 'quiet' : 'primary'} className="w-full" disabled={busy} onClick={() => checkout.mutate({ plan: p.slug, currency, period: p.per }, go)}>{t('plan.choose', { plan: p.name })}</Button>
        {p.first_charge_at ? <Small onAccent={onAccent}>{t('plan.nothingBefore', { date: formatDay(p.first_charge_at) })}</Small> : null}
      </div>
    );
  };

  return (
    <>
      <Card padding="lg" className="flex flex-col gap-5">
        <div className="flex flex-wrap items-center gap-3">
          <h2 className="font-display ch-head text-4xl">{d.current.name}</h2>
          {owes(d) ? <Pill tone="negative">{t('plan.tagOwed')}</Pill> : ends ? <Pill>{t('plan.tagEnds')}</Pill> : !sub && d.current.until ? <Pill tone="accent">{t('plan.tagFree')}</Pill> : null}
        </div>
        {owes(d) ? <Banner>{standsAt(d)}</Banner> : <p className="max-w-2xl text-fg-muted">{standsAt(d)}</p>}
        {d.current.usage.length > 0 ? (
          <dl className="grid gap-x-8 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
            {d.current.usage.map((u) => (
              <div key={u.key} className="flex items-baseline justify-between gap-4 border-b border-border pb-3">
                <dt className="text-fg-muted">{u.label}</dt>
                <dd className="font-display tabular-nums">{t('plan.used', { used: u.used, limit: u.limit })}</dd>
              </div>
            ))}
          </dl>
        ) : null}
        {error ? <Banner>{errorMessage(error)}</Banner> : null}
        {sub || d.invoices.length > 0 ? (
          <div className="flex flex-wrap items-center gap-3">
            {owes(d) ? <Button disabled={busy} onClick={() => billing.mutate(true, go)}>{t('plan.card')}</Button> : ends ? <Button disabled={busy} onClick={stay}>{t('plan.keep', { plan: sub.plan })}</Button> : null}
            <Button variant="secondary" disabled={busy} onClick={() => billing.mutate(false, go)}>{t('plan.billing')}</Button>
            {sub?.card ? <span className="text-sm text-fg-muted">{t('plan.paysWith', { card: sub.card })}</span> : null}
          </div>
        ) : null}
      </Card>

      <section className="flex flex-col gap-3" aria-labelledby="plan-all">
        <h2 id="plan-all" className="ch-caps text-xs text-fg-muted">{t('plan.all')}</h2>
        <div className="mb-2 flex flex-wrap justify-center gap-3 empty:hidden">
          <PeriodSwitch plans={d.plans} currency={currency} value={per} onChange={setPer} />
          <CurrencySwitch of={d.currencies} value={currency} onChange={setCurrency} />
        </div>
        {d.open ? null : <p className="text-fg-muted">{t('plan.closed')}</p>}
        <PlanPanel plans={plans} currency={currency} same={d.same} accent={topPlan(d.plans)} current={d.current.slug} saleUntil={sub?.sale?.until} foot={(p, on) => foot(p as OurPlan, on)} />
        <p className="text-sm text-fg-muted">{t(per === 'year' ? 'plans.vatYear' : 'plans.vat')}{d.currencies.length > 1 ? ` ${t('plans.currencyStays')}` : ''}</p>
      </section>

      {d.referral ? <Refer referral={d.referral} /> : null}

      {d.invoices.length > 0 ? (
        <section className="flex flex-col gap-3" aria-labelledby="plan-invoices">
          <h2 id="plan-invoices" className="ch-caps text-xs text-fg-muted">{t('plan.invoices')}</h2>
          <Card tone="list" padding="none">
            {d.invoices.map((i) => (
              <ListRow
                key={i.number ?? i.issued_at}
                title={i.number ?? formatDay(i.issued_at)}
                subtitle={formatDay(i.issued_at)}
                trailing={<span className="flex items-center gap-3 font-display tabular-nums">{money(i.total_cents, i.currency)}{i.url ? <Icon name="arrowUpRight" size="sm" className="text-fg-muted" /> : null}</span>}
                onClick={i.url ? () => window.open(i.url ?? '', '_blank', 'noopener') : undefined}
              />
            ))}
          </Card>
        </section>
      ) : null}

      {/* Without a free plan to change to, this is the way out. */}
      {sub && !ends && !freeName(d) ? <QuietLink onClick={() => setChosen('end')}>{t('plan.endLink')}</QuietLink> : null}

      <ChangeSheet key={chosen === 'end' ? 'end' : `${chosen?.slug ?? ''}-${chosen?.per ?? ''}`} d={d} to={chosen} onClose={() => setChosen(null)} />
    </>
  );
}

const Mark = ({ children }: { children: ReactNode }) => (
  <p className="ch-caps flex min-h-11 items-center gap-2 text-xs">
    <Icon name="check" size="sm" />
    {children}
  </p>
);
const Small = ({ onAccent, children }: { onAccent: boolean; children: ReactNode }) => <p className={cx('text-sm', !onAccent && 'text-fg-muted')}>{children}</p>;

/** Before a subscription changes: when the other plan starts and what happens until then. */
function ChangeSheet({ d, to, onClose }: { d: HousePlan; to: OurPlan | 'end' | null; onClose: () => void }) {
  const change = useChangePlan();
  const end = useEndPlan();
  const toast = useToast();
  const sub = d.subscription;
  if (!to || !sub) return null;
  const until = sub.renews_at ? formatDay(sub.renews_at) : '';
  if (to === 'end' || to.price_cents === 0) {
    const go = () => end.mutate(undefined, { onSuccess: (r) => { toast.show(t('plan.ended', { date: r.ends_at ? formatDay(r.ends_at) : until })); onClose(); } });
    return (
      <Sheet open onOpenChange={(on) => (on ? undefined : onClose())} title={t('plan.endTitle')} closeLabel={t('common.close')}>
        <Ask body={to === 'end' ? t('plan.endBodyNone', { plan: sub.plan, date: until }) : t('plan.endBody', { plan: sub.plan, date: until, free: to.name })} error={end.error} busy={end.isPending} yes={t('plan.endDo')} no={t('plan.keep', { plan: sub.plan })} onYes={go} onNo={onClose} />
      </Sheet>
    );
  }
  const price = `${money(to.sale?.price_cents ?? to.price_cents, d.currency)} ${t(to.per === 'year' ? 'plans.year' : 'plans.month')}`;
  const full = money(to.price_cents, d.currency);
  const later = !to.sale || to.per === 'year' ? '' : to.sale.months ? (to.sale.months === 1 ? t('plan.saleOne', { price: full }) : t('plan.saleMonths', { months: to.sale.months, price: full })) : sub.sale?.until ? t('plan.saleUntil', { date: formatDay(sub.sale.until), price: full }) : '';
  const waits = sub.status === 'trialing';
  // Out of a paid year only a better plan begins at once; into one, every plan does.
  const now = d.plans.find((p) => p.slug === sub.slug);
  const worth = (p?: { slug: string }) => d.plans.findIndex((x) => x.slug === p?.slug);
  const same = to.per === sub.period;
  const dearer = same ? (to.per === 'year' ? (to.sale?.price_cents ?? to.price_cents) : to.price_cents) > sub.price_cents : to.per === 'year' || worth(to) > worth(now);
  const back = !!sub.next && to.slug === sub.slug && same;
  const body = back ? t('plan.stayYearBody', { plan: sub.plan }) : waits ? t('plan.changeFree', { plan: to.name, price, date: until }) : dearer ? t('plan.changeUp') : t('plan.changeLater', { now: sub.plan, date: until, plan: to.name, price });
  const go = () =>
    change.mutate({ plan: to.slug, period: to.per }, {
      onSuccess: (url) => {
        if (url) return window.location.assign(url);
        toast.show(t('plan.changed', { plan: to.name }));
        onClose();
      },
    });
  return (
    <Sheet open onOpenChange={(on) => (on ? undefined : onClose())} title={t('plan.changeTitle', { plan: to.name })} closeLabel={t('common.close')}>
      <Ask body={later ? `${body} ${later}` : body} error={change.error} busy={change.isPending} yes={back ? t('plan.stayYear') : dearer && !waits ? t('plan.continue') : to.slug === sub.slug ? t(to.per === 'year' ? 'plan.payYear' : 'plan.payMonth') : t('plan.change', { plan: to.name })} no={t('plan.keep', { plan: sub.plan })} onYes={go} onNo={onClose} />
    </Sheet>
  );
}

const Ask = ({ body, error, busy, yes, no, onYes, onNo }: { body: string; error: Error | null; busy: boolean; yes: string; no: string; onYes: () => void; onNo: () => void }) => (
  <div className="flex flex-col gap-5">
    <p className="text-fg-muted">{body}</p>
    {error ? <Banner>{errorMessage(error)}</Banner> : null}
    <div className="flex flex-wrap gap-3 [&>button]:grow">
      <Button disabled={busy} onClick={onYes}>{yes}</Button>
      <Button variant="secondary" disabled={busy} onClick={onNo}>{no}</Button>
    </div>
  </div>
);

/** Their link for another business: both get free time once that one has paid (user decision 2026-12-25). */
function Refer({ referral: r }: { referral: NonNullable<HousePlan['referral']> }) {
  const toast = useToast();
  const canShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function';
  const copy = () => void navigator.clipboard?.writeText(r.url).then(() => toast.show(t('plan.copied')), () => undefined);
  const share = () => void navigator.share({ url: r.url }).catch(() => undefined);
  return (
    <section className="flex flex-col gap-3" aria-labelledby="plan-refer">
      <h2 id="plan-refer" className="ch-caps text-xs text-fg-muted">{t('plan.refer')}</h2>
      <Card padding="lg" className="flex flex-col gap-5">
        <p className="max-w-2xl">{r.months === 1 ? t('plan.referBodyOne') : t('plan.referBody', { months: r.months })}</p>
        <p className="break-all rounded-md bg-surface-raised px-4 py-3 font-display">{r.url.replace(/^https?:\/\//, '')}</p>
        <div className="flex flex-wrap items-center gap-3">
          <Button onClick={copy}><Icon name="copy" size="sm" />{t('plan.copy')}</Button>
          {canShare ? <Button variant="secondary" onClick={share}>{t('plan.share')}</Button> : null}
          {r.brought > 0 ? <span className="text-sm text-fg-muted">{r.brought === 1 ? t('plan.broughtOne') : t('plan.brought', { count: r.brought })}</span> : null}
        </div>
      </Card>
    </section>
  );
}
