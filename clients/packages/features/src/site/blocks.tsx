import { Icon, Pill, cx } from '@collabhub/ui';
import { useEffect, useRef, useState, type ElementType, type ReactNode } from 'react';

/** Greyscale photography for the public pages (Unsplash, fetched greyscale), served from the site's public folder. */
export const photo = (name: string) => `/gfx/images/site/${name}.webp`;

/** The photo each page opens on, fetched ahead so a page change dissolves into it. */
export const OPENING_PHOTOS = {
  home: '/gfx/images/landing/hero-home.avif',
  how: photo('hero-dining'),
  download: photo('hero-download'),
  about: photo('hero-bar'),
} as const;

const reducedMotion = () => typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

/** Sets data-in on the element the first time it scrolls into view. */
function useInView<T extends HTMLElement>(atOnce = false) {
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
      { rootMargin: atOnce ? '0px 0px 100% 0px' : '0px 0px -8% 0px', threshold: 0.12 },
    );
    io.observe(el);
    return () => io.disconnect();
  }, [atOnce]);
  return ref;
}

/** A block that rises into place when it first scrolls into view (delay 0 to 4 staggers siblings). */
export function Reveal({ as: Tag = 'div', delay, atOnce, className, children }: { as?: ElementType; delay?: 0 | 1 | 2 | 3 | 4; /** Without waiting for a scroll: the buttons of an opening reach over the edge of a small screen. */ atOnce?: boolean; className?: string; children: ReactNode }) {
  const ref = useInView<HTMLElement>(atOnce);
  return (
    <Tag ref={ref} data-delay={delay || undefined} className={cx('ch-reveal', className)}>
      {children}
    </Tag>
  );
}

/**
 * The size every inner page opens at (Home alone fills the screen): low enough
 * that what follows shows, the words at its foot and at the same place on every
 * page, so nothing jumps from one page to the next (user decision 2026-12-24).
 */
const HERO = {
  box: 'relative isolate -mt-16 flex min-h-104 items-end overflow-hidden lg:-mt-20 lg:min-h-120',
  words: 'mx-auto flex w-full max-w-7xl flex-col items-start gap-5 px-5 pt-32 pb-10 md:px-8 lg:pb-14',
  title: 'text-balance font-display ch-head text-5xl leading-none tracking-tight md:max-w-2xl md:text-7xl lg:max-w-5xl',
  lead: 'max-w-xl text-lg text-fg-muted',
} as const;

/** The photos behind a hero's words: from tablets up they keep to the right and fade out behind the words. */
function HeroPhoto({ children }: { children: ReactNode }) {
  return (
    <div aria-hidden="true" className="ch-hero-photo absolute inset-y-0 right-0 -z-10 w-full md:w-3/4 lg:w-2/3">
      {children}
    </div>
  );
}

/** The opening of an inner page: what it is, its title and a line or two, on a greyscale photo if it has one. */
export function PhotoHero({ src, eyebrow, title, lead }: { src?: string; eyebrow: string; title: string; lead: string }) {
  return (
    <div className={HERO.box}>
      {src ? (
        <HeroPhoto>
          <img src={src} alt="" decoding="sync" className="size-full object-cover object-right-top grayscale" />
        </HeroPhoto>
      ) : null}
      <section className={HERO.words}>
        <Reveal>
          <Pill tone="accent">{eyebrow}</Pill>
        </Reveal>
        <Reveal as="h1" delay={1} className={HERO.title}>
          {title}
        </Reveal>
        <Reveal as="p" delay={2} className={HERO.lead}>
          {lead}
        </Reveal>
      </section>
    </div>
  );
}

/** A round previous/next button of the hero slider, on a desktop (touch screens swipe). */
function SlideArrow({ label, back, onClick }: { label: string; back?: boolean; onClick: () => void }) {
  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      className="glass tap pointer-events-auto hidden size-12 items-center justify-center rounded-round text-fg ring-1 ring-border-strong outline-focus transition-colors transition-base hover:bg-action hover:text-action-fg focus-visible:outline-2 lg:flex"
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
 * The hero with slides: they cross-fade on their own (7s, paused while hovered,
 * not with reduced motion) and follow a swipe; a 01 02 03 pager with a running
 * bar, on a desktop between round arrow buttons. Every slide takes the height
 * of the tallest, so the page under it stays put.
 */
export function HeroSlider({ eyebrow, slides, pagerLabel, prevLabel, nextLabel }: { eyebrow: string; slides: readonly Slide[]; pagerLabel: string; prevLabel: string; nextLabel: string }) {
  const [i, setI] = useState(0);
  const [paused, setPaused] = useState(false);
  const touch = useRef<{ x: number; y: number } | null>(null);
  const n = slides.length;
  const go = (d: number) => setI((x) => (x + d + n) % n);
  useEffect(() => {
    if (paused || reducedMotion() || n < 2) return;
    const id = window.setTimeout(() => setI((x) => (x + 1) % n), 7000);
    return () => window.clearTimeout(id);
  }, [i, paused, n]);

  return (
    <div
      className={cx(HERO.box, 'touch-pan-y')}
      onPointerEnter={(e) => e.pointerType === 'mouse' && setPaused(true)}
      onPointerLeave={() => setPaused(false)}
      onTouchStart={(e) => {
        const at = e.touches[0];
        touch.current = at ? { x: at.clientX, y: at.clientY } : null;
      }}
      onTouchEnd={(e) => {
        const from = touch.current;
        const to = e.changedTouches[0];
        if (!from || !to) return;
        const across = to.clientX - from.x;
        // Clearly sideways, not a scroll.
        if (Math.abs(across) > 40 && Math.abs(across) > 2 * Math.abs(to.clientY - from.y)) go(across < 0 ? 1 : -1);
      }}
      aria-roledescription="carousel"
    >
      <HeroPhoto>
        {slides.map((s, k) => (
          <img
            key={s.src}
            src={s.src}
            alt=""
            decoding={k === 0 ? 'sync' : undefined}
            className={cx('absolute inset-0 size-full object-cover grayscale transition-opacity transition-slow', k === i ? 'opacity-100' : 'opacity-0')}
          />
        ))}
      </HeroPhoto>

      <section className={HERO.words}>
        <Reveal>
          <Pill tone="accent">{eyebrow}</Pill>
        </Reveal>
        <Reveal delay={1} className="grid w-full">
          {slides.map((s, k) => (
            <div key={s.src} aria-hidden={k !== i} className={cx('col-start-1 row-start-1 flex flex-col gap-5', k === i ? 'ch-page-in' : 'invisible')}>
              <h1 className={HERO.title}>{s.title}</h1>
              <p className={HERO.lead}>{s.lead}</p>
            </div>
          ))}
        </Reveal>
      </section>

      {n > 1 ? (
        <div className="pointer-events-none absolute inset-x-0 bottom-0 mx-auto flex max-w-7xl items-center justify-end gap-5 px-5 pb-1 md:px-8 lg:pb-14">
          <SlideArrow label={prevLabel} back onClick={() => go(-1)} />
          <div role="tablist" aria-label={pagerLabel} className="pointer-events-auto flex gap-5">
            {slides.map((s, k) => (
              <button
                key={s.src}
                type="button"
                role="tab"
                aria-selected={k === i}
                aria-label={s.title}
                onClick={() => setI(k)}
                className={cx('relative py-2 font-display text-xs tabular-nums outline-focus focus-visible:outline-2', k === i ? 'text-fg' : 'text-fg-muted hover:text-fg')}
              >
                0{k + 1}
                {k === i ? <span key={`${i}-${paused ? 'p' : 'r'}`} aria-hidden="true" className={cx('absolute inset-x-0 bottom-0 h-0.5 bg-action', paused ? '' : 'ch-progress')} /> : null}
              </button>
            ))}
          </div>
          <SlideArrow label={nextLabel} onClick={() => go(1)} />
        </div>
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
