import { t } from '@collabhub/i18n';
import { Icon, Pill, cx } from '@collabhub/ui';
import type { CSSProperties, ReactNode } from 'react';
import { folds, type artwork } from '../folds';
import { formatDay, money } from '../format';
import { aMonth, withoutVat, type PricedPlan } from './CurrencySwitch';
import { inOneOrder } from './order';
import type { Plan } from './queries';

/** The largest plan: it alone stands on the artwork, whatever it is called (user decision 2026-12-31). */
export const topPlan = (plans: readonly Plan[]) => plans.reduce<Plan | undefined>((top, p) => (p.price_cents > (top?.price_cents ?? 0) ? p : top), undefined)?.slug;

/** Next to each other from a desktop up; four and more in rows of two and three. */
const COLUMNS: Record<number, string> = { 1: '', 2: 'lg:grid-cols-2', 3: 'lg:grid-cols-3', 4: 'md:grid-cols-2 xl:grid-cols-4', 5: 'md:grid-cols-2 lg:grid-cols-3', 6: 'md:grid-cols-2 lg:grid-cols-3' };

/** How many rows it takes beside the other plans. */
const rows = (n: number) => ({ '--rows': n }) as CSSProperties;

function Features({ of: features, wide }: { of: Plan['features']; wide?: boolean }) {
  return (
    <ul className={cx('grid gap-x-8 gap-y-3', wide ? 'sm:grid-cols-2 lg:grid-cols-4' : 'ch-plan-features')} style={wide ? undefined : rows(features.length)}>
      {features.map((f) => (
        <li key={f.key} className={cx('flex items-start gap-3 leading-snug', !f.included && 'opacity-60')}>
          <Icon name={f.included ? 'check' : 'close'} size="sm" className="mt-0.5 shrink-0" label={f.included ? undefined : t('plans.without')} />
          <span className={f.included ? undefined : 'line-through'}>{f.text}</span>
        </li>
      ))}
    </ul>
  );
}

/** For how long the lower price is, in words. */
export function saleFor(sale: NonNullable<Plan['sale']>, runsUntil?: string | null): string {
  if (runsUntil) return t('plans.offUntil', { date: formatDay(runsUntil) });
  if (sale.months === null) return t('plans.offAlways');
  return sale.months === 1 ? t('plans.offOne') : t('plans.offMonths', { months: sale.months });
}

/** The price, large, VAT included; beside it the old one struck through and what it is for (user decision 2026-12-31). */
function Price({ of: p, on, small, currency }: { of: PricedPlan; on: boolean; small: boolean; currency: string }) {
  const quiet = on ? undefined : 'text-fg-muted';
  return (
    <p className="flex items-end gap-3">
      <span className={cx('font-display leading-none tracking-tight tabular-nums', small ? 'text-6xl lg:text-5xl 2xl:text-6xl' : 'text-6xl')}>{money(p.sale?.price_cents ?? p.price_cents, currency)}</span>
      <span className={cx('flex flex-col whitespace-nowrap leading-tight', quiet)}>
        {p.sale ? <span><span className="sr-only">{t('plans.was')} </span><s className="font-display tabular-nums">{money(p.price_cents, currency)}</s></span> : null}
        <span>{t(p.per === 'year' ? 'plans.year' : 'plans.month')}</span>
      </span>
    </p>
  );
}

/** The one small line below it: without VAT, then what a year comes to a month or for how long the price is lower. */
const small = (p: PricedPlan, currency: string, runsUntil?: string | null): string =>
  [withoutVat(p, currency), p.per === 'year' ? aMonth(p, currency) : p.sale ? saleFor(p.sale, runsUntil) : null].filter(Boolean).join(' · ');

/** What a lower price saves. */
const saves = (sale: NonNullable<Plan['sale']>) => (sale.off ? t('plans.off', { off: sale.off }) : sale.months === 1 ? t('plans.freeMonth') : t('plans.freeMonths', { count: sale.months ?? 0 }));

/**
 * The plans side by side, on the site and in a brand's settings: name, price,
 * what it is for and what it includes, each on the same line in every plan (user
 * decision 2026-12-31: `ch-plan` shares its rows with the plans beside it). While every plan includes everything,
 * that is said once, below them. The largest stands on the site's artwork, in the
 * accent colour; the one a brand is on has a tag and, unless it is that one, an outline (user decisions 2026-12-31).
 */
export function PlanPanel({ plans: given, currency = 'eur', same, accent, current, art = folds, tag, foot, saleUntil }: {
  plans: readonly PricedPlan[];
  /** What their prices are in. */
  currency?: string;
  same: boolean;
  /** The plan that stands out. */
  accent?: string;
  /** The plan they are on. */
  current?: string;
  /** What it stands on: the artwork in the member's accent, or in the site's lime. */
  art?: typeof folds | typeof artwork;
  tag?: (plan: PricedPlan) => ReactNode;
  foot?: (plan: PricedPlan, onAccent: boolean) => ReactNode;
  /** A discount they have already runs until then. */
  saleUntil?: string | null;
}) {
  const plans = inOneOrder(given);
  // Three prices with cents side by side need a smaller size.
  const cents = plans.some((p) => (p.sale?.price_cents ?? p.price_cents) % 100 !== 0);
  const until = plans.some((p) => p.sale?.until);
  const lines = 4 + (until ? 1 : 0) + (same ? 0 : (plans[0]?.features.length ?? 0)) + (foot ? 1 : 0);
  return (
    <div className="overflow-hidden rounded-lg bg-surface ring-1 ring-border">
      <ul className={cx('grid divide-y divide-border lg:divide-x lg:divide-y-0', COLUMNS[plans.length])}>
        {plans.map((p) => {
          const on = p.slug === accent;
          return (
            <li key={p.slug} className={cx('ch-plan grid content-start gap-y-3 p-6 md:p-8', plans.length > 3 && 'ch-plan-early', on ? art.className : p.slug === current && 'ch-plan-current')} style={{ ...(on ? art.style : undefined), ...rows(lines) }}>
              <div className="flex min-h-7 items-center justify-between gap-3">
                <h3 className="font-display text-2xl">{p.name}</h3>
                {p.slug === current ? <Pill tone={on ? 'neutral' : 'accent'}>{t('plan.yours')}</Pill> : p.sale ? <Pill tone={on ? 'neutral' : 'solid'}>{saves(p.sale)}</Pill> : tag?.(p)}
              </div>
              <Price of={p} on={on} small={cents} currency={currency} />
              <p className={cx('text-sm tabular-nums', !on && 'text-fg-muted')}>{small(p, currency, p.sale && !p.sale.months ? saleUntil : null)}</p>
              {until ? <p className={cx('text-sm', !on && 'text-fg-muted')}>{p.sale?.until ? t('plans.offBy', { date: formatDay(p.sale.until) }) : null}</p> : null}
              <p className={cx('pb-2 leading-relaxed', !on && 'text-fg-muted')}>{p.tagline}</p>
              {same ? null : <Features of={p.features} />}
              {foot ? <div className="pt-3">{foot(p, on)}</div> : null}
            </li>
          );
        })}
      </ul>
      {same && plans[0] ? (
        <div className="flex flex-col gap-5 border-t border-border p-6 md:p-8">
          <h3 className="font-display text-xl">{t('plans.everything')}</h3>
          <Features of={plans[0].features} wide />
        </div>
      ) : null}
    </div>
  );
}
