import { t, wordmarkParts } from '@collabhub/i18n';
import { Button, HeaderGlass, Icon, Wordmark, cx, dissolve } from '@collabhub/ui';
import { useEffect, useRef, useState, type MouseEvent, type ReactNode } from 'react';
import { ARTWORK } from '../folds';
import { LanguageButton, hasLanguages } from '../language';
import { useMe } from '../session';
import { OPENING_PHOTOS } from './blocks';

/** The public pages, in menu order. */
export const SITE_PAGES = [
  { key: 'home', path: '/' },
  { key: 'download', path: '/download' },
  { key: 'how', path: '/how-it-works' },
  { key: 'about', path: '/about' },
  { key: 'contact', path: '/contact' },
] as const;

export type SitePage = (typeof SITE_PAGES)[number]['key'];

/** Linked from the footer, the sign-up forms and Privacy & security; not in the menu. */
export const LEGAL_PAGES = [
  { key: 'terms', path: '/terms' },
  { key: 'privacy', path: '/privacy' },
] as const;

export type LegalPage = (typeof LEGAL_PAGES)[number]['key'];

export interface SiteNav {
  /** Moves inside the app (links stay real links for new tabs and crawlers). */
  onNavigate: (path: string) => void;
  onJoin: () => void;
  onJoinBrand: () => void;
  onLogin: () => void;
}

/** Kept here, so the browser keeps them ready. */
const fetched: HTMLImageElement[] = [];

/** Once a page has settled, fetches the photos the others open on, so a page change dissolves into a finished page. */
function useOpeningPhotos() {
  useEffect(() => {
    const saves = (navigator as Navigator & { connection?: { saveData?: boolean } }).connection?.saveData;
    if (fetched.length || saves) return;
    const later = window.setTimeout(() => {
      for (const src of Object.values(OPENING_PHOTOS)) {
        const img = new Image();
        img.fetchPriority = 'low';
        img.src = src;
        fetched.push(img);
      }
    }, 600);
    return () => window.clearTimeout(later);
  }, []);
}

/** A real link that navigates inside the app on a plain click. */
function SiteLink({ path, onNavigate, className, current, children }: { path: string; onNavigate: (path: string) => void; className?: string; current?: boolean; children: ReactNode }) {
  const click = (e: MouseEvent<HTMLAnchorElement>) => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    onNavigate(path);
  };
  return (
    <a href={path} onClick={click} aria-current={current ? 'page' : undefined} className={className}>
      {children}
    </a>
  );
}

/**
 * The frame of every public page: the top menu (clear over the hero, then the
 * page fades out behind it), the page, the closing call to join and the
 * footer. Below desktop the menu folds into a full-screen index of the pages.
 */
export function SiteLayout({ current, nav, children, cta = true }: { current: SitePage | LegalPage; nav: SiteNav; children: ReactNode; cta?: boolean }) {
  const me = useMe();
  const member = !!me.data;
  const [scrolled, setScrolled] = useState(false);
  const [open, setOpen] = useState(false);
  const closeRef = useRef<HTMLButtonElement>(null);
  const menuButtonRef = useRef<HTMLButtonElement>(null);
  useOpeningPhotos();

  const showMenu = (on: boolean) => dissolve(() => setOpen(on));
  // From the open menu to another page: the menu itself dissolves into it (it goes with the page it belongs to).
  const fromMenu = (path: string) => (SITE_PAGES.find((p) => p.key === current)?.path === path ? showMenu(false) : nav.onNavigate(path));

  useEffect(() => {
    const on = () => setScrolled(window.scrollY > 8);
    on();
    window.addEventListener('scroll', on, { passive: true });
    return () => window.removeEventListener('scroll', on);
  }, []);

  // The open menu holds the page still, closes on Escape and gives focus back to its button.
  useEffect(() => {
    if (!open) return;
    const opener = menuButtonRef.current;
    const prev = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    closeRef.current?.focus();
    const key = (e: KeyboardEvent) => e.key === 'Escape' && dissolve(() => setOpen(false));
    window.addEventListener('keydown', key);
    return () => {
      document.body.style.overflow = prev;
      window.removeEventListener('keydown', key);
      opener?.focus();
    };
  }, [open]);

  const actions = member ? (
    <Button size="site" className="whitespace-nowrap" onClick={() => nav.onNavigate('/')}>
      {t('site.openApp')}
    </Button>
  ) : (
    <>
      <Button variant="quiet" size="site" className={cx('whitespace-nowrap', hasLanguages() && 'max-lg:px-4!')} onClick={nav.onLogin}>
        {t('auth.submit')}
      </Button>
    </>
  );

  return (
    <div className="bg-backdrop min-h-dvh text-fg">
      <header className="sticky top-0 z-30 pt-safe">
        <HeaderGlass shown={scrolled} />
        <div className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-5 md:px-8 lg:h-20">
          <SiteLink path="/" onNavigate={nav.onNavigate} className="ch-menu-logo shrink-0 outline-focus focus-visible:outline-2">
            <Wordmark {...wordmarkParts()} />
          </SiteLink>

          {/* Desktop: the pages in the middle, numbered like an index; the current one carries the accent bar. */}
          <nav aria-label={t('site.nav.label')} className="hidden lg:block">
            <ul className="flex items-center gap-1">
              {SITE_PAGES.map((p, i) => {
                const here = p.key === current;
                return (
                  <li key={p.key}>
                    <SiteLink
                      path={p.path}
                      onNavigate={nav.onNavigate}
                      current={here}
                      className={cx(
                        'group relative flex items-baseline gap-1.5 px-3 py-3 ch-caps text-xs outline-focus transition-colors transition-base focus-visible:outline-2',
                        here ? 'text-fg' : 'text-fg-muted hover:text-fg',
                      )}
                    >
                      <span aria-hidden="true" className={cx('font-display text-2xs tabular-nums', here ? 'text-accent' : 'text-fg-subtle group-hover:text-accent')}>
                        0{i + 1}
                      </span>
                      {t(`site.nav.${p.key}`)}
                      <span aria-hidden="true" className={cx('absolute inset-x-3 bottom-1.5 h-0.5 origin-left bg-action transition-transform transition-base', here ? 'ch-site-here scale-x-100' : 'scale-x-0 group-hover:scale-x-50')} />
                    </SiteLink>
                  </li>
                );
              })}
            </ul>
          </nav>

          <div className="flex items-center gap-2">
            {actions}
            {member ? null : <LanguageButton />}
            <button
              ref={menuButtonRef}
              type="button"
              aria-label={t('site.menu')}
              aria-expanded={open}
              aria-controls="site-menu"
              onClick={() => showMenu(true)}
              className="tap flex size-12 items-center justify-center rounded-round text-fg ring-1 ring-border outline-focus focus-visible:outline-2 lg:hidden"
            >
              <Icon name="menu" className="text-accent" />
            </button>
          </div>
        </div>
      </header>

      {/* Phones and tablets: a full-screen index of the pages in the display face. */}
      {open ? (
        <div id="site-menu" role="dialog" aria-modal="true" aria-label={t('site.menu')} className="glass glass-bar fixed inset-0 z-50 flex flex-col overflow-y-auto pt-safe pb-safe lg:hidden">
          <div className="flex h-16 shrink-0 items-center justify-between px-5 md:px-8">
            <SiteLink path="/" onNavigate={fromMenu} className="outline-focus focus-visible:outline-2">
              <Wordmark {...wordmarkParts()} />
            </SiteLink>
            <button
              ref={closeRef}
              type="button"
              aria-label={t('site.closeMenu')}
              onClick={() => showMenu(false)}
              className="tap flex size-12 items-center justify-center rounded-round text-fg ring-1 ring-border outline-focus focus-visible:outline-2"
            >
              <Icon name="close" />
            </button>
          </div>
          <nav aria-label={t('site.nav.label')} className="flex flex-1 flex-col justify-center px-5 py-8 md:px-8">
            <ul className="flex flex-col">
              {SITE_PAGES.map((p, i) => {
                const here = p.key === current;
                return (
                  <li key={p.key} className="border-b border-border">
                    <SiteLink
                      path={p.path}
                      onNavigate={fromMenu}
                      current={here}
                      className={cx('flex items-baseline gap-4 py-5 outline-focus focus-visible:outline-2', here ? 'text-accent' : 'text-fg')}
                    >
                      <span aria-hidden="true" className="font-display text-sm tabular-nums text-fg-subtle">0{i + 1}</span>
                      <span className="font-display ch-head text-4xl leading-none md:text-5xl">{t(`site.nav.${p.key}`)}</span>
                      {here ? <Icon name="arrow" className="ml-auto self-center" /> : null}
                    </SiteLink>
                  </li>
                );
              })}
            </ul>
          </nav>
          <div className="flex flex-col gap-3 px-5 pb-8 md:px-8">
            {member ? (
              <Button size="lg" onClick={() => nav.onNavigate('/')}>{t('site.openApp')}</Button>
            ) : (
              <Button size="lg" onClick={nav.onLogin}>{t('site.login')}</Button>
            )}
          </div>
        </div>
      ) : null}

      <main className="ch-site-page">{children}</main>

      {cta && !member ? (
        <section className="mx-auto max-w-7xl px-5 pb-20 md:px-8">
          {/* The lime artwork behind, covering the block (user decision 2026-12-19), black words on it. */}
          <div className="on-lime relative isolate flex flex-col items-start gap-6 overflow-hidden rounded-xl bg-cover bg-center p-8 md:flex-row md:items-end md:justify-between md:p-12" style={{ backgroundImage: ARTWORK }}>
            <div className="flex max-w-xl flex-col gap-4">
              <h2 className="font-display ch-head text-4xl leading-none md:text-6xl">{t('site.ctaTitle')}</h2>
              <p className="text-fg-muted">{t('site.ctaBody')}</p>
            </div>
            <div className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
              <Button variant="quiet" className="on-lime-button whitespace-nowrap" onClick={nav.onJoin}>{t('site.joinCreator')}</Button>
              <Button variant="quiet" className="on-lime-button whitespace-nowrap" onClick={nav.onJoinBrand}>{t('site.joinBrand')}</Button>
            </div>
          </div>
        </section>
      ) : null}

      <footer className="border-t border-border bg-surface pb-safe">
        <div className="mx-auto grid max-w-7xl gap-10 px-5 py-12 md:grid-cols-4 md:px-8">
          <div className="flex flex-col gap-4 md:col-span-2">
            <SiteLink path="/" onNavigate={nav.onNavigate} className="w-fit outline-focus focus-visible:outline-2">
              <Wordmark {...wordmarkParts()} />
            </SiteLink>
            <p className="max-w-sm text-xs text-fg-muted">{t('landing.footer')}</p>
          </div>
          <nav aria-label={t('site.footerExplore')} className="flex flex-col gap-3">
            <span className="ch-caps text-2xs text-fg-subtle">{t('site.footerExplore')}</span>
            {SITE_PAGES.map((p) => (
              <SiteLink key={p.key} path={p.path} onNavigate={nav.onNavigate} current={p.key === current} className={cx('w-fit text-sm outline-focus hover:text-fg focus-visible:outline-2', p.key === current ? 'text-fg' : 'text-fg-muted')}>
                {t(`site.nav.${p.key}`)}
              </SiteLink>
            ))}
          </nav>
          {member ? null : (
            <div className="flex flex-col gap-3">
              <span className="ch-caps text-2xs text-fg-subtle">{t('site.footerJoin')}</span>
              <button type="button" onClick={nav.onJoin} className="w-fit text-left text-sm text-fg-muted outline-focus hover:text-fg focus-visible:outline-2">{t('site.joinCreator')}</button>
              <button type="button" onClick={nav.onJoinBrand} className="w-fit text-left text-sm text-fg-muted outline-focus hover:text-fg focus-visible:outline-2">{t('site.joinBrand')}</button>
              <button type="button" onClick={nav.onLogin} className="w-fit text-left text-sm text-fg-muted outline-focus hover:text-fg focus-visible:outline-2">{t('site.login')}</button>
            </div>
          )}
        </div>
        {/* Who runs the site has to be on it (UK company law). */}
        <div className="mx-auto flex max-w-7xl flex-col gap-4 border-t border-border px-5 py-6 text-xs text-fg-muted md:flex-row md:items-start md:justify-between md:gap-10 md:px-8">
          <p className="max-w-2xl">
            <span className="block">{t('site.copyright')}</span>
            <span className="mt-1 block">{t('site.company')}</span>
          </p>
          <nav aria-label={t('site.footerLegal')} className="flex shrink-0 gap-6">
            {LEGAL_PAGES.map((p) => (
              <SiteLink key={p.key} path={p.path} onNavigate={nav.onNavigate} current={p.key === current} className={cx('outline-focus hover:text-fg focus-visible:outline-2', p.key === current && 'text-fg')}>
                {t(`legal.${p.key}`)}
              </SiteLink>
            ))}
          </nav>
        </div>
      </footer>
    </div>
  );
}
