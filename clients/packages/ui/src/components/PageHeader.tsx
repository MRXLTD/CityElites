import { useEffect, useRef, useState, type ReactNode } from 'react';
import { cx } from '../cx';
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
  /** Replaces the large title with the page's own top block (it should show the title); the bar still takes over on scroll. */
  hero?: ReactNode;
  /** false: no navigation bar at all (a guest's public profile); the page starts below the status bar. */
  bar?: boolean;
}

/**
 * The iOS navigation bar: a large title that scrolls away under a blurred bar
 * and hands over to the small title between the back button and the actions.
 */
export function PageHeader({ title, subtitle, eyebrow, onBack, backLabel, actions, hero, bar = true }: PageHeaderProps) {
  const start = useRef<HTMLDivElement>(null);
  const sentinel = useRef<HTMLDivElement>(null);
  const navigation = useRef<HTMLDivElement>(null);
  /** The page has started to pass under the bar: it turns to glass. */
  const [covers, setCovers] = useState(false);
  /** The large title has gone under it: the small one takes over. */
  const [scrolled, setScrolled] = useState(false);
  const hasHero = !!hero;

  useEffect(() => {
    if (!bar || typeof IntersectionObserver === 'undefined') return;
    // The bar's real height: a notch makes it taller.
    const height = navigation.current?.offsetHeight ?? 64;
    const watch = (el: Element | null, line: number, gone: (gone: boolean) => void) => {
      if (!el) return undefined;
      const io = new IntersectionObserver(([e]) => gone(!(e?.isIntersecting ?? true)), { rootMargin: `-${line}px 0px 0px 0px` });
      io.observe(el);
      return io;
    };
    const watching = [watch(start.current, height - 4, setCovers), watch(sentinel.current, height + 8, setScrolled)];
    return () => watching.forEach((io) => io?.disconnect());
  }, [bar, hasHero]);

  return (
    <>
      {bar ? (
      <div ref={navigation} className={cx('bar-bleed sticky top-0 z-20 pt-safe transition-colors transition-base', covers || scrolled ? 'glass glass-bar border-b border-border' : 'border-b border-transparent')}>
        {/* Both sides are at least as wide as their buttons; the title is centred while there is room and never goes under them. */}
        <div className="flex h-16 items-center gap-3 px-3 md:px-6">
          <div className="flex min-w-max flex-1 items-center">
            {onBack ? (
              <button
                type="button"
                onClick={onBack}
                aria-label={backLabel}
                className="tap flex h-12 items-center gap-1.5 rounded-pill pl-1.5 pr-4 text-accent outline-focus active:opacity-60 focus-visible:outline-2"
              >
                <Icon name="back" size="lg" />
                {/* Phones: the arrow alone once the title is beside it. */}
                <span aria-hidden="true" className={cx('font-display text-lg', scrolled && 'max-md:hidden')}>
                  {backLabel}
                </span>
              </button>
            ) : null}
          </div>
          <p
            aria-hidden="true"
            className={cx(
              'pointer-events-none min-w-0 truncate text-center font-display text-lg text-fg transition-opacity transition-base',
              scrolled ? 'opacity-100' : 'opacity-0',
            )}
          >
            {title}
          </p>
          <div className="flex min-w-max flex-1 items-center justify-end gap-2">{actions}</div>
        </div>
      </div>
      ) : (
        <div aria-hidden="true" className="pt-safe pb-6 md:pb-8" />
      )}
      <div ref={start} aria-hidden="true" />
      {hero ? (
        <header className="relative">
          {/* At the foot of the name, not the hero's bottom: the small title takes over after a short scroll however tall the hero is. */}
          <div ref={sentinel} aria-hidden="true" className="absolute top-12" />
          {hero}
        </header>
      ) : (
      <header className="px-5 pb-5 pt-1 md:px-8 lg:pt-6">
        {eyebrow ? <p className="ch-caps mb-2 text-xs text-accent">{eyebrow}</p> : null}
        <h1 className={cx('font-display text-4xl ch-head leading-tight tracking-tight text-fg transition-opacity transition-base md:text-5xl', bar && scrolled && 'opacity-0')}>{title}</h1>
        <div ref={sentinel} aria-hidden="true" />
        {subtitle ? <p className="mt-2 text-base text-fg-muted">{subtitle}</p> : null}
      </header>
      )}
    </>
  );
}

/** A round icon button for the navigation bar. */
export function BarButton({ icon, label, onClick, badge }: { icon: Parameters<typeof Icon>[0]['name']; label: string; onClick: () => void; badge?: boolean }) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-label={label}
      className="tap relative flex size-12 items-center justify-center rounded-round bg-surface text-fg ring-1 ring-border outline-focus active:scale-95 focus-visible:outline-2"
    >
      <Icon name={icon} size="lg" />
      {badge ? <span aria-hidden="true" className="absolute right-2 top-2 size-2.5 rounded-round bg-accent ring-2 ring-bg" /> : null}
    </button>
  );
}
