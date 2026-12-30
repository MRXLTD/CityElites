import { t } from '@collabhub/i18n';
import { Accordion, Icon, MemberPass, Pill, QrCode, SegmentedControl, cx } from '@collabhub/ui';
import { useState } from 'react';
import { HeroSlider, OPENING_PHOTOS, PhotoBand, Reveal, RuleTitle, photo } from './blocks';
import { typeIcons } from '../typeIcons';
import { SiteLayout, type SiteNav } from './SiteLayout';

const STEPS = ['1', '2', '3', '4', '5'] as const;
const WHERE = ['whereApp', 'whereApp', 'whereApp', 'whereBrand', 'whereAfter'] as const;
const TYPES = [
  { key: 'review', icon: typeIcons.review! },
  { key: 'ad', icon: typeIcons.advertisement! },
  { key: 'attendance', icon: typeIcons.attendance! },
  { key: 'gift', icon: typeIcons.gift! },
] as const;
const ROWS = ['Content', 'Approval', 'Done'] as const;
const REWARDS = [
  { key: 'Experience', name: 'experience', photo: 'reward-experience' },
  { key: 'Product', name: 'product', photo: 'reward-product' },
  { key: 'GiftCard', name: 'giftCard', photo: 'reward-gift' },
  { key: 'Custom', name: 'custom', photo: 'reward-custom' },
] as const;
/** The creator statuses, each with what earns it (Reputation::RULES). */
const STANDING = ['member', 'insider', 'club', 'city_elite'] as const;
const STANDING_HINT = { member: 'site.how.tierMemberBody', insider: 'site.how.tierInsiderBody', club: 'site.how.tierClubBody', city_elite: 'site.how.tierEliteBody' } as const;
const STANDING_SIZE = ['text-2xl', 'text-3xl', 'text-4xl', 'text-5xl text-accent'] as const;
const FAQ = ['1', '2', '3', '4', '5'] as const;
const SLIDES = [OPENING_PHOTOS.how, photo('hero-shopping'), photo('hero-phone')];

/**
 * /how-it-works: a hero slider, the steps as a list (pointing at one softens
 * the rest), the four kinds compared side by side, the rewards grid, the
 * Member card beside its explanation, standing as a rising scale, and the
 * questions.
 */
export function HowItWorksScreen(nav: SiteNav) {
  const [side, setSide] = useState<'c' | 'b'>('c');
  const switcher = <SegmentedControl block label={t('site.how.sideLabel')} value={side} onValueChange={setSide} options={[{ value: 'c', label: t('site.how.creators') }, { value: 'b', label: t('site.how.brands') }]} />;

  return (
    <SiteLayout current="how" nav={nav}>
      <HeroSlider
        eyebrow={t('site.how.eyebrow')}
        slides={SLIDES.map((src, k) => ({ src, title: t(`site.how.s${(k + 1) as 1 | 2 | 3}Title`), lead: t(`site.how.s${(k + 1) as 1 | 2 | 3}Lead`) }))}
        pagerLabel={t('site.slides')}
        prevLabel={t('site.prev')}
        nextLabel={t('site.next')}
      />

      <section className="relative mx-auto max-w-7xl px-5 pt-16 pb-24 md:px-8" aria-labelledby="how-steps">
        <RuleTitle id="how-steps" action={<div className="hidden w-80 md:block">{switcher}</div>}>
          {t('site.how.stepsTitle')}
        </RuleTitle>
        <div className="mb-8 md:hidden">{switcher}</div>
        <ol className="ch-focus-list">
          {STEPS.map((n, i) => (
            <Reveal as="li" key={`${side}${n}`} delay={(i % 3) as 0 | 1 | 2} className="border-b border-border">
              <div className="ch-focus-row grid grid-cols-12 items-center gap-x-4 gap-y-2 py-8 md:py-10">
                <span className="col-span-3 font-display ch-head text-6xl leading-none tabular-nums md:col-span-2 md:text-7xl">0{n}</span>
                <div className="col-span-9 flex flex-col gap-1 md:col-span-4">
                  <h3 className="font-display text-xl md:text-2xl">{t(`site.how.${side}${n}Title`)}</h3>
                  <span className="text-sm text-accent">{t(`site.how.${side}${n}Tag`)}</span>
                </div>
                <p className="col-span-12 text-sm leading-relaxed text-fg-muted md:col-span-4">{t(`site.how.${side}${n}Body`)}</p>
                <span className="col-span-12 ch-caps text-2xs text-fg-subtle md:col-span-2 md:text-right">{t(`site.how.${WHERE[i]!}`)}</span>
              </div>
            </Reveal>
          ))}
        </ol>
      </section>

      {/* The four kinds side by side, answering the same three questions in the same order. */}
      <section className="mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="how-types">
        <RuleTitle id="how-types">{t('site.how.typesTitle')}</RuleTitle>
        <Reveal as="p" className="mb-12 max-w-2xl text-fg-muted">
          {t('site.how.typesLead')}
        </Reveal>
        <Reveal>
          <ul className="grid gap-px overflow-hidden rounded-lg bg-border ring-1 ring-border md:grid-cols-2 xl:grid-cols-4">
            {TYPES.map((x) => (
              <li key={x.key} className="flex flex-col gap-8 bg-surface p-6 transition-colors transition-base hover:bg-surface-raised md:p-8">
                <div className="flex items-center justify-between gap-4">
                  <Icon name={x.icon} size="lg" className="text-accent" />
                  <Pill tone="accent">{t(`site.how.${x.key}Tag`)}</Pill>
                </div>
                <div className="flex flex-1 flex-col gap-3">
                  <h3 className="font-display text-2xl">{t(`site.how.${x.key}Title`)}</h3>
                  <p className="leading-relaxed text-fg-muted">{t(`site.how.${x.key}Body`)}</p>
                </div>
                <dl className="flex flex-col">
                  {ROWS.map((r) => (
                    <div key={r} className="grid grid-cols-3 gap-4 border-t border-border py-3 lg:last:min-h-16">
                      <dt className="text-sm text-fg-subtle">{t(`site.how.row${r}`)}</dt>
                      <dd className="col-span-2 text-sm">{t(`site.how.${x.key}${r}`)}</dd>
                    </div>
                  ))}
                </dl>
              </li>
            ))}
          </ul>
        </Reveal>
      </section>

      <section className="relative mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="how-reward">
        <RuleTitle id="how-reward">{t('site.how.rewardTitle')}</RuleTitle>
        <Reveal as="p" className="mb-12 max-w-2xl text-fg-muted">
          {t('site.how.rewardBody')}
        </Reveal>
        <ul className="grid grid-cols-2 gap-x-5 gap-y-10 lg:grid-cols-4 lg:gap-x-8">
          {REWARDS.map((r, i) => (
            <Reveal as="li" key={r.key} delay={i as 0 | 1 | 2 | 3} className="group flex flex-col gap-3">
              <div className="relative aspect-square overflow-hidden bg-surface">
                <img src={photo(r.photo)} alt="" aria-hidden="true" loading="lazy" className="size-full object-cover grayscale" />
                <span className="absolute top-3 left-3 bg-fg px-2 py-1 ch-caps text-2xs text-bg">0{i + 1}</span>
              </div>
              <h3 className="font-display text-xl">{t(`rewards.${r.name}`)}</h3>
              <span className="text-sm text-accent">{t(`site.how.${r.name}Tag`)}</span>
              <p className="text-sm leading-relaxed text-fg-muted">{t(`site.how.reward${r.key}Body`)}</p>
            </Reveal>
          ))}
        </ul>
      </section>

      {/* The card and what it does, side by side on one dimmed photo. */}
      <PhotoBand src={photo('band-bar')} labelledBy="how-card">
        <div className="mx-auto grid max-w-7xl items-center gap-12 px-5 py-20 md:px-8 md:py-28 lg:grid-cols-2 lg:gap-20">
          <Reveal className="flex flex-col gap-5">
            <Pill tone="accent" className="self-start">{t('site.how.cardEyebrow')}</Pill>
            <h2 id="how-card" className="text-balance font-display ch-head text-4xl md:text-6xl">
              {t('site.how.cardTitle')}
            </h2>
            <p className="max-w-xl text-lg leading-relaxed text-fg-muted">{t('site.how.cardBody')}</p>
          </Reveal>
          <Reveal delay={1} className="w-full max-w-lg justify-self-center lg:justify-self-end">
            {/* The card as members see it in the app: Standard lime with the sheen, MEMBER, a made-up number (user decision 2026-12-19). */}
            <MemberPass
              dense
              shimmer="sheen"
              finish="standard"
              label={t('card.cardLabel', { name: t('site.how.cardName') })}
              brand={t('card.brand')}
              name={t('site.how.cardName')}
              handle={t('site.how.cardHandle')}
              badge={<span className="ch-caps text-xs font-semibold tracking-widest">{t('tier.member')}</span>}
              facts={[
                { label: t('card.number'), value: '1111 0000' },
                { label: t('card.since'), value: 'Dec 2026' },
              ]}
              code={<QrCode bare level="L" value={`${window.location.origin}/M0000`.toUpperCase()} label={t('card.qrLabel')} className="size-16" />}
            />
          </Reveal>
        </div>
      </PhotoBand>

      <section className="relative mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="how-standing">
        <RuleTitle id="how-standing">{t('site.how.standingTitle')}</RuleTitle>
        <Reveal as="p" className="mb-14 max-w-2xl text-fg-muted">
          {t('site.how.standingBody')}
        </Reveal>
        <ol className="grid gap-10 md:grid-cols-4 md:items-end md:gap-6">
          {STANDING.map((s, i) => (
            <Reveal as="li" key={s} delay={i as 0 | 1 | 2 | 3} className="flex flex-col gap-3">
              {/* Only City Elite has the crown, the logo's own (user decision 2026-12-23). */}
              <span className="flex items-end gap-3">
                {i === 3 ? <Icon name="logo" size="lg" className="text-brand" /> : null}
                <span className={cx('font-display ch-head leading-none', STANDING_SIZE[i])}>{t(`tier.${s}`)}</span>
              </span>
              <span className="max-w-xs text-sm leading-relaxed text-fg-muted">{t(STANDING_HINT[s])}</span>
            </Reveal>
          ))}
        </ol>
        <Reveal as="p" className="mt-14 max-w-2xl text-fg-muted">
          {t('site.how.standingPerks')}
        </Reveal>
      </section>

      <section className="mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="how-faq">
        <RuleTitle id="how-faq">{t('site.how.faqTitle')}</RuleTitle>
        <Reveal>
          <Accordion items={FAQ.map((n) => ({ key: n, title: t(`site.how.q${n}`), body: t(`site.how.a${n}`) }))} />
        </Reveal>
      </section>
    </SiteLayout>
  );
}
