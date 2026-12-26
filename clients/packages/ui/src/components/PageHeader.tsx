import { useEffect, useLayoutEffect, useRef, useState, type ReactNode, type Ref } from 'react';
import { cx } from '../cx';
import { HeaderGlass } from './HeaderGlass';
import { Icon } from './Icon';

export interface PageHeaderProps {
  title: string;
  subtitle?: string;
  /** A short accent line above the title, for example the brand or section. */
  eyebrow?: string;
  /** Shows a back button in the bar when provided. */
  onBack?: () => void;
  backLabel?: string;
  /** Buttons on the right of the bar (icon buttons, a status pill). */
  actions?: ReactNode;
  /** The page's tabs (a SegmentedControl): they stay below the title. A new title (they change it) shows the list from its start. */
  tabs?: ReactNode;
  /** Replaces the large title with the page's own top block (it should show the title, marked `data-page-title` when it stands lower down); the bar still takes over on scroll. */
  hero?: ReactNode;
  /** The title and its buttons are the page's first line and scroll away with it (Home, the Desk; user decision 2026-12-25). */
  scrolls?: boolean;
  /** false: no navigation bar at all (a guest's public profile); the page starts below the status bar. */
  bar?: boolean;
}

/** Over how much scrolling a title or the tabs shrink where they stand (px). */
const WAY = 56;
/** The bar's row, and the size of a title that has landed in it (px): beside Back, or on the left on one of the tab bar's pages. */
const ROW = 64;
const LANDED = { back: 18, root: 22 };

const calm = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

/**
 * The top of every page. The title gets smaller as the page scrolls and grows
 * back at the top, and so do the page's tabs, which stay below it (user
 * decisions 2026-12-24).
 *
 * On phones a page without Back (one of the tab bar's) has its large title in
 * the bar itself, on one line with its buttons: it shrinks there. Everywhere
 * else the large title stands below the bar, moves up with the page and lands
 * in the bar, small; one too long for that goes under the bar, and a small one
 * takes over.
 *
 * The bar, the title and the tabs each stay on their own (the box around them
 * is `contents`, so the page is what holds them). Two numbers follow the
 * scroll, from 0 to 1: `--ch-p` for the title, `--ch-q` for the tabs; the sizes
 * are in styles.css. What they lose in height they give back as a margin, so
 * the page never jumps.
 */
export function PageHeader({ scrolls, ...props }: PageHeaderProps) {
  return scrolls ? <FirstLine {...props} /> : <StayingHeader {...props} />;
}

/** A page of the tab bar without a bar: only the clock of an installed app keeps its glass. */
function FirstLine({ title, subtitle, eyebrow, actions }: PageHeaderProps) {
  const [covers, setCovers] = useState(false);
  useEffect(() => {
    const follow = () => setCovers(window.scrollY > 4);
    follow();
    window.addEventListener('scroll', follow, { passive: true });
    return () => window.removeEventListener('scroll', follow);
  }, []);
  return (
    <>
      <ClockGlass shown={covers} />
      <header className="pt-safe">
        {/* Beside the menu every page begins 48px from the top (user decision 2026-12-25). */}
        <div aria-hidden="true" className="h-12 max-md:hidden" />
        {eyebrow ? <p className="ch-caps px-8 pb-2 text-xs text-accent max-md:hidden">{eyebrow}</p> : null}
        <div className="flex min-h-16 items-center gap-3 px-3 md:min-h-0 md:px-8">
          <LineTitle>{title}</LineTitle>
          <h1 className="min-w-0 flex-1 font-display ch-head leading-tight tracking-tight text-fg max-md:sr-only md:text-5xl">{title}</h1>
          {actions ? <div className="flex min-w-max items-center gap-2">{actions}</div> : null}
        </div>
        {subtitle ? <p className="px-5 text-base text-fg-muted max-md:pb-2 md:px-8 md:pt-2">{subtitle}</p> : null}
        <div aria-hidden="true" className="h-3 md:h-5" />
      </header>
    </>
  );
}

/** Behind the clock of an installed app, on a page without a bar. Nothing where there is no clock over the page. */
export function ClockGlass({ shown, ref }: { shown?: boolean; ref?: Ref<HTMLDivElement> }) {
  return (
    <div aria-hidden="true" className="bar-bleed pointer-events-none sticky top-0 z-20 h-0">
      <div ref={ref} className="ch-clock-glass relative pt-safe">
        <HeaderGlass shown={shown} />
      </div>
    </div>
  );
}

function StayingHeader({ title, subtitle, eyebrow, onBack, backLabel, actions, tabs, hero, bar = true }: PageHeaderProps) {
  const start = useRef<HTMLDivElement>(null);
  const top = useRef<HTMLDivElement>(null);
  const navigation = useRef<HTMLDivElement>(null);
  const above = useRef<HTMLDivElement>(null);
  const heading = useRef<HTMLHeadingElement>(null);
  const word = useRef<HTMLSpanElement>(null);
  const place = useRef<HTMLParagraphElement>(null);
  const leading = useRef<HTMLDivElement>(null);
  const buttons = useRef<HTMLDivElement>(null);
  /** Where the block below the bar ends: the tabs, or the page's own content. */
  const below = useRef<HTMLDivElement>(null);
  const sentinel = useRef<HTMLDivElement>(null);
  /** The page has started to pass under the bar: it blurs there. */
  const [covers, setCovers] = useState(false);
  /** The large title has gone under it: the small one takes over. */
  const [scrolled, setScrolled] = useState(false);
  /** The large title fits into the bar, so it goes there itself. */
  const [lands, setLands] = useState(false);
  const root = !onBack && !hero;
  const hasHero = !!hero;
  const hasTabs = !!tabs;

  useLayoutEffect(() => {
    const el = top.current;
    const nav = navigation.current;
    const begin = start.current;
    if (!bar || !el || !nav || !begin) return;
    /** How far the page scrolls until the title has landed; 0: it shrinks where it stands. */
    let landing = 0;
    /** ... until the tabs have reached the bar, and until a title that does not land has gone under it. */
    let reach = 0;
    let gone = 0;
    let frame = 0;
    const still = calm();
    const part = (moved: number, way: number) => (still ? (moved > way / 2 ? 1 : 0) : Math.min(1, Math.max(0, moved / way)));

    const follow = () => {
      frame = 0;
      const moved = Math.max(0, -begin.getBoundingClientRect().top);
      el.style.setProperty('--ch-p', part(moved, landing || WAY).toFixed(3));
      el.style.setProperty('--ch-q', part(moved - reach, WAY).toFixed(3));
      el.style.setProperty('--ch-stuck', moved > 0 && moved >= reach - 16 ? '1' : '0');
      setCovers(moved > 4);
      // A hero's own title (`data-page-title`): the small one takes over once it is under the bar.
      const name = sentinel.current?.parentElement?.querySelector('[data-page-title]') ?? sentinel.current;
      setScrolled(name ? name.getBoundingClientRect().bottom < nav.getBoundingClientRect().bottom - 8 : moved > gone);
    };

    const measure = () => {
      const from = begin.getBoundingClientRect().top + ROW + (nav.firstElementChild ? nav.getBoundingClientRect().height - nav.lastElementChild!.getBoundingClientRect().height : 0);
      reach = below.current ? below.current.getBoundingClientRect().top - from : 0;
      landing = 0;
      gone = reach;
      let fits = false;
      const h1 = heading.current;
      const text = word.current;
      const slot = place.current;
      // A phone's page without Back has no large title below the bar.
      if (h1 && text && slot && above.current && h1.offsetWidth > 1) {
        const style = getComputedStyle(h1);
        const lead = above.current.getBoundingClientRect().top - from;
        const scale = (root ? LANDED.root : LANDED.back) / parseFloat(style.fontSize);
        const left = h1.getBoundingClientRect().left + parseFloat(style.paddingLeft);
        const small = text.offsetWidth * scale;
        // Between Back and the first of the buttons.
        const there = slot.getBoundingClientRect();
        const first = [...(buttons.current?.children ?? [])].find((el) => el.getClientRects().length);
        const after = (first ?? nav).getBoundingClientRect()[first ? 'left' : 'right'];
        const before = root ? left : (leading.current?.firstElementChild?.getBoundingClientRect().right ?? left) + 8;
        const middle = Math.max(before, Math.min(there.left + (there.width - small) / 2, after - 8 - small));
        gone = lead + h1.offsetHeight;
        fits = h1.offsetHeight < parseFloat(style.lineHeight) * 1.5 && small <= after - 8 - before;
        if (fits) landing = lead + ROW / 2 + h1.offsetHeight / 2;
        el.style.setProperty('--ch-scale', scale.toFixed(4));
        // Beside Back: in the middle, where the small title would stand.
        el.style.setProperty('--ch-shift', `${root ? 0 : middle - left}px`);
      }
      setLands(fits);
      follow();
    };

    measure();
    const onScroll = () => {
      if (!frame) frame = requestAnimationFrame(follow);
    };
    // The page may scroll in a box of its own: caught on the way down.
    document.addEventListener('scroll', onScroll, { passive: true, capture: true });
    // Widths only: heights change with the scroll itself.
    let width = 0;
    const sizes = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(() => {
      const now = nav.offsetWidth * 1e4 + (word.current?.offsetWidth ?? 0) + (buttons.current?.offsetWidth ?? 0) / 1e4;
      if (now !== width) {
        width = now;
        measure();
      }
    });
    for (const part of [nav, word.current, buttons.current]) if (part) sizes?.observe(part);
    void document.fonts?.ready.then(measure);
    return () => {
      cancelAnimationFrame(frame);
      document.removeEventListener('scroll', onScroll, { capture: true });
      sizes?.disconnect();
    };
  }, [bar, root, hasHero, hasTabs, title, subtitle, eyebrow]);

  // Another tab shows its list from the start: on phones with the title grown back, elsewhere with it still in the bar.
  const shown = useRef(title);
  useLayoutEffect(() => {
    if (shown.current === title) return;
    shown.current = title;
    const begin = start.current?.getBoundingClientRect().top ?? 0;
    const wanted = window.matchMedia('(min-width: 48rem)').matches ? (heading.current?.offsetHeight ?? 0) : 0;
    if (hasTabs && -begin > wanted) window.scrollBy(0, begin + wanted);
  }, [title, hasTabs]);

  if (!bar) {
    return (
      <>
        <div aria-hidden="true" className="pt-safe pb-6 md:pb-8" />
        {hero ? <header className="relative">{hero}</header> : <TitleBlock title={title} eyebrow={eyebrow} subtitle={subtitle} />}
      </>
    );
  }

  return (
    <>
      <div ref={start} aria-hidden="true" />
      <div ref={top} className={cx('ch-top contents', root && 'ch-top-root', hasTabs && 'ch-top-with-tabs')}>
        <div ref={navigation} className="ch-top-bar bar-bleed sticky top-0 z-20 pt-safe">
          <HeaderGlass shown={covers} />
          {/* Both sides are at least as wide as their buttons; the title is centred while there is room and never goes under them. */}
          <div className="ch-top-row flex items-center gap-3 px-3 md:px-6">
            {root ? <LineTitle>{title}</LineTitle> : null}
            <div ref={leading} className={cx('flex min-w-max flex-1 items-center', root && 'max-md:hidden')}>
              {onBack ? (
                <button
                  type="button"
                  onClick={onBack}
                  aria-label={backLabel}
                  className="tap relative flex h-12 items-center gap-1.5 rounded-pill pl-1.5 pr-4 text-accent outline-focus active:opacity-60 focus-visible:outline-2"
                >
                  <Icon name="back" size="lg" />
                  {/* Phones: the arrow alone once the title is beside it. */}
                  <span aria-hidden="true" className="ch-top-back font-display text-lg">
                    {backLabel}
                  </span>
                </button>
              ) : null}
            </div>
            <p
              ref={place}
              aria-hidden="true"
              className={cx(
                'pointer-events-none min-w-0 truncate text-center font-display ch-head text-lg tracking-tight text-fg transition-opacity transition-base',
                scrolled && !lands ? 'opacity-100' : 'opacity-0',
                root && 'max-md:hidden',
              )}
            >
              {title}
            </p>
            <div ref={buttons} className={cx('ch-top-buttons flex min-w-max items-center justify-end gap-2', root ? 'md:flex-1' : 'flex-1')}>
              {actions}
            </div>
          </div>
        </div>
        {hero ? null : (
          <>
            {/* 48px from the top here too, up into the bar's empty left side; Back has that row to itself. */}
            <div aria-hidden="true" className={root ? 'max-md:hidden md:-mt-4' : 'h-1'} />
            {eyebrow ? <p className={cx('ch-caps px-5 pb-2 text-xs text-accent md:px-8', root && 'max-md:hidden')}>{eyebrow}</p> : null}
            <div ref={above} aria-hidden="true" />
            <h1
              ref={heading}
              className={cx(
                'px-5 font-display text-4xl ch-head leading-tight tracking-tight text-fg md:px-8 md:text-5xl',
                lands ? 'ch-top-lands' : cx('transition-opacity transition-base', scrolled && 'opacity-0'),
                root && 'max-md:sr-only',
              )}
            >
              <span ref={word} className="ch-top-word">
                {title}
              </span>
            </h1>
            {subtitle ? <p className={cx('px-5 text-base text-fg-muted md:px-8', root ? 'max-md:pb-2 md:pt-2' : 'pt-2')}>{subtitle}</p> : null}
            <div aria-hidden="true" className={root ? 'h-3 md:h-5' : 'h-5'} />
          </>
        )}
        <div ref={below} aria-hidden="true" />
        {tabs ? <div className="ch-top-tabs px-5 md:px-8">{tabs}</div> : null}
      </div>
      {hero ? (
        // On phones it begins higher when the bar is empty; beside the menu 48px from the top, like every page.
        <header className={cx('relative', !onBack && 'md:-mt-4', !onBack && !actions && 'max-md:-mt-7')}>
          {/* At the foot of the name, not the hero's bottom: the small title takes over after a short scroll however tall the hero is. */}
          <div ref={sentinel} aria-hidden="true" className="absolute top-12" />
          {hero}
        </header>
      ) : null}
    </>
  );
}

/** A page without a bar: its title scrolls away like the rest. */
function TitleBlock({ title, eyebrow, subtitle }: Pick<PageHeaderProps, 'title' | 'eyebrow' | 'subtitle'>) {
  return (
    <header className="px-5 pb-5 md:px-8">
      {eyebrow ? <p className="ch-caps mb-2 text-xs text-accent">{eyebrow}</p> : null}
      <h1 className="font-display text-4xl ch-head leading-tight tracking-tight text-fg md:text-5xl">{title}</h1>
      {subtitle ? <p className="mt-2 text-base text-fg-muted">{subtitle}</p> : null}
    </header>
  );
}

/** The large title inside a phone's bar: one line, which gets smaller rather than being cut off. */
function LineTitle({ children }: { children: string }) {
  const line = useRef<HTMLSpanElement>(null);

  useLayoutEffect(() => {
    const el = line.current;
    if (!el) return;
    const fit = () => {
      el.style.fontSize = '';
      if (el.scrollWidth > el.clientWidth) el.style.fontSize = `${Math.max(0.6, el.clientWidth / el.scrollWidth)}em`;
    };
    fit();
    // The heading face arrives a moment after the first paint.
    void document.fonts?.ready.then(fit);
    if (typeof ResizeObserver === 'undefined') return;
    const watch = new ResizeObserver(fit);
    watch.observe(el.parentElement!);
    return () => watch.disconnect();
  }, [children]);

  return (
    <p aria-hidden="true" className="ch-head min-w-0 flex-1 pl-2 font-display text-4xl leading-tight tracking-tight text-fg md:hidden">
      <span ref={line} className="ch-top-line block truncate">
        {children}
      </span>
    </p>
  );
}

/** A round icon button for the navigation bar. `accent`: the page's own button, its icon in the accent. */
export function BarButton({ icon, label, onClick, badge, accent }: { icon: Parameters<typeof Icon>[0]['name']; label: string; onClick: () => void; badge?: boolean; accent?: boolean }) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-label={label}
      className={cx(
        'tap relative flex size-12 items-center justify-center rounded-round bg-surface ring-1 ring-border outline-focus active:scale-95 focus-visible:outline-2',
        accent ? 'text-accent' : 'text-fg',
      )}
    >
      <Icon name={icon} size="lg" />
      {badge ? <span aria-hidden="true" className="absolute right-2 top-2 size-2.5 rounded-round bg-accent ring-2 ring-bg" /> : null}
    </button>
  );
}
