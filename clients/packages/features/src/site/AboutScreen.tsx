import { t } from '@collabhub/i18n';
import { Icon } from '@collabhub/ui';
import { DriftGallery, Manifesto, ParallaxBand, PhotoHero, PhotoStrip, Reveal, RoundArrow, RuleTitle, SideLabel, photo } from './blocks';
import { SiteLayout, type SiteNav } from './SiteLayout';

const VALUES = ['1', '2', '3', '4'] as const;
const GALLERY = ['face-1', 'venue-resort', 'face-3', 'hero-chef', 'face-2', 'venue-dinner', 'face-5', 'venue-hotel', 'face-4', 'venue-stage'];
const STRIP = ['venue-cocktail', 'face-2', 'step-table', 'venue-room', 'venue-garnish', 'face-5', 'venue-cafe', 'step-flambe', 'venue-pool', 'reward-gift'];

/**
 * /about, laid out like the Rawtracks About page: a full-bleed photo, a giant
 * manifesto whose key words underline themselves, a drifting staggered gallery,
 * the story in three columns, the principles as outlined numbers, who it is
 * for on two photo tiles, and the closing line on a parallax band.
 */
export function AboutScreen(nav: SiteNav) {
  return (
    <SiteLayout current="about" nav={nav}>
      <PhotoHero src={photo('hero-bar')} eyebrow={t('site.about.eyebrow')} title={t('site.about.title')} lead={t('site.about.lead')} />

      <section className="mx-auto flex max-w-7xl flex-col items-start gap-10 px-5 py-24 md:px-8 md:py-32">
        <Manifesto text={t('site.about.manifesto')} />
        <Reveal delay={1}>
          <RoundArrow label={t('site.about.howLink')} onClick={() => nav.onNavigate('/how-it-works')} />
        </Reveal>
      </section>

      <DriftGallery photos={GALLERY.map(photo)} label={t('site.about.gallery')} />

      {/* The story in three columns, as on the Rawtracks About page. */}
      <section className="relative mx-auto grid max-w-7xl gap-10 px-5 py-24 md:grid-cols-12 md:px-8 md:py-32" aria-labelledby="about-story">
        <SideLabel>{t('site.about.storySide')}</SideLabel>
        <Reveal className="md:col-span-3">
          <h2 id="about-story" className="ch-caps text-xs text-fg-subtle">
            {t('site.about.storyTitle')}
          </h2>
        </Reveal>
        <Reveal delay={1} as="p" className="font-display ch-head text-3xl leading-tight md:col-span-5 md:text-4xl">
          {t('site.about.story1')}
        </Reveal>
        <Reveal delay={2} className="flex flex-col gap-6 md:col-span-4">
          <p className="leading-relaxed text-fg-muted">{t('site.about.story2')}</p>
          <button type="button" onClick={() => nav.onNavigate('/contact')} className="group flex w-fit items-center gap-2 font-display text-lg outline-focus focus-visible:outline-2">
            {t('site.about.storyLink')}
            <Icon name="arrowUpRight" size="sm" className="text-accent transition-transform transition-base group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
          </button>
        </Reveal>
      </section>

      {/* Principles: a ledger of outlined numbers that fill with the accent on hover. */}
      <section className="relative mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="about-values">
        <SideLabel>{t('site.about.valuesSide')}</SideLabel>
        <RuleTitle id="about-values">{t('site.about.valuesTitle')}</RuleTitle>
        <ol>
          {VALUES.map((n, i) => (
            <Reveal as="li" key={n} delay={(i % 3) as 0 | 1 | 2} className="group grid grid-cols-12 items-center gap-4 border-b border-border py-10 md:py-14">
              <span className="col-span-12 font-display ch-head ch-outline text-8xl leading-none transition-colors transition-base group-hover:text-accent md:col-span-3 md:text-9xl">0{n}</span>
              <h3 className="col-span-12 font-display ch-head text-3xl md:col-span-4 md:text-5xl">{t(`site.about.v${n}Title`)}</h3>
              <p className="col-span-12 text-lg leading-relaxed text-fg-muted md:col-span-5">{t(`site.about.v${n}Body`)}</p>
            </Reveal>
          ))}
        </ol>
      </section>

      {/* Who it is for: two tall photo tiles that zoom slowly on hover. */}
      <section className="mx-auto max-w-7xl px-5 py-24 md:px-8" aria-labelledby="about-for">
        <RuleTitle id="about-for">{t('site.about.forTitle')}</RuleTitle>
        <div className="grid gap-5 md:grid-cols-2 md:gap-8">
          {[
            { src: photo('venue-resort'), title: t('site.about.forVenues'), body: t('site.about.forVenuesBody'), go: nav.onJoinBrand },
            { src: photo('face-4'), title: t('site.about.forCreators'), body: t('site.about.forCreatorsBody'), go: nav.onJoin },
          ].map((x, i) => (
            <Reveal key={x.title} delay={i as 0 | 1} className={i === 1 ? 'md:mt-24' : ''}>
              <button type="button" onClick={x.go} className="on-dark group relative isolate flex h-128 w-full flex-col justify-end gap-3 overflow-hidden p-6 text-left outline-focus focus-visible:outline-2 md:h-160 md:p-10">
                <img src={x.src} alt="" aria-hidden="true" loading="lazy" className="absolute inset-0 -z-10 size-full object-cover grayscale transition-transform transition-slow group-hover:scale-105" />
                <span aria-hidden="true" className="scrim-bottom absolute inset-0 -z-10" />
                <span className="flex items-center justify-between gap-4">
                  <span className="font-display ch-head text-4xl md:text-6xl">{x.title}</span>
                  <Icon name="arrowUpRight" size="lg" className="text-accent transition-transform transition-base group-hover:translate-x-1 group-hover:-translate-y-1" />
                </span>
                <span className="max-w-md text-fg-muted">{x.body}</span>
              </button>
            </Reveal>
          ))}
        </div>
      </section>

      <ParallaxBand src={photo('band-terrace')} tile={{ text: t('site.about.joinTile'), onClick: nav.onJoin }} side="left">
        <div className="mx-auto flex h-full max-w-7xl items-center px-5 md:justify-end md:px-8">
          <Reveal as="blockquote" className="on-dark max-w-xl font-display ch-head text-3xl leading-tight md:text-5xl">
            {t('site.about.quote')}
          </Reveal>
        </div>
      </ParallaxBand>

      <div className="pt-20">
        <PhotoStrip photos={STRIP.map(photo)} label={t('site.strip')} />
      </div>
    </SiteLayout>
  );
}
