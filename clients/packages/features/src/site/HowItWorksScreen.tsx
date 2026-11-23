import { t } from '@collabhub/i18n';
import { Icon, MemberPass, QrCode, SegmentedControl, cx } from '@collabhub/ui';
import { useState } from 'react';
import { HeroSlider, ParallaxBand, PhotoStrip, Reveal, RuleTitle, SideLabel, photo } from './blocks';
import { SiteLayout, type SiteNav } from './SiteLayout';

const STEPS = ['1', '2', '3', '4', '5'] as const;
const WHERE = ['whereApp', 'whereApp', 'whereApp', 'whereVenue', 'whereAfter'] as const;
const STEP_PHOTOS = { c: ['face-2', 'venue-resort', 'step-table', 'step-pour', 'step-creator'], b: ['venue-chef', 'step-flambe', 'face-4', 'venue-cocktail', 'step-cocktails'] } as const;
const STEP_TOPS = ['top-0', 'top-24', 'top-56', 'top-80', 'top-112'] as const;
const TYPES = ['review', 'ad', 'attendance'] as const;
const REWARDS = [
  { key: 'Experience', name: 'experience', photo: 'reward-experience' },
  { key: 'Product', name: 'product', photo: 'reward-product' },
  { key: 'GiftCard', name: 'giftCard', photo: 'reward-gift' },
  { key: 'Custom', name: 'custom', photo: 'reward-custom' },
] as const;
const STANDING = ['new', 'building', 'well', 'highly'] as const;
const STANDING_SIZE = ['text-2xl', 'text-3xl', 'text-4xl', 'text-5xl text-accent'] as const;
const FAQ = ['1', '2', '3', '4', '5'] as const;
const STRIP = ['step-pour', 'venue-garnish', 'face-1', 'venue-plates', 'venue-room', 'step-cocktails', 'face-3', 'venue-pool', 'venue-confetti', 'venue-kitchen'];
const SLIDES = ['hero-dining', 'hero-chef', 'hero-phone'] as const;

/**
 * /how-it-works, laid out like a Rawtracks event page: a hero slider, the steps
 * as a tour list (big numbers, accent tags, a photo beside the hovered row),
 * the kinds as a giant type list, the rewards as a release grid, the card on a
 * parallax band, standing as a rising scale, and the questions.
 */
export function HowItWorksScreen(nav: SiteNav) {
  const [side, setSide] = useState<'c' | 'b'>('c');
  const [hover, setHover] = useState<number | null>(null);
  const switcher = <SegmentedControl block label={t('site.how.sideLabel')} value={side} onValueChange={setSide} options={[{ value: 'c', label: t('site.how.creators') }, { value: 'b', label: t('site.how.brands') }]} />;

  return (
    <SiteLayout current="how" nav={nav}>
      <HeroSlider
        slides={SLIDES.map((p, k) => ({ src: photo(p), title: t(`site.how.s${(k + 1) as 1 | 2 | 3}Title`), lead: t(`site.how.s${(k + 1) as 1 | 2 | 3}Lead`) }))}
        tile={{ text: t('auth.requestMembership'), onClick: nav.onJoin }}
        prevLabel={t('site.prev')}
        nextLabel={t('site.next')}
        pagerLabel={t('site.slides')}
      />

      <section className="relative mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="how-steps">
        <SideLabel>{t('site.how.stepsSide')}</SideLabel>
        <RuleTitle id="how-steps" action={<div className="hidden w-80 md:block">{switcher}</div>}>
          {t('site.how.stepsTitle')}
        </RuleTitle>
        <div className="mb-8 md:hidden">{switcher}</div>
        <ol className="relative" onPointerLeave={() => setHover(null)}>
          {STEPS.map((n, i) => (
            <Reveal as="li" key={`${side}${n}`} delay={(i % 3) as 0 | 1 | 2} className="relative border-b border-border">
              <div onPointerEnter={() => setHover(i)} className="grid grid-cols-12 items-baseline gap-x-4 gap-y-2 py-8 md:py-10">
                <span className="col-span-3 font-display ch-head text-6xl leading-none tabular-nums md:col-span-2 md:text-7xl">0{n}</span>
                <div className="col-span-9 flex flex-col gap-1 md:col-span-4">
                  <h3 className="font-display text-xl md:text-2xl">{t(`site.how.${side}${n}Title`)}</h3>
                  <span className="text-sm text-accent">{t(`site.how.${side}${n}Tag`)}</span>
                </div>
                <p className="col-span-12 text-sm leading-relaxed text-fg-muted md:col-span-4">{t(`site.how.${side}${n}Body`)}</p>
                <span className="col-span-12 flex items-center gap-2 ch-caps text-2xs md:col-span-2 md:justify-end">
                  {t(`site.how.${WHERE[i]!}`)}
                  <Icon name="arrowUpRight" size="sm" className="text-accent" />
                </span>
              </div>
            </Reveal>
          ))}
          {STEP_PHOTOS[side].map((p, i) => (
            <img
              key={`${side}-${p}`}
              src={photo(p)}
              alt=""
              aria-hidden="true"
              loading="lazy"
              className={cx(
                'pointer-events-none absolute right-48 hidden h-56 w-44 object-cover grayscale shadow-lg transition-all transition-base xl:block',
                STEP_TOPS[i],
                hover === i ? 'scale-100 opacity-100' : 'scale-95 opacity-0',
              )}
            />
          ))}
        </ol>
      </section>

      <section className="mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="how-types">
        <RuleTitle id="how-types">{t('site.how.typesTitle')}</RuleTitle>
        <ul className="flex flex-col items-center gap-4 text-center md:gap-6">
          {TYPES.map((x, i) => (
            <Reveal as="li" key={x} delay={i as 0 | 1 | 2} className="group">
              <span className="relative font-display ch-head text-5xl leading-none transition-colors transition-base group-hover:text-accent md:text-8xl lg:text-9xl">
                {t(`site.how.${x}Title`)}
                <sup className="absolute top-1 -right-2 translate-x-full ch-caps text-2xs font-normal text-fg-muted md:top-4">{t(`site.how.${x}Tag`)}</sup>
              </span>
            </Reveal>
          ))}
        </ul>
        <div className="mt-16 grid gap-8 border-t border-border pt-10 md:grid-cols-3">
          {TYPES.map((x, i) => (
            <Reveal key={x} delay={i as 0 | 1 | 2} className="flex flex-col gap-2">
              <span className="ch-caps text-2xs text-accent">{t(`site.how.${x}Title`)}</span>
              <p className="text-sm leading-relaxed text-fg-muted">{t(`site.how.${x}Body`)}</p>
            </Reveal>
          ))}
        </div>
      </section>

      <section className="relative mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="how-reward">
        <SideLabel>{t('site.how.rewardsSide')}</SideLabel>
        <RuleTitle id="how-reward">{t('site.how.rewardTitle')}</RuleTitle>
        <Reveal as="p" className="mb-12 max-w-2xl text-fg-muted">
          {t('site.how.rewardBody')}
        </Reveal>
        <ul className="grid grid-cols-2 gap-x-5 gap-y-10 lg:grid-cols-4 lg:gap-x-8">
          {REWARDS.map((r, i) => (
            <Reveal as="li" key={r.key} delay={i as 0 | 1 | 2 | 3} className="group flex flex-col gap-3">
              <div className="relative aspect-square overflow-hidden bg-surface">
                <img src={photo(r.photo)} alt="" aria-hidden="true" loading="lazy" className="size-full object-cover grayscale transition-transform transition-slow group-hover:scale-110" />
                <span className="absolute top-3 left-3 bg-fg px-2 py-1 ch-caps text-2xs text-bg">0{i + 1}</span>
              </div>
              <h3 className="font-display text-xl">{t(`rewards.${r.name}`)}</h3>
              <span className="text-sm text-accent">{t(`site.how.${r.name}Tag`)}</span>
              <p className="text-sm leading-relaxed text-fg-muted">{t(`site.how.reward${r.key}Body`)}</p>
            </Reveal>
          ))}
        </ul>
      </section>

      <ParallaxBand src={photo('band-bar')}>
        <div className="mx-auto flex h-full max-w-7xl items-center justify-center px-5 md:justify-end md:px-8">
          <div className="w-full max-w-sm -rotate-6 transition-transform transition-slow hover:rotate-0 md:max-w-md">
            <MemberPass
              compact
              shimmer="holo"
              label={t('card.cardLabel', { name: t('site.how.cardName') })}
              brand={t('card.brand')}
              name={t('site.how.cardName')}
              handle={t('site.how.cardHandle')}
              badge={<span className="ch-caps text-xs font-semibold tracking-widest">{t('tier.member')}</span>}
              facts={[
                { label: t('card.number'), value: '2048 1766' },
                { label: t('card.since'), value: '2026' },
              ]}
              code={<QrCode bare level="L" value="HTTPS://CITYELITES.EXAMPLE/M0000" label={t('card.qrLabel')} className="size-12" />}
            />
          </div>
        </div>
      </ParallaxBand>
      <section className="mx-auto grid max-w-7xl gap-6 px-5 py-20 md:grid-cols-12 md:px-8" aria-labelledby="how-card">
        <Reveal className="md:col-span-5">
          <span className="ch-caps text-xs text-accent">{t('site.how.cardEyebrow')}</span>
          <h2 id="how-card" className="mt-3 font-display ch-head text-4xl md:text-6xl">
            {t('site.how.cardTitle')}
          </h2>
        </Reveal>
        <Reveal delay={1} as="p" className="text-lg leading-relaxed text-fg-muted md:col-span-6 md:col-start-7 md:self-end">
          {t('site.how.cardBody')}
        </Reveal>
      </section>

      <section className="relative mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="how-standing">
        <SideLabel>{t('site.how.standingSide')}</SideLabel>
        <RuleTitle id="how-standing">{t('site.how.standingTitle')}</RuleTitle>
        <Reveal as="p" className="mb-14 max-w-2xl text-fg-muted">
          {t('site.how.standingBody')}
        </Reveal>
        <ol className="flex flex-col gap-6 md:flex-row md:items-end md:justify-between md:gap-4">
          {STANDING.map((s, i) => (
            <Reveal as="li" key={s} delay={i as 0 | 1 | 2 | 3} className="flex items-end gap-3">
              <Icon name="seal" size={i === 3 ? 'lg' : 'md'} className={i === 3 ? 'text-accent' : 'text-fg-subtle'} />
              <span className={cx('font-display ch-head leading-none', STANDING_SIZE[i])}>{t(`standing.${s}`)}</span>
            </Reveal>
          ))}
        </ol>
      </section>

      <section className="mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="how-faq">
        <RuleTitle id="how-faq">{t('site.how.faqTitle')}</RuleTitle>
        <div className="flex flex-col">
          {FAQ.map((n, i) => (
            <Reveal key={n} delay={(i % 3) as 0 | 1 | 2}>
              <details className="group border-b border-border">
                <summary className="grid cursor-pointer list-none grid-cols-12 items-center gap-4 py-7 outline-focus focus-visible:outline-2">
                  <span className="col-span-2 font-display ch-outline text-4xl leading-none tabular-nums md:col-span-1 md:text-5xl">0{n}</span>
                  <span className="col-span-8 font-display text-xl md:col-span-10 md:text-2xl">{t(`site.how.q${n}`)}</span>
                  <span className="col-span-2 flex justify-end md:col-span-1">
                    <span className="flex size-12 items-center justify-center rounded-round bg-surface-raised text-accent transition-transform transition-base group-open:rotate-45">
                      <Icon name="plus" size="sm" />
                    </span>
                  </span>
                </summary>
                <p className="max-w-3xl pb-8 text-fg-muted md:ml-20">{t(`site.how.a${n}`)}</p>
              </details>
            </Reveal>
          ))}
        </div>
      </section>

      <PhotoStrip photos={STRIP.map(photo)} label={t('site.strip')} />
    </SiteLayout>
  );
}
