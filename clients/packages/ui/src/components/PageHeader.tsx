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
 * The iOS navigation bar: a large title that scrolls away and hands over to a
 * compact, blurred bar with the title centred, a back button and actions.
 */
export function PageHeader({ title, subtitle, eyebrow, onBack, backLabel, actions, hero, bar = true }: PageHeaderProps) {
  const sentinel = useRef<HTMLDivElement>(null);
  const navigation = useRef<HTMLDivElement>(null);
  const [scrolled, setScrolled] = useState(false);
  const hasHero = !!hero;

  useEffect(() => {
    const el = sentinel.current;
    if (!el || typeof IntersectionObserver === 'undefined') return;
    // Over to the bar once the title has gone under it (its real height: a notch makes it taller).
    const under = (navigation.current?.offsetHeight ?? 64) + 8;
    const io = new IntersectionObserver(([e]) => setScrolled(!(e?.isIntersecting ?? true)), { rootMargin: `-${under}px 0px 0px 0px` });
    io.observe(el);
    return () => io.disconnect();
  }, [bar, hasHero]);

  return (
    <>
      {bar ? (
      <div ref={navigation} className={cx('bar-bleed sticky top-0 z-20 pt-safe transition-colors transition-base', scrolled ? 'glass glass-bar border-b border-border' : 'border-b border-transparent')}>
        <div className="relative flex h-16 items-center gap-3 px-3 md:px-6">
          <div className="flex min-w-0 flex-1 items-center">
            {onBack ? (
              <button
                type="button"
                onClick={onBack}
                aria-label={backLabel}
                className="tap flex h-12 items-center gap-1.5 rounded-pill pl-1.5 pr-4 text-accent outline-focus active:opacity-60 focus-visible:outline-2"
              >
                <Icon name="back" size="lg" />
                <span aria-hidden="true" className="font-display text-lg">
                  {backLabel}
                </span>
              </button>
            ) : null}
          </div>
          <p
            aria-hidden="true"
            className={cx(
              'pointer-events-none absolute inset-x-28 truncate text-center font-display text-lg text-fg transition-opacity transition-base',
              scrolled ? 'opacity-100' : 'opacity-0',
            )}
          >
            {title}
          </p>
          <div className="flex shrink-0 items-center gap-2">{actions}</div>
        </div>
      </div>
      ) : (
        <div aria-hidden="true" className="pt-safe pb-6 md:pb-8" />
      )}
      {hero ? (
        <header className="relative">
          {/* At the height of the name, not the hero's bottom: the bar takes over after a short scroll however tall the hero is. */}
          <div ref={sentinel} aria-hidden="true" className="absolute top-16" />
          {hero}
        </header>
      ) : (
      <header className="px-5 pb-5 pt-1 md:px-8 lg:pt-6">
        {eyebrow ? <p className="ch-caps mb-2 text-xs text-accent">{eyebrow}</p> : null}
        <h1 className="font-display text-4xl ch-head leading-tight tracking-tight text-fg md:text-5xl">{title}</h1>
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
