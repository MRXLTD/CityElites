import { t } from '@collabhub/i18n';
import { SectionTitle, SiteHero, SiteLayout, type SiteNav } from './SiteLayout';

const HERO_PHOTO = '/gfx/images/landing/nubelson-fernandes-iE71-TMrrkE-unsplash.webp';
const VENUES_PHOTO = '/gfx/images/landing/steps/step1.webp';
const CREATORS_PHOTO = '/gfx/images/landing/steps/step4.webp';
const VALUES = ['1', '2', '3', '4'] as const;

/** /about: why the club exists, what it holds to, and who it is for. */
export function AboutScreen(nav: SiteNav) {
  return (
    <SiteLayout current="about" nav={nav}>
      <SiteHero eyebrow={t('site.about.eyebrow')} title={t('site.about.title')} lead={t('site.about.lead')} photo={HERO_PHOTO} />

      <section className="mx-auto grid max-w-6xl gap-10 px-5 py-16 md:px-8 lg:grid-cols-12" aria-labelledby="about-story">
        <div className="lg:col-span-5">
          <SectionTitle index="01" id="about-story" title={t('site.about.storyTitle')} />
        </div>
        <div className="flex flex-col gap-6 lg:col-span-7">
          <p className="font-display text-2xl leading-snug md:text-3xl">{t('site.about.story1')}</p>
          <p className="text-lg text-fg-muted">{t('site.about.story2')}</p>
        </div>
      </section>

      {/* Four principles as a numbered ledger: number, name, sentence. */}
      <section className="mx-auto max-w-6xl px-5 py-16 md:px-8" aria-labelledby="about-values">
        <SectionTitle index="02" id="about-values" title={t('site.about.valuesTitle')} />
        <ol className="grid gap-px overflow-hidden rounded-xl bg-border ring-1 ring-border sm:grid-cols-2">
          {VALUES.map((n) => (
            <li key={n} className="flex flex-col gap-4 bg-surface p-6 md:p-10">
              <span className="font-display ch-head text-6xl leading-none text-accent">0{n}</span>
              <h3 className="font-display ch-head text-2xl md:text-3xl">{t(`site.about.v${n}Title`)}</h3>
              <p className="text-fg-muted">{t(`site.about.v${n}Body`)}</p>
            </li>
          ))}
        </ol>
      </section>

      <section className="mx-auto max-w-6xl px-5 py-16 md:px-8" aria-labelledby="about-for">
        <SectionTitle index="03" id="about-for" title={t('site.about.forTitle')} />
        <div className="grid gap-4 md:grid-cols-2">
          {[
            { photo: VENUES_PHOTO, title: t('site.about.forVenues'), body: t('site.about.forVenuesBody') },
            { photo: CREATORS_PHOTO, title: t('site.about.forCreators'), body: t('site.about.forCreatorsBody') },
          ].map((x) => (
            <article key={x.title} className="on-dark relative isolate flex min-h-96 flex-col justify-end gap-3 overflow-hidden rounded-xl p-6 md:p-8">
              <img src={x.photo} alt="" aria-hidden="true" loading="lazy" className="absolute inset-0 -z-10 size-full object-cover grayscale" />
              <div aria-hidden="true" className="scrim-bottom absolute inset-0 -z-10" />
              <h3 className="font-display ch-head text-3xl md:text-4xl">{x.title}</h3>
              <p className="max-w-md text-fg-muted">{x.body}</p>
            </article>
          ))}
        </div>
      </section>

      <section className="mx-auto max-w-6xl px-5 py-20 md:px-8">
        <blockquote className="border-l-2 border-accent pl-6 font-display ch-head text-3xl leading-tight md:pl-10 md:text-5xl">{t('site.about.quote')}</blockquote>
      </section>
    </SiteLayout>
  );
}
