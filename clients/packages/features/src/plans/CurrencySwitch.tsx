import { t } from '@collabhub/i18n';
import { SegmentedControl } from '@collabhub/ui';
import type { Plan } from './queries';

/** The plans as they cost in that currency. */
export const inCurrency = <P extends Plan>(plans: readonly P[], currency: string): P[] =>
  plans.map((p) => {
    const price = p.prices.find((one) => one.currency === currency);
    return price ? { ...p, price_cents: price.price_cents, sale: price.sale } : p;
  });

/** Euro or British Pound, by name (user decision 2026-12-30). Nothing while there is only one. */
export function CurrencySwitch({ of: currencies, value, onChange }: { of: readonly string[]; value: string; onChange: (currency: string) => void }) {
  if (currencies.length < 2) return null;
  return <SegmentedControl label={t('plans.currency')} value={value} onValueChange={onChange} options={currencies.map((c) => ({ value: c, label: c === 'gbp' ? t('plans.gbp') : t('plans.eur') }))} />;
}
