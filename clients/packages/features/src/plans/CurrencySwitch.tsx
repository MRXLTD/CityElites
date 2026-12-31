import { t } from '@collabhub/i18n';
import { SegmentedControl } from '@collabhub/ui';
import { money } from '../format';
import type { Plan } from './queries';

export type Period = 'month' | 'year';

/** A plan at the price it is shown for; paid by the year with what twelve months would cost. */
export type PricedPlan = Plan & { per: Period; vat: number };

const priceOf = (p: Plan, currency: string) => p.prices.find((one) => one.currency === currency);

/** Whether any of them can be paid by the year. */
export const hasYears = (plans: readonly Plan[], currency: string) => plans.some((p) => priceOf(p, currency)?.year);

/** The plans as they cost in that currency, by the month or for a year at once (user decision 2026-12-30). */
export const priced = <P extends Plan>(plans: readonly P[], currency: string, per: Period): (P & PricedPlan)[] =>
  plans.map((p) => {
    const price = priceOf(p, currency);
    const vat = price?.vat_percent ?? 0;
    const year = per === 'year' ? price?.year : null;
    // Its saving stands where a discount does: the old price struck through, what is off in a tag.
    if (year) return { ...p, vat, per: 'year' as const, price_cents: year.full_cents, sale: year.price_cents < year.full_cents ? { price_cents: year.price_cents, off: year.off ?? '', months: year.free_months, until: null } : null };
    return { ...p, vat, per: 'month' as const, ...(price ? { price_cents: price.price_cents, sale: price.sale } : {}) };
  });

/** What they pay without the VAT that is in it; a free plan has none (user decisions 2026-12-31). Null while the admin leaves that line out. */
export const withoutVat = (p: PricedPlan, currency: string): string | null => {
  const pays = p.sale?.price_cents ?? p.price_cents;
  if (p.vat <= 0) return null;
  return pays > 0 ? t('plans.net', { price: money(Math.round(pays / (1 + p.vat / 100)), currency) }) : t('plans.noVat');
};

/** What a year comes to a month. */
export const aMonth = (p: PricedPlan, currency: string) => t('plans.yearIs', { price: money(Math.round((p.sale?.price_cents ?? p.price_cents) / 12), currency) });

/** Euro or British Pound, by name (user decision 2026-12-30), on phones by the sign, to stay on one line (2026-12-31). Nothing while there is only one. */
function CurrencySwitch({ of: currencies, value, onChange }: { of: readonly string[]; value: string; onChange: (currency: string) => void }) {
  if (currencies.length < 2) return null;
  return <SegmentedControl label={t('plans.currency')} value={value} onValueChange={onChange} options={currencies.map((c) => (c === 'gbp' ? { value: c, label: t('plans.gbp'), short: '£' } : { value: c, label: t('plans.eur'), short: '€' }))} />;
}

/** Monthly or Yearly; nothing while no plan can be paid by the year. */
function PeriodSwitch({ plans, currency, value, onChange }: { plans: readonly Plan[]; currency: string; value: Period; onChange: (per: Period) => void }) {
  if (!hasYears(plans, currency)) return null;
  return <SegmentedControl label={t('plans.period')} value={value} onValueChange={onChange} options={[{ value: 'month', label: t('plans.monthly') }, { value: 'year', label: t('plans.yearly') }]} />;
}

/** Both side by side in the middle above the plans, always on one line (user decision 2026-12-31). */
export function PriceSwitches({ plans, currencies, currency, per, onCurrency, onPer }: { plans: readonly Plan[]; currencies: readonly string[]; currency: string; per: Period; onCurrency: (currency: string) => void; onPer: (per: Period) => void }) {
  return (
    <div className="flex w-full justify-center gap-2 empty:hidden md:gap-3">
      <PeriodSwitch plans={plans} currency={currency} value={per} onChange={onPer} />
      <CurrencySwitch of={currencies} value={currency} onChange={onCurrency} />
    </div>
  );
}
