import { t } from '@collabhub/i18n';
import { Avatar, Icon, MemberPass, QrCode, SegmentedControl, cx } from '@collabhub/ui';
import { useState } from 'react';
import { SectionTitle, SiteHero, SiteLayout, type SiteNav } from './SiteLayout';

const HERO_PHOTO = '/gfx/images/landing/steps/step3.webp';
const STEPS = ['1', '2', '3', '4', '5'] as const;
const TYPES = [
  { key: 'review', icon: 'star' },
  { key: 'ad', icon: 'pencil' },
  { key: 'attendance', icon: 'ticket' },
] as const;
const REWARDS = ['Comped', 'Cash', 'Both'] as const;
const STANDING = ['new', 'building', 'well', 'highly'] as const;
const FAQ = ['1', '2', '3', '4', '5'] as const;

/** /how-it-works: the path of a collaboration for each side, the kinds, the rewards, the card, standing and questions. */
export function HowItWorksScreen(nav: SiteNav) {
  const [side, setSide] = useState<'c' | 'b'>('c');

  return (
    <SiteLayout current="how" nav={nav}>
      <SiteHero eyebrow={t('site.how.eyebrow')} title={t('site.how.title')} lead={t('site.how.lead')} photo={HERO_PHOTO} />

      {/* The five steps as a line down the page, one dot per step; the side switch swaps the words. */}
      <section className="mx-auto max-w-6xl px-5 py-16 md:px-8" aria-labelledby="how-steps">
        <div className="mb-10 flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
          <SectionTitle index="01" id="how-steps" title={side === 'c' ? t('site.how.creators') : t('site.how.brands')} />
          <div className="w-full md:mb-10 md:w-80">
            <SegmentedControl
              block
              label={t('site.how.sideLabel')}
              value={side}
              onValueChange={setSide}
              options={[
                { value: 'c', label: t('site.how.creators') },
                { value: 'b', label: t('site.how.brands') },
              ]}
            />
          </div>
        </div>
        <ol className="relative grid gap-0 lg:grid-cols-5 lg:gap-6">
          <span aria-hidden="true" className="absolute top-2 bottom-2 left-1.5 w-px bg-border lg:top-1.5 lg:right-0 lg:bottom-auto lg:left-0 lg:h-px lg:w-full" />
          {STEPS.map((n) => (
            <li key={`${side}${n}`} className="relative flex flex-col gap-3 pb-10 pl-10 lg:pt-10 lg:pb-0 lg:pl-0">
              <span aria-hidden="true" className="absolute top-1 left-0 size-3.5 rounded-round bg-accent ring-4 ring-bg lg:top-0" />
              <span className="font-display ch-head text-5xl leading-none text-fg-subtle">0{n}</span>
              <h3 className="font-display text-xl">{t(`site.how.${side}${n}Title`)}</h3>
              <p className="text-sm leading-relaxed text-fg-muted">{t(`site.how.${side}${n}Body`)}</p>
            </li>
          ))}
        </ol>
      </section>

      <section className="mx-auto max-w-6xl px-5 py-16 md:px-8" aria-labelledby="how-types">
        <SectionTitle index="02" id="how-types" title={t('site.how.typesTitle')} lead={t('site.how.typesLead')} />
        <div className="grid gap-px overflow-hidden rounded-xl bg-border ring-1 ring-border md:grid-cols-3">
          {TYPES.map((x) => (
            <div key={x.key} className="flex flex-col gap-4 bg-surface p-6 md:p-8">
              <span className="flex size-12 items-center justify-center rounded-round bg-surface-raised text-accent">
                <Icon name={x.icon} />
              </span>
              <h3 className="font-display ch-head text-2xl">{t(`site.how.${x.key}Title`)}</h3>
              <p className="text-sm leading-relaxed text-fg-muted">{t(`site.how.${x.key}Body`)}</p>
            </div>
          ))}
        </div>
      </section>

      <section className="mx-auto grid max-w-6xl gap-10 px-5 py-16 md:px-8 lg:grid-cols-2 lg:items-center" aria-labelledby="how-reward">
        <div>
          <SectionTitle index="03" id="how-reward" title={t('site.how.rewardTitle')} lead={t('site.how.rewardBody')} />
        </div>
        <ul className="flex flex-col">
          {REWARDS.map((r, i) => (
            <li key={r} className={cx('flex items-baseline gap-6 border-t border-border py-6', i === REWARDS.length - 1 && 'border-b')}>
              <span className="w-28 shrink-0 font-display ch-head text-3xl text-accent md:w-36 md:text-4xl">{t(`site.how.reward${r}`)}</span>
              <span className="text-fg-muted">{t(`site.how.reward${r}Body`)}</span>
            </li>
          ))}
        </ul>
      </section>

      {/* A sample Member card, leaning like a card on a table. */}
      <section className="mx-auto grid max-w-6xl gap-12 px-5 py-16 md:px-8 lg:grid-cols-2 lg:items-center" aria-labelledby="how-card">
        <div className="order-2 lg:order-1">
          <SectionTitle index="04" id="how-card" title={t('site.how.cardTitle')} lead={t('site.how.cardBody')} />
        </div>
        <div className="order-1 mx-auto w-full max-w-md lg:order-2">
          <div className="-rotate-6 transition-transform transition-base hover:rotate-0">
            <MemberPass
              compact
              shimmer="holo"
              label={t('card.cardLabel', { name: t('site.how.cardName') })}
              brand={t('card.brand')}
              name={t('site.how.cardName')}
              handle={t('site.how.cardHandle')}
              photo={<Avatar name={t('site.how.cardName')} size="sm" />}
              badge={<span className="ch-caps text-xs font-semibold tracking-widest">{t('tier.member')}</span>}
              facts={[
                { label: t('card.number'), value: '2048 1766' },
                { label: t('card.since'), value: '2026' },
              ]}
              code={<QrCode bare level="L" value="HTTPS://CITYELITES.EXAMPLE/M0000" label={t('card.qrLabel')} className="size-12" />}
            />
          </div>
        </div>
      </section>

      <section className="mx-auto max-w-6xl px-5 py-16 md:px-8" aria-labelledby="how-standing">
        <SectionTitle index="05" id="how-standing" title={t('site.how.standingTitle')} lead={t('site.how.standingBody')} />
        <ol className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {STANDING.map((s, i) => (
            <li key={s} className="flex items-center gap-3 rounded-lg bg-surface p-5 ring-1 ring-border">
              <span className={cx('flex size-10 shrink-0 items-center justify-center rounded-round', i === STANDING.length - 1 ? 'bg-accent text-action-fg' : 'bg-surface-raised text-accent')}>
                <Icon name="seal" size="sm" />
              </span>
              <span className="font-display text-lg">{t(`standing.${s}`)}</span>
            </li>
          ))}
        </ol>
      </section>

      <section className="mx-auto max-w-6xl px-5 py-16 md:px-8" aria-labelledby="how-faq">
        <SectionTitle index="06" id="how-faq" title={t('site.how.faqTitle')} />
        <div className="flex flex-col border-t border-border">
          {FAQ.map((n) => (
            <details key={n} className="group border-b border-border">
              <summary className="flex cursor-pointer list-none items-center justify-between gap-6 py-6 outline-focus focus-visible:outline-2">
                <span className="font-display text-xl md:text-2xl">{t(`site.how.q${n}`)}</span>
                <span className="flex size-10 shrink-0 items-center justify-center rounded-round ring-1 ring-border transition-transform transition-base group-open:rotate-45">
                  <Icon name="plus" size="sm" />
                </span>
              </summary>
              <p className="max-w-3xl pb-6 text-fg-muted">{t(`site.how.a${n}`)}</p>
            </details>
          ))}
        </div>
      </section>
    </SiteLayout>
  );
}
