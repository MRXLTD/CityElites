import { Icon, cx } from '@collabhub/ui';
import { Fragment, useEffect, useRef, useState, type ElementType, type ReactNode } from 'react';

/** Greyscale photography for the public pages (Unsplash, fetched greyscale), served from the site's public folder. */
export const photo = (name: string) => `/gfx/images/site/${name}.webp`;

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

/** The Rawtracks round arrow button: a dark disc with the accent arrow, which leans forward on hover. */
export function RoundArrow({ label, onClick, size = 'md', className }: { label: string; onClick: () => void; size?: 'md' | 'lg'; className?: string }) {
  return (
    <button
      type="button"
      aria-label={label}
      onClick={onClick}
      className={cx(
        'group tap flex shrink-0 items-center justify-center rounded-round bg-surface-raised text-accent outline-focus transition-transform transition-base hover:scale-105 focus-visible:outline-2',
        size === 'lg' ? 'size-32 md:size-40' : 'size-20 md:size-24',
        className,
      )}
    >
      <Icon name="arrowUpRight" size="lg" className="transition-transform transition-base group-hover:translate-x-1 group-hover:-translate-y-1" />
    </button>
  );
}

/** The big round "Send" disc of the Rawtracks contact form. */
export function RoundSubmit({ label, disabled }: { label: string; disabled?: boolean }) {
  return (
    <button
      type="submit"
      disabled={disabled}
      className="group tap flex size-36 shrink-0 items-center justify-center gap-2 rounded-round bg-surface-raised ch-caps text-xs text-fg outline-focus transition-transform transition-base hover:scale-105 focus-visible:outline-2 disabled:opacity-50 md:size-44"
    >
      {label}
      <Icon name="arrowUpRight" size="sm" className="text-accent transition-transform transition-base group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
    </button>
  );
}

/** A small caps label set vertically at the left edge of a section (desktop only). */
export function SideLabel({ children }: { children: ReactNode }) {
  return (
    <span aria-hidden="true" className="ch-vertical ch-caps absolute top-0 left-3 hidden text-2xs text-fg-subtle xl:block">
      {children}
    </span>
  );
}

/** A full-bleed greyscale photo opening a page: the image settles from a slight zoom, the title sits low on the left. */
export function PhotoHero({ src, eyebrow, title, lead, children }: { src: string; eyebrow?: string; title: string; lead?: string; children?: ReactNode }) {
  return (
    <div className="relative isolate -mt-16 flex min-h-svh items-end overflow-hidden lg:-mt-20 lg:min-h-0 lg:h-dvh">
      <img src={src} alt="" aria-hidden="true" className="ch-kenburns absolute inset-0 -z-10 size-full object-cover grayscale" />
      <div aria-hidden="true" className="absolute inset-0 -z-10 bg-linear-to-t from-bg via-bg/40 to-bg/50" />
      <section className="mx-auto flex w-full max-w-7xl flex-col items-start gap-6 px-5 pt-32 pb-16 md:px-8 lg:pb-24">
        {eyebrow ? (
          <Reveal as="span" className="flex items-center gap-3 ch-caps text-xs text-accent">
            <span aria-hidden="true" className="h-px w-10 bg-accent" />
            {eyebrow}
          </Reveal>
        ) : null}
        <Reveal as="h1" delay={1} className="max-w-5xl font-display ch-head text-6xl leading-none tracking-tight md:text-8xl lg:text-9xl">
          {title}
        </Reveal>
        {lead ? (
          <Reveal as="p" delay={2} className="max-w-2xl text-lg text-fg-muted">
            {lead}
          </Reveal>
        ) : null}
        {children}
      </section>
    </div>
  );
}

export interface Slide {
  src: string;
  title: string;
  lead: string;
}

/**
 * The Rawtracks hero slider: full-bleed greyscale slides that cross-fade on
 * their own (7s, paused while hovered or with reduced motion), arrows at the
 * sides, a 01 02 03 pager with a running bar, and an accent tile in the corner.
 */
export function HeroSlider({ slides, tile, prevLabel, nextLabel, pagerLabel }: { slides: readonly Slide[]; tile?: { text: string; onClick: () => void }; prevLabel: string; nextLabel: string; pagerLabel: string }) {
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
          className={cx('absolute inset-0 -z-10 size-full object-cover grayscale transition-opacity transition-slow', k === i ? 'ch-kenburns opacity-100' : 'opacity-0')}
        />
      ))}
      <div aria-hidden="true" className="absolute inset-0 -z-10 bg-linear-to-r from-bg/90 via-bg/50 to-bg/20" />
      <div aria-hidden="true" className="absolute inset-x-0 bottom-0 -z-10 h-1/3 bg-linear-to-t from-bg to-transparent" />

      <div className="mx-auto w-full max-w-7xl px-5 pt-24 pb-48 md:px-24 lg:pb-24">
        {slides.map((s, k) => (
          <div key={s.src} aria-hidden={k !== i} className={k === i ? 'flex flex-col gap-6' : 'hidden'}>
            <h1 className="ch-page-in max-w-3xl font-display ch-head text-5xl leading-none tracking-tight md:text-7xl lg:text-8xl">{s.title}</h1>
            <p className="ch-page-in max-w-xl text-lg text-fg-muted">{s.lead}</p>
          </div>
        ))}
      </div>

      {n > 1 ? (
        <>
          <button type="button" aria-label={prevLabel} onClick={() => go(-1)} className="tap absolute top-1/2 left-4 hidden -translate-y-1/2 p-3 text-accent outline-focus focus-visible:outline-2 md:block">
            <Icon name="back" size="lg" />
          </button>
          <button type="button" aria-label={nextLabel} onClick={() => go(1)} className="tap absolute top-1/2 right-4 hidden -translate-y-1/2 p-3 text-accent outline-focus focus-visible:outline-2 md:block">
            <Icon name="chevron" size="lg" />
          </button>
          <div role="tablist" aria-label={pagerLabel} className="absolute bottom-8 left-1/2 flex -translate-x-1/2 gap-5">
            {slides.map((s, k) => (
              <button
                key={s.src}
                type="button"
                role="tab"
                aria-selected={k === i}
                aria-label={s.title}
                onClick={() => setI(k)}
                className={cx('relative pb-2 font-display text-xs tabular-nums outline-focus focus-visible:outline-2', k === i ? 'text-fg' : 'text-fg-subtle hover:text-fg')}
              >
                0{k + 1}
                {k === i ? <span key={`${i}-${paused ? 'p' : 'r'}`} aria-hidden="true" className={cx('absolute inset-x-0 bottom-0 h-0.5 bg-accent', paused ? '' : 'ch-progress')} /> : null}
              </button>
            ))}
          </div>
        </>
      ) : null}

      {tile ? (
        <button
          type="button"
          onClick={tile.onClick}
          className="on-action group absolute bottom-20 left-5 flex size-40 flex-col justify-between bg-action p-5 text-left outline-focus transition-transform transition-base hover:-translate-y-1 focus-visible:outline-2 md:left-8 md:size-56 md:p-8 lg:bottom-10"
        >
          <Icon name="arrowUpRight" size="lg" className="self-end transition-transform transition-base group-hover:translate-x-1 group-hover:-translate-y-1" />
          <span className="font-display text-base leading-tight font-semibold md:text-lg">{tile.text}</span>
        </button>
      ) : null}
    </div>
  );
}

/**
 * Giant uppercase lines (the Rawtracks manifesto). Words in [brackets] get the
 * accent underline, which draws in when the block scrolls into view.
 */
export function Manifesto({ text, className }: { text: string; className?: string }) {
  const parts = text.split(/(\[[^\]]+\])/g).filter(Boolean);
  return (
    <Reveal as="p" className={cx('max-w-6xl font-display ch-head text-4xl leading-none tracking-tight uppercase sm:text-5xl md:text-7xl lg:text-8xl', className)}>
      {parts.map((p, k) =>
        p.startsWith('[') ? (
          <span key={k} className="ch-ink">
            {p.slice(1, -1)}
          </span>
        ) : (
          <Fragment key={k}>{p}</Fragment>
        ),
      )}
    </Reveal>
  );
}

/**
 * Photos drifting sideways in a staggered row (portraits and venues at
 * different heights, cut off at both edges). Hover pauses it.
 */
export function DriftGallery({ photos, label }: { photos: readonly string[]; label: string }) {
  const tall = ['h-72 md:h-112', 'mt-16 h-56 md:mt-28 md:h-96', 'h-64 md:h-128', 'mt-24 h-60 md:mt-40 md:h-88'];
  const wide = ['w-52 md:w-80', 'w-72 md:w-112', 'w-56 md:w-96', 'w-64 md:w-104'];
  const run = (copy: number) =>
    photos.map((src, k) => (
      <img
        key={`${copy}-${src}`}
        src={src}
        alt=""
        aria-hidden="true"
        loading="lazy"
        className={cx('shrink-0 object-cover grayscale transition-all transition-base hover:brightness-125', tall[k % tall.length], wide[k % wide.length])}
      />
    ));
  return (
    <section aria-label={label} className="overflow-hidden py-10">
      <div className="ch-drift items-start gap-6 md:gap-10">
        {run(0)}
        {run(1)}
      </div>
    </section>
  );
}

/** A strip of square greyscale tiles drifting the other way (the Rawtracks Instagram strip). */
export function PhotoStrip({ photos, label }: { photos: readonly string[]; label: string }) {
  const run = (copy: number) =>
    photos.map((src) => <img key={`${copy}-${src}`} src={src} alt="" aria-hidden="true" loading="lazy" className="size-32 shrink-0 object-cover grayscale md:size-44" />);
  return (
    <section aria-label={label} className="overflow-hidden py-5">
      <div className="ch-drift gap-4 md:gap-5" data-reverse="" data-speed="fast">
        {run(0)}
        {run(1)}
      </div>
    </section>
  );
}

/** A full-width photo band moving against the scroll, with an accent tile on it. */
export function ParallaxBand({ src, tile, children, side = 'right' }: { src: string; tile?: { text: string; onClick?: () => void }; children?: ReactNode; side?: 'left' | 'right' }) {
  const Tile = tile?.onClick ? 'button' : 'div';
  return (
    <section className="relative isolate h-96 overflow-hidden md:h-144">
      <img src={src} alt="" aria-hidden="true" loading="lazy" className="ch-parallax absolute inset-0 -z-10 size-full object-cover grayscale" />
      <div aria-hidden="true" className="absolute inset-0 -z-10 bg-bg/30" />
      {children}
      {tile ? (
        <Tile
          {...(tile.onClick ? { type: 'button' as const, onClick: tile.onClick } : {})}
          className={cx(
            'on-action group absolute bottom-8 flex size-44 flex-col justify-between bg-action p-6 text-left outline-focus focus-visible:outline-2 md:bottom-12 md:size-60 md:p-8',
            side === 'right' ? 'right-5 md:right-10' : 'left-5 md:left-10',
          )}
        >
          <Icon name="arrowUpRight" size="lg" className="self-end transition-transform transition-base group-hover:translate-x-1 group-hover:-translate-y-1" />
          <span className="font-display text-base leading-tight font-semibold md:text-xl">{tile.text}</span>
        </Tile>
      ) : null}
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
