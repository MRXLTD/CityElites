import { Icon, Pill, cx } from '@collabhub/ui';
import { useEffect, useRef, useState, type ElementType, type ReactNode } from 'react';

/** Greyscale photography for the public pages (Unsplash, fetched greyscale), served from the site's public folder. */
export const photo = (name: string) => `/gfx/images/site/${name}.webp`;

/** The photo each page opens on, fetched ahead so a page change dissolves into it. */
export const OPENING_PHOTOS = {
  home: '/gfx/images/landing/marex-kai-dj-ella.webp',
  how: photo('hero-dining'),
  download: photo('hero-download'),
  about: photo('hero-bar'),
} as const;

const reducedMotion = () => typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

/** Sets data-in on the element the first time it scrolls into view. */
function useInView<T extends HTMLElement>() {
  const ref = useRef<T>(null);
  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    if (typeof IntersectionObserver === 'undefined' || reducedMotion()) {
      el.setAttribute('data-in', '');
      return;
    }
    const io = new IntersectionObserver(
      (entries) => {
        for (const e of entries) {
          if (e.isIntersecting) {
            e.target.setAttribute('data-in', '');
            io.unobserve(e.target);
          }
        }
      },
      { rootMargin: '0px 0px -8% 0px', threshold: 0.12 },
    );
    io.observe(el);
    return () => io.disconnect();
  }, []);
  return ref;
}

/** A block that rises into place when it first scrolls into view (delay 0 to 4 staggers siblings). */
export function Reveal({ as: Tag = 'div', delay, className, children }: { as?: ElementType; delay?: 0 | 1 | 2 | 3 | 4; className?: string; children: ReactNode }) {
  const ref = useInView<HTMLElement>();
  return (
    <Tag ref={ref} data-delay={delay || undefined} className={cx('ch-reveal', className)}>
      {children}
    </Tag>
  );
}

/**
 * A full-bleed greyscale photo opening a page, the title sits low on the left.
 * It fills the screen; `banner` is a low one that leaves room for what follows:
 * from tablets up its photo keeps to the right and fades out behind the words.
 */
export function PhotoHero({ src, eyebrow, title, lead, banner, children }: { src: string; eyebrow?: string; title: string; lead?: string; banner?: boolean; children?: ReactNode }) {
  return (
    <div className={cx('relative isolate -mt-16 flex items-end overflow-hidden lg:-mt-20', banner ? 'min-h-96 lg:min-h-120' : 'min-h-svh lg:h-dvh lg:min-h-0')}>
      <div aria-hidden="true" className={cx('absolute inset-y-0 right-0 -z-10 w-full', banner && 'md:w-3/4 lg:w-2/3')}>
        <img src={src} alt="" decoding="sync" className={cx('size-full object-cover grayscale', banner && 'object-right-top')} />
        <div className={cx('absolute inset-0 bg-linear-to-t from-bg', banner ? 'via-bg/45 to-bg/40 md:via-bg/10 md:to-bg/30' : 'via-bg/40 to-bg/50')} />
        {banner ? <div className="absolute inset-0 hidden bg-linear-to-r from-bg via-bg/20 to-transparent md:block" /> : null}
      </div>
      <section className={cx('mx-auto flex w-full max-w-7xl flex-col items-start px-5 pt-32 md:px-8', banner ? 'gap-5 pb-10 lg:pb-14' : 'gap-6 pb-16 lg:pb-24')}>
        {eyebrow ? (
          <Reveal>
            <Pill tone="accent">{eyebrow}</Pill>
          </Reveal>
        ) : null}
        <Reveal as="h1" delay={1} className={cx('max-w-5xl font-display ch-head leading-none tracking-tight', banner ? 'text-balance text-5xl md:text-7xl' : 'text-6xl md:text-8xl lg:text-9xl')}>
          {title}
        </Reveal>
        {lead ? (
          <Reveal as="p" delay={2} className={cx('text-lg text-fg-muted', banner ? 'max-w-xl' : 'max-w-2xl')}>
            {lead}
          </Reveal>
        ) : null}
        {children}
      </section>
    </div>
  );
}

/** A round previous/next button of the hero slider. */
function SlideArrow({ label, back, onClick }: { label: string; back?: boolean; onClick: () => void }) {
  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      className={cx(
        'glass tap absolute top-1/2 flex size-12 -translate-y-1/2 items-center justify-center rounded-round text-fg ring-1 ring-border-strong outline-focus transition-colors transition-base hover:bg-action hover:text-action-fg focus-visible:outline-2',
        back ? 'left-5 md:left-8' : 'right-5 md:right-8',
      )}
    >
      <Icon name="arrow" className={back ? 'rotate-180' : undefined} />
    </button>
  );
}

export interface Slide {
  src: string;
  title: string;
  lead: string;
}

/**
 * The Rawtracks hero slider: full-bleed greyscale slides that cross-fade on
 * their own (7s, paused while hovered or with reduced motion), with a 01 02 03
 * pager, a running bar and round arrow buttons at the left and right edges.
 */
export function HeroSlider({ slides, pagerLabel, prevLabel, nextLabel }: { slides: readonly Slide[]; pagerLabel: string; prevLabel: string; nextLabel: string }) {
  const [i, setI] = useState(0);
  const [paused, setPaused] = useState(false);
  const n = slides.length;
  const go = (d: number) => setI((x) => (x + d + n) % n);
  useEffect(() => {
    if (paused || reducedMotion() || n < 2) return;
    const id = window.setTimeout(() => setI((x) => (x + 1) % n), 7000);
    return () => window.clearTimeout(id);
  }, [i, paused, n]);

  return (
    <div
      className="relative isolate -mt-16 flex min-h-svh items-center overflow-hidden lg:-mt-20 lg:h-dvh"
      onPointerEnter={() => setPaused(true)}
      onPointerLeave={() => setPaused(false)}
      aria-roledescription="carousel"
    >
      {slides.map((s, k) => (
        <img
          key={s.src}
          src={s.src}
          alt=""
          aria-hidden="true"
          decoding={k === 0 ? 'sync' : undefined}
          className={cx('absolute inset-0 -z-10 size-full object-cover grayscale transition-opacity transition-slow', k === i ? 'opacity-100' : 'opacity-0')}
        />
      ))}
      <div aria-hidden="true" className="absolute inset-0 -z-10 bg-linear-to-r from-bg/90 via-bg/70 to-bg/60 md:via-bg/50 md:to-bg/20" />
      <div aria-hidden="true" className="absolute inset-x-0 bottom-0 -z-10 h-1/3 bg-linear-to-t from-bg to-transparent" />

      {/* The words keep clear of the side arrows: below them on phones, between them from tablets up. */}
      <div className="mx-auto flex min-h-160 w-full max-w-7xl flex-col justify-end self-end px-5 pt-24 pb-20 md:min-h-0 md:self-center md:px-28 md:pb-24 2xl:px-8">
        {slides.map((s, k) => (
          <div key={s.src} aria-hidden={k !== i} className={k === i ? 'flex flex-col gap-6' : 'hidden'}>
            <h1 className="ch-page-in max-w-3xl font-display ch-head text-4xl leading-none sm:text-5xl tracking-tight md:text-7xl lg:text-8xl">{s.title}</h1>
            <p className="ch-page-in max-w-xl text-lg text-fg-muted">{s.lead}</p>
          </div>
        ))}
      </div>

      {n > 1 ? (
        <>
          <SlideArrow label={prevLabel} back onClick={() => go(-1)} />
          <div role="tablist" aria-label={pagerLabel} className="absolute bottom-6 left-1/2 flex -translate-x-1/2 gap-5">
            {slides.map((s, k) => (
              <button
                key={s.src}
                type="button"
                role="tab"
                aria-selected={k === i}
                aria-label={s.title}
                onClick={() => setI(k)}
                className={cx('relative py-2 font-display text-xs tabular-nums outline-focus focus-visible:outline-2', k === i ? 'text-fg' : 'text-fg-subtle hover:text-fg')}
              >
                0{k + 1}
                {k === i ? <span key={`${i}-${paused ? 'p' : 'r'}`} aria-hidden="true" className={cx('absolute inset-x-0 bottom-0 h-0.5 bg-accent', paused ? '' : 'ch-progress')} /> : null}
              </button>
            ))}
          </div>
          <SlideArrow label={nextLabel} onClick={() => go(1)} />
        </>
      ) : null}
    </div>
  );
}

/** A full-width still photo band, dimmed so the words on it read in every theme. */
export function PhotoBand({ src, children, labelledBy }: { src: string; children: ReactNode; labelledBy?: string }) {
  return (
    <section aria-labelledby={labelledBy} className="on-dark relative isolate overflow-hidden bg-stage">
      <img src={src} alt="" aria-hidden="true" loading="lazy" className="absolute inset-0 -z-10 size-full object-cover grayscale" />
      <div aria-hidden="true" className="absolute inset-0 -z-10 bg-scrim" />
      {children}
    </section>
  );
}

/** A plain section heading in the light display face with a hairline under it (Rawtracks "Latest Releases"). */
export function RuleTitle({ id, children, action }: { id?: string; children: ReactNode; action?: ReactNode }) {
  return (
    <Reveal className="mb-10 flex items-end justify-between gap-6 border-b border-border pb-6">
      <h2 id={id} className="font-display ch-head text-4xl md:text-6xl">
        {children}
      </h2>
      {action}
    </Reveal>
  );
}
