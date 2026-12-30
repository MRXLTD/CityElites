import { useEffect, useLayoutEffect, useRef, useState, type ReactNode, type Ref } from 'react';
import { cx } from '../cx';
import { HeaderGlass } from './HeaderGlass';
import { Icon } from './Icon';
import { Skeleton } from './Skeleton';
import { RedCount } from './RedCount';

export interface PageHeaderProps {
  /** The title is not known yet: a grey line stands in its place, `title` is for screen readers. */
  loading?: boolean;
  title: string;
  subtitle?: string;
  /** A short accent line above the title, for example the brand or section. */
  eyebrow?: ReactNode;
  /** Shows a back button in the bar when provided. */
  onBack?: () => void;
  backLabel?: string;
  /** Buttons on the right of the bar (icon buttons, a status pill). */
  actions?: ReactNode;
  /** The page's tabs (a SegmentedControl): they stay below the title. A new title (they change it) shows the list from its start. */
  tabs?: ReactNode;
  /** Replaces the large title with the page's own top block (it should show the title, marked `data-page-title` when it stands lower down); the bar still takes over on scroll. An empty one when the title stands on the page's photo. */
  hero?: ReactNode;
  /** The title and its buttons are the page's first line and scroll away with it (Home, the Desk; user decision 2026-12-25). */
  scrolls?: boolean;
  /** false: no navigation bar at all (a guest's public profile); the page starts below the status bar. */
  bar?: boolean;
}

/** Over how much scrolling a phone's title and the tabs shrink where they stand (px). */
const WAY = 56;

const calm = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

/**
 * The top of every page (user decision 2026-12-30). There are two kinds.
 *
 * A page of the menu has no Back. On phones its large title is in the bar
 * itself, on one line with its buttons, and gets smaller as the page scrolls;
 * from tablets up it is the page's first line and scrolls away, and only the
 * tabs stay, on a thin strip. Without tabs nothing stays.
 *
 * A page opened from another one has Back above its title, always in the same
 * place. Scrolled, Back stays and a small title fades in beside it (on phones
 * in the middle of the bar). No title ever slides from one place to another.
 *
 * The bar and the tabs each stay on their own (the box around them is
 * `contents`, so the page is what holds them). One number follows the scroll,
 * from 0 to 1: `--ch-p`; the sizes are in styles.css. What they lose in height
 * they give back as a margin, so the page never jumps.
 */
export function PageHeader({ scrolls, ...props }: PageHeaderProps) {
  return scrolls ? <FirstLine {...props} /> : <StayingHeader {...props} />;
}

/** The title as the page's first line, 48px from the top beside the menu like on every page (user decision 2026-12-25). */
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

function StayingHeader({ title, subtitle, eyebrow, onBack, backLabel, actions, tabs, hero, bar = true, loading }: PageHeaderProps) {
  const start = useRef<HTMLDivElement>(null);
  const top = useRef<HTMLDivElement>(null);
  const navigation = useRef<HTMLDivElement>(null);
  /** Where the tabs stand before they stay. */
  const below = useRef<HTMLDivElement>(null);
  const strip = useRef<HTMLDivElement>(null);
  /** The page's own title: once it is under the bar, the small one takes over. */
  const name = useRef<HTMLElement>(null);
  /** The page has started to pass under the bar, or under the tabs: it blurs there. */
  const [covers, setCovers] = useState(false);
  const [stuck, setStuck] = useState(false);
  const [scrolled, setScrolled] = useState(false);
  const root = !onBack && !hero;
  const hasTabs = !!tabs;

  useLayoutEffect(() => {
    const el = top.current;
    const nav = navigation.current;
    const begin = start.current;
    if (!bar || !el || !nav || !begin) return;
    let frame = 0;
    const still = calm();
    const follow = () => {
      frame = 0;
      const moved = Math.max(0, -begin.getBoundingClientRect().top);
      const p = still ? (moved > WAY / 2 ? 1 : 0) : Math.min(1, moved / WAY);
      el.style.setProperty('--ch-p', p.toFixed(3));
      setCovers(moved > 4);
      const stays = !!below.current && !!strip.current && strip.current.getBoundingClientRect().top - below.current.getBoundingClientRect().top > 4;
      el.style.setProperty('--ch-stuck', stays ? '1' : '0');
      setStuck(stays);
      // Its own title may stand anywhere on the page (on the photo of a booking).
      const own = el.parentElement?.querySelector('[data-page-title]') ?? name.current;
      setScrolled(!!own && own.getBoundingClientRect().bottom < nav.getBoundingClientRect().bottom - 8);
    };
    follow();
    const onScroll = () => {
      if (!frame) frame = requestAnimationFrame(follow);
    };
    // The page may scroll in a box of its own: caught on the way down.
    document.addEventListener('scroll', onScroll, { passive: true, capture: true });
    window.addEventListener('resize', onScroll);
    return () => {
      cancelAnimationFrame(frame);
      document.removeEventListener('scroll', onScroll, { capture: true });
      window.removeEventListener('resize', onScroll);
    };
  }, [bar, root, hasTabs]);

  // Another tab shows its list from the start: on phones with the title grown back, elsewhere with the tabs still at the top.
  const shown = useRef(title);
  useLayoutEffect(() => {
    if (shown.current === title) return;
    shown.current = title;
    const from = (window.matchMedia('(min-width: 48rem)').matches ? below : start).current?.getBoundingClientRect().top ?? 0;
    if (hasTabs && from < 0) window.scrollBy(0, from);
  }, [title, hasTabs]);

  if (!bar) {
    return (
      <>
        <div aria-hidden="true" className="pt-safe pb-6 md:pb-8" />
        {hero ? <header className="relative">{hero}</header> : <TitleBlock title={title} eyebrow={eyebrow} subtitle={subtitle} />}
      </>
    );
  }

  const strips = tabs ? (
    <>
      <div ref={below} aria-hidden="true" />
      <div ref={strip} className="ch-top-tabs bar-bleed">
        <span className="max-md:hidden"><HeaderGlass shown={stuck} /></span>
        <div className="ch-top-slider px-5 md:px-8">{tabs}</div>
      </div>
    </>
  ) : null;

  if (root) {
    return (
      <>
        <div ref={start} aria-hidden="true" />
        <div ref={top} className={cx('ch-top ch-top-root contents', hasTabs && 'ch-top-with-tabs')}>
          <div ref={navigation} className="ch-top-bar bar-bleed sticky top-0 z-20 pt-safe md:static">
            <span className="md:hidden"><HeaderGlass shown={covers} /></span>
            <div aria-hidden="true" className="h-12 max-md:hidden" />
            {eyebrow ? <p className="ch-caps px-8 pb-2 text-xs text-accent max-md:hidden">{eyebrow}</p> : null}
            <div className="ch-top-row flex items-center gap-3 px-3 md:px-8">
              <LineTitle>{title}</LineTitle>
              <h1 className="min-w-0 flex-1 font-display ch-head leading-tight tracking-tight text-fg max-md:sr-only md:text-5xl">{title}</h1>
              {actions ? <div className="ch-top-buttons flex min-w-max items-center justify-end gap-2">{actions}</div> : null}
            </div>
          </div>
          {subtitle ? <p className="px-5 text-base text-fg-muted max-md:pb-2 md:px-8 md:pt-2">{subtitle}</p> : null}
          <div aria-hidden="true" className={hasTabs ? 'h-3 md:h-2' : 'h-3 md:h-5'} />
          {strips}
        </div>
      </>
    );
  }

  return (
    <>
      <div ref={start} aria-hidden="true" />
      <div ref={top} className={cx('ch-top contents', hasTabs && 'ch-top-with-tabs', hero && !covers && 'ch-top-hero')}>
        <div ref={navigation} className="ch-top-bar bar-bleed sticky top-0 z-20 pt-safe">
          <HeaderGlass shown={covers} />
          {/* On phones both sides are at least as wide as their buttons, and the title is centred while there is room; from tablets up it stands beside Back. */}
          <div className="ch-top-row flex items-center gap-3 px-3 md:px-8">
            <div className="flex min-w-max flex-1 items-center md:flex-none">
              {onBack ? (
                <button type="button" onClick={onBack} aria-label={backLabel} className="tap relative flex h-12 items-center gap-1.5 rounded-pill pl-1.5 pr-4 text-accent outline-focus active:opacity-60 focus-visible:outline-2 md:-ml-2 md:pr-1">
                  <Icon name="back" size="lg" />
                  {/* Phones: the arrow alone once the title is beside it. */}
                  <span aria-hidden="true" className="ch-top-back font-display text-lg">{backLabel}</span>
                </button>
              ) : null}
            </div>
            <span aria-hidden="true" className={cx('h-5 w-px bg-border-strong transition-opacity transition-base max-md:hidden', scrolled && onBack ? 'opacity-100' : 'opacity-0')} />
            <p aria-hidden="true" className={cx('pointer-events-none min-w-0 truncate text-center font-display ch-head text-lg tracking-tight text-fg transition-opacity transition-base md:flex-1 md:text-left', scrolled && !loading ? 'opacity-100' : 'opacity-0')}>
              {title}
            </p>
            <div className="ch-top-buttons flex min-w-max flex-1 items-center justify-end gap-2 md:flex-none">{actions}</div>
          </div>
        </div>
        {hero ? null : (
          <>
            <div aria-hidden="true" className="h-1" />
            {eyebrow ? <p className="ch-caps px-5 pb-2 text-xs text-accent md:px-8">{eyebrow}</p> : null}
            <h1 ref={name as Ref<HTMLHeadingElement>} className="px-5 font-display text-4xl ch-head leading-tight tracking-tight text-fg md:px-8 md:text-5xl">
              {loading ? (
                <>
                  <span className="sr-only">{title}</span>
                  <Skeleton className="my-1 h-9 w-3/5 max-w-lg rounded-pill md:h-13" />
                </>
              ) : title}
            </h1>
            {subtitle ? <p className="px-5 pt-2 text-base text-fg-muted md:px-8">{subtitle}</p> : null}
            <div aria-hidden="true" className="h-5" />
          </>
        )}
        {strips}
      </div>
      {hero ? (
        // On phones it begins higher when the bar is empty; beside the menu its photo begins on the buttons' line, on tablets below them.
        <header className={cx('relative', !onBack && 'md:-mt-4 xl:-mt-14', !onBack && !actions && 'max-md:-mt-7')}>
          {/* At the foot of the name, not the hero's bottom: the small title takes over after a short scroll however tall the hero is. */}
          <div ref={name as Ref<HTMLDivElement>} aria-hidden="true" className="absolute top-12" />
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
export function BarButton({ icon, label, onClick, badge, count = 0, accent }: { icon: Parameters<typeof Icon>[0]['name']; label: string; onClick: () => void; badge?: boolean; /** In red, how many are new; the label says it too. */ count?: number; accent?: boolean }) {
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
      {badge ? <span aria-hidden="true" className="absolute right-2 top-2 size-2.5 rounded-round bg-action ring-2 ring-bg" /> : null}
      {count > 0 ? <RedCount count={count} className="absolute -right-1 -top-1" /> : null}
    </button>
  );
}
