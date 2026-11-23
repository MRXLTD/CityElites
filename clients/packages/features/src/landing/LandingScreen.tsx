import { t } from '@collabhub/i18n';
import { Button, Card, Marquee, Pill } from '@collabhub/ui';
import { SiteLayout, type SiteNav } from '../site/SiteLayout';

const STEPS = ['1', '2', '3', '4'] as const;
const STRIP = ['strip1', 'strip2', 'strip3', 'strip4', 'strip5'] as const;
// Landing photography (Unsplash), served from the site's public folder.
const HERO_PHOTO = '/gfx/images/landing/bailey-alexander-Ms2AGDRcOLo-unsplash.webp';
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
  return (
    <SiteLayout current="home" nav={{ onNavigate, onJoin, onJoinBrand, onLogin }} cta={false}>
        {/* The hero photo runs up under the clear header and fades into the page behind the words. */}
        <div className="relative isolate -mt-16 overflow-hidden lg:-mt-20">
          <img src={HERO_PHOTO} alt="" aria-hidden="true" className="absolute inset-0 -z-10 size-full object-cover" />
          <div aria-hidden="true" className="absolute inset-0 -z-10 bg-linear-to-r from-bg/95 via-bg/60 to-transparent" />
          <div aria-hidden="true" className="absolute inset-x-0 bottom-0 -z-10 h-1/3 bg-linear-to-t from-bg to-transparent" />
        <section className="mx-auto flex max-w-6xl flex-col items-start gap-8 px-5 pt-32 pb-24 md:px-8 md:pt-40 lg:pt-52 lg:pb-36">
          <Pill tone="accent" className="ch-caps">{t('landing.eyebrow')}</Pill>
          <h1 className="font-display ch-head text-5xl leading-none tracking-tight md:text-7xl lg:text-8xl">{t('landing.title')}</h1>
          <p className="max-w-xl text-lg text-fg-muted">{t('landing.lead')}</p>
          <div className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
            <Button size="lg" className="whitespace-nowrap" onClick={onJoin}>{t('auth.requestMembership')}</Button>
            <Button size="lg" variant="secondary" className="whitespace-nowrap" arrow={false} onClick={onJoinBrand}>{t('landing.forVenues')}</Button>
          </div>
        </section>
        </div>

        {/* Rawtracks text marquee on a looping video. */}
        <Marquee items={STRIP.map((k) => t(`landing.${k}`))} videoSrc={STRIP_VIDEO} />

        <section className="mx-auto max-w-6xl px-5 py-20 md:px-8" aria-labelledby="landing-how">
          <h2 id="landing-how" className="font-display ch-head mb-10 text-3xl md:text-4xl">{t('landing.howTitle')}</h2>
          <ol className="grid gap-10 md:grid-cols-2 lg:grid-cols-4">
            {STEPS.map((n) => (
              <li key={n} className="flex flex-col gap-3">
                <img
                  src={`/gfx/images/landing/steps/step${n}.webp`}
                  alt=""
                  aria-hidden="true"
                  loading="lazy"
                  className="mb-2 aspect-square w-full object-cover"
                />
                <span className="font-display ch-head text-4xl text-accent">0{n}</span>
                <h3 className="font-display text-xl">{t(`landing.step${n}Title`)}</h3>
                <p className="text-sm leading-relaxed text-fg-muted">{t(`landing.step${n}Body`)}</p>
              </li>
            ))}
          </ol>
        </section>

        <section className="mx-auto grid max-w-6xl gap-4 px-5 pb-20 md:grid-cols-2 md:px-8">
          {/* Both cards sit on a photo, words at the bottom (Rawtracks banner cards). */}
          <Card padding="lg" className="on-dark relative isolate flex min-h-96 flex-col items-start justify-end gap-4 overflow-hidden">
            <img src={CREATORS_PHOTO} alt="" aria-hidden="true" loading="lazy" className="absolute inset-0 -z-10 size-full object-cover" />
            <div aria-hidden="true" className="scrim-bottom absolute inset-0 -z-10" />
            <span className="ch-caps text-xs text-accent">{t('landing.creatorsEyebrow')}</span>
            <h2 className="font-display ch-head text-3xl md:text-4xl">{t('landing.creatorsTitle')}</h2>
            <p className="text-fg-muted">{t('landing.creatorsBody')}</p>
            <Button variant="secondary" onClick={onJoin}>{t('landing.creatorsCta')}</Button>
          </Card>
          <Card padding="lg" className="on-lime relative isolate flex min-h-96 flex-col items-start justify-end gap-4 overflow-hidden">
            <img src={BRANDS_PHOTO} alt="" aria-hidden="true" loading="lazy" className="absolute inset-0 -z-10 size-full object-cover" />
            <span className="ch-caps text-xs text-accent">{t('landing.brandsEyebrow')}</span>
            <h2 className="font-display ch-head text-3xl md:text-4xl">{t('landing.brandsTitle')}</h2>
            <p className="text-fg-muted">{t('landing.brandsBody')}</p>
            <Button variant="quiet" className="on-lime-button" onClick={onJoinBrand}>{t('landing.brandsCta')}</Button>
          </Card>
        </section>

        {/* The selective block runs edge to edge on its own photo (cropped past the file's black bars); the words keep to the column. */}
        <section className="relative isolate overflow-hidden">
          <img src={SELECTIVE_PHOTO} alt="" aria-hidden="true" loading="lazy" className="absolute inset-0 -z-10 size-full scale-125 object-cover" />
          <div aria-hidden="true" className="absolute inset-0 -z-10 bg-linear-to-r from-bg/90 via-bg/45 to-transparent" />
          <div aria-hidden="true" className="absolute inset-x-0 top-0 -z-10 h-1/4 bg-linear-to-b from-bg to-transparent" />
          <div aria-hidden="true" className="absolute inset-x-0 bottom-0 -z-10 h-1/4 bg-linear-to-t from-bg to-transparent" />
          <div className="mx-auto flex max-w-6xl flex-col items-start gap-6 px-5 py-24 md:px-8 md:py-32 lg:py-40">
            <h2 className="font-display ch-head max-w-3xl text-3xl md:text-5xl">{t('landing.positionTitle')}</h2>
            <p className="max-w-2xl text-lg text-fg-muted">{t('landing.positionBody')}</p>
            <div className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
              <Button size="lg" className="whitespace-nowrap" onClick={onJoin}>{t('auth.requestMembership')}</Button>
              <Button size="lg" variant="quiet" className="whitespace-nowrap" arrow={false} onClick={onLogin}>{t('landing.haveAccount')}</Button>
            </div>
          </div>
        </section>
    </SiteLayout>
  );
}
