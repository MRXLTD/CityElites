import { t } from '@collabhub/i18n';
import { Button, Card, Marquee, Pill } from '@collabhub/ui';
import { SitePlans } from '../plans/SitePlans';
import { usePriceList } from '../plans/queries';
import { OPENING_PHOTOS, Reveal } from '../site/blocks';
import { SiteLayout, type SiteNav } from '../site/SiteLayout';

const STEPS = ['1', '2', '3', '4'] as const;
const STRIP = ['strip1', 'strip2', 'strip3', 'strip4', 'strip5'] as const;
// Landing photography, served from the site's public folder.
/** For browsers that can't read AVIF (OPENING_PHOTOS.home, half as large). */
const HERO_FALLBACK = '/gfx/images/landing/hero-home.webp';
const SELECTIVE_PHOTO = '/gfx/images/landing/nubelson-fernandes-iE71-TMrrkE-unsplash.webp';
const STRIP_VIDEO = '/gfx/video/landing-strip.mp4';
// Rawtracks artwork behind the two audience cards (placeholders until licensed art replaces them).
const CREATORS_PHOTO = '/gfx/images/landing/Event-img-8.jpg';
const BRANDS_PHOTO = '/gfx/images/landing/Banner-img-1.jpg';

/**
 * The public front door at / for guests (members land on Home). Carries the
 * original landing page's content: what it is, for creators, for brands,
 * how it works, the selective positioning, and the way in.
 */
export function LandingScreen({ onNavigate, onJoin, onJoinBrand, onLogin }: SiteNav) {
  const nav = { onNavigate, onJoin, onJoinBrand, onLogin };
  // The plans stand here while they cost less for a new brand (user decision 2026-12-30).
  const sale = usePriceList().data?.plans.some((p) => p.sale);
  return (
    <SiteLayout current="home" nav={nav} cta={false}>
        {/* The hero photo runs up under the clear header. Both faces are free of the words at every width: above them up to tablets, beside them from there on (`.ch-home-photo`, user decision 2026-12-31). */}
        <div className="relative isolate -mt-16 overflow-hidden lg:-mt-20">
          <picture className="ch-home-photo -z-10">
            <source srcSet={OPENING_PHOTOS.home} type="image/avif" />
            <img src={HERO_FALLBACK} alt="" decoding="sync" fetchPriority="high" />
          </picture>
        <section className="mx-auto ch-home-words flex max-w-7xl flex-col items-start gap-5 px-5 pb-16 md:gap-8 md:px-8 md:pb-24 lg:pb-36">
          <Reveal><Pill tone="accent">{t('landing.eyebrow')}</Pill></Reveal>
          <Reveal as="h1" delay={1} className="max-w-4xl font-display ch-head text-5xl leading-none tracking-tight md:text-7xl lg:max-w-md lg:text-6xl xl:max-w-4xl xl:text-7xl">{t('landing.title')}</Reveal>
          <Reveal as="p" delay={2} className="max-w-xl text-base text-fg-muted md:text-lg lg:max-w-sm xl:max-w-xl">{t('landing.lead')}</Reveal>
          <Reveal atOnce delay={3} className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
            <Button size="lg" className="whitespace-nowrap" onClick={onJoin}>{t('auth.requestMembership')}</Button>
            <Button size="lg" variant="secondary" className="whitespace-nowrap" arrow={false} onClick={onJoinBrand}>{t('landing.forBrands')}</Button>
          </Reveal>
        </section>
        </div>

        {/* Rawtracks text marquee on a looping video. */}
        <Marquee items={STRIP.map((k) => t(`landing.${k}`))} videoSrc={STRIP_VIDEO} />

        <section className="mx-auto max-w-7xl px-5 py-20 md:px-8" aria-labelledby="landing-how">
          <Reveal className="mb-10 flex items-end justify-between gap-6 border-b border-border pb-6">
            <h2 id="landing-how" className="font-display ch-head text-4xl md:text-6xl">{t('landing.howTitle')}</h2>
            <Button variant="quiet" size="sm" className="shrink-0 whitespace-nowrap" onClick={() => onNavigate('/how-it-works')}>{t('landing.howCta')}</Button>
          </Reveal>
          <ol className="grid gap-10 md:grid-cols-2 lg:grid-cols-4">
            {STEPS.map((n, i) => (
              <Reveal as="li" key={n} delay={i as 0 | 1 | 2 | 3} className="group flex flex-col gap-3">
                <div className="mb-2 aspect-square overflow-hidden">
                <img
                  src={`/gfx/images/landing/steps/step${n}.webp`}
                  alt=""
                  aria-hidden="true"
                  loading="lazy"
                  className="size-full object-cover grayscale"
                />
                </div>
                <span className="font-display ch-head text-4xl text-accent">0{n}</span>
                <h3 className="font-display text-xl">{t(`landing.step${n}Title`)}</h3>
                <p className="text-sm leading-relaxed text-fg-muted">{t(`landing.step${n}Body`)}</p>
              </Reveal>
            ))}
          </ol>
        </section>

        <section className="mx-auto grid max-w-7xl gap-4 px-5 py-20 md:grid-cols-2 md:px-8">
          {/* Both cards sit on a photo, words at the bottom (Rawtracks banner cards). */}
          <Card padding="lg" className="on-dark relative isolate flex min-h-96 flex-col items-start justify-end gap-4 overflow-hidden">
            <img src={CREATORS_PHOTO} alt="" aria-hidden="true" loading="lazy" className="absolute inset-0 -z-10 size-full object-cover grayscale" />
            <div aria-hidden="true" className="scrim-bottom absolute inset-0 -z-10" />
            <Pill tone="accent">{t('landing.creatorsEyebrow')}</Pill>
            <h2 className="font-display ch-head text-3xl md:text-4xl">{t('landing.creatorsTitle')}</h2>
            <p className="text-fg-muted">{t('landing.creatorsBody')}</p>
            <Button variant="secondary" onClick={onJoin}>{t('landing.creatorsCta')}</Button>
          </Card>
          <Card padding="lg" className="on-lime relative isolate flex min-h-96 flex-col items-start justify-end gap-4 overflow-hidden">
            <img src={BRANDS_PHOTO} alt="" aria-hidden="true" loading="lazy" className="absolute inset-0 -z-10 size-full object-cover" />
            <Pill tone="accent">{t('landing.brandsEyebrow')}</Pill>
            <h2 className="font-display ch-head text-3xl md:text-4xl">{t('landing.brandsTitle')}</h2>
            <p className="text-fg-muted">{t('landing.brandsBody')}</p>
            <Button variant="quiet" className="on-lime-button" onClick={onJoinBrand}>{t('landing.brandsCta')}</Button>
          </Card>
        </section>

        {/* The selective block runs edge to edge on its own photo (cropped past the file's black bars); the words keep to the column. */}
        {sale ? <SitePlans {...nav} /> : null}

        <section className="relative isolate overflow-hidden">
          <img src={SELECTIVE_PHOTO} alt="" aria-hidden="true" loading="lazy" className="absolute inset-0 -z-10 size-full scale-125 object-cover grayscale" />
          <div aria-hidden="true" className="absolute inset-0 -z-10 bg-linear-to-r from-bg/90 via-bg/45 to-transparent" />
          <div aria-hidden="true" className="absolute inset-x-0 top-0 -z-10 h-1/4 bg-linear-to-b from-bg to-transparent" />
          <div aria-hidden="true" className="absolute inset-x-0 bottom-0 -z-10 h-1/4 bg-linear-to-t from-bg to-transparent" />
          <div className="mx-auto flex max-w-7xl flex-col items-start gap-6 px-5 py-24 md:px-8 md:py-32 lg:py-40">
            <Reveal as="h2" className="font-display ch-head max-w-3xl text-3xl md:text-5xl">{t('landing.positionTitle')}</Reveal>
            <Reveal as="p" delay={1} className="max-w-2xl text-lg text-fg-muted">{t('landing.positionBody')}</Reveal>
            <div className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
              <Button size="lg" className="whitespace-nowrap" onClick={onJoin}>{t('auth.requestMembership')}</Button>
              <Button size="lg" variant="quiet" className="whitespace-nowrap" arrow={false} onClick={onLogin}>{t('landing.haveAccount')}</Button>
            </div>
          </div>
        </section>
    </SiteLayout>
  );
}
