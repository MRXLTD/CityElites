import { t } from '@collabhub/i18n';
import { Button, Pill, Skeleton } from '@collabhub/ui';
import { useState } from 'react';
import { artwork, folds } from '../folds';
import { useMe } from '../session';
import { Reveal } from '../site/blocks';
import type { SiteNav } from '../site/SiteLayout';
import { PlanPanel } from './PlanPanel';
import { CurrencySwitch, PeriodSwitch, priced, type Period } from './CurrencySwitch';
import { usePriceList } from './queries';

/**
 * The plans on the Download page (user decision 2026-12-25). Everything in it
 * comes from Admin → Plans; the one a new brand starts with stands out.
 */
export function SitePlans({ onNavigate, onJoinBrand }: SiteNav) {
  const me = useMe();
  const list = usePriceList();
  const [currency, setCurrency] = useState('eur');
  const [per, setPer] = useState<Period>('month');
  if (list.isError) return null;
  const start = list.data?.welcome;
  const accent = list.data?.plans.find((p) => p.name === start?.plan)?.slug;
  const free = list.data?.plans.find((p) => p.price_cents === 0)?.name ?? '';
  const welcome = !start ? '' : free ? (start.months === 1 ? t('plans.welcomeOne', { plan: start.plan, free }) : t('plans.welcome', { months: start.months, plan: start.plan, free })) : start.months === 1 ? t('plans.welcomePayOne', { plan: start.plan }) : t('plans.welcomePay', { months: start.months, plan: start.plan });
  const brand = me.data?.account_type === 'brand';

  return (
    <section className="mx-auto max-w-7xl px-5 pb-24 md:px-8" aria-labelledby="plans">
      <div className="mb-10 flex flex-col items-start gap-5">
        <Reveal><Pill tone="accent">{t('plans.eyebrow')}</Pill></Reveal>
        <Reveal as="h2" delay={1} className="font-display ch-head text-4xl md:text-6xl"><span id="plans">{t('plans.title')}</span></Reveal>
        <div className="flex w-full flex-col items-start gap-6 lg:flex-row lg:items-end lg:justify-between">
          <Reveal as="p" delay={2} className="max-w-xl text-lg text-fg-muted">{t('plans.lead')}</Reveal>
          <div className="flex flex-wrap gap-3">
            <PeriodSwitch plans={list.data?.plans ?? []} currency={currency} value={per} onChange={setPer} />
            <CurrencySwitch of={list.data?.currencies ?? []} value={currency} onChange={setCurrency} />
          </div>
        </div>
      </div>
      {list.data ? (
        <Reveal delay={2}>
          <PlanPanel
            plans={priced(list.data.plans, currency, per)}
            currency={currency}
            same={list.data.same}
            accent={accent}
            art={me.data ? folds : artwork}
            tag={(p) => (start && p.slug === accent ? <Pill>{start.months === 1 ? t('plans.tagOne') : t('plans.tag', { months: start.months })}</Pill> : null)}
          />
        </Reveal>
      ) : (
        <div className="grid gap-4 lg:grid-cols-3">{[0, 1, 2].map((n) => <Skeleton key={n} className="h-96 rounded-lg" />)}</div>
      )}
      <div className="mt-8 flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between lg:gap-12">
        <p className="max-w-2xl text-fg-muted">
          {welcome ? `${welcome} ` : ''}
          {t(per === 'year' ? 'plans.vatYear' : 'plans.vat')}
        </p>
        {/* A creator who is signed in has nothing to choose here. */}
        {brand ? (
          <Button size="lg" className="lg:w-auto lg:shrink-0" onClick={() => onNavigate('/settings/plan')}>{t('plans.yours')}</Button>
        ) : me.data ? null : (
          <Button size="lg" className="lg:w-auto lg:shrink-0" onClick={onJoinBrand}>{t('landing.brandsCta')}</Button>
        )}
      </div>
    </section>
  );
}
