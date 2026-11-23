import { t } from '@collabhub/i18n';
import { Button, Icon, Wordmark, cx } from '@collabhub/ui';
import { useEffect, useRef, useState, type MouseEvent, type ReactNode } from 'react';
import { useMe } from '../session';

/** The public pages, in menu order. */
export const SITE_PAGES = [
  { key: 'home', path: '/' },
  { key: 'how', path: '/how-it-works' },
  { key: 'about', path: '/about' },
  { key: 'contact', path: '/contact' },
] as const;

export type SitePage = (typeof SITE_PAGES)[number]['key'];

export interface SiteNav {
  /** Moves inside the app (links stay real links for new tabs and crawlers). */
  onNavigate: (path: string) => void;
  onJoin: () => void;
  onJoinBrand: () => void;
  onLogin: () => void;
}

/** A real link that navigates inside the app on a plain click. */
function SiteLink({ path, onNavigate, className, current, children, onDone }: { path: string; onNavigate: (path: string) => void; className?: string; current?: boolean; children: ReactNode; onDone?: () => void }) {
  const click = (e: MouseEvent<HTMLAnchorElement>) => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    onDone?.();
    onNavigate(path);
  };
  return (
    <a href={path} onClick={click} aria-current={current ? 'page' : undefined} className={className}>
      {children}
    </a>
  );
}

/**
 * The frame of every public page: the top menu (clear over the hero, black
 * glass once the page scrolls), the page, the closing call to join and the
 * footer. Below desktop the menu folds into a full-screen index of the pages.
 */
export function SiteLayout({ current, nav, children, cta = true }: { current: SitePage; nav: SiteNav; children: ReactNode; cta?: boolean }) {
  const me = useMe();
  const member = !!me.data;
  const [scrolled, setScrolled] = useState(false);
  const [open, setOpen] = useState(false);
  const closeRef = useRef<HTMLButtonElement>(null);
  const menuButtonRef = useRef<HTMLButtonElement>(null);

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
    const key = (e: KeyboardEvent) => e.key === 'Escape' && setOpen(false);
    window.addEventListener('keydown', key);
    return () => {
      document.body.style.overflow = prev;
      window.removeEventListener('keydown', key);
      opener?.focus();
    };
  }, [open]);

  const actions = member ? (
    <Button size="sm" className="whitespace-nowrap" onClick={() => nav.onNavigate('/')}>
      {t('site.openApp')}
    </Button>
  ) : (
    <>
      <Button variant="quiet" size="sm" className="whitespace-nowrap" onClick={nav.onLogin}>
        {t('auth.submit')}
      </Button>
      <span className="hidden md:block">
        <Button size="sm" className="whitespace-nowrap" onClick={nav.onJoin}>
          {t('auth.requestMembership')}
        </Button>
      </span>
    </>
  );

  return (
    <div className="bg-backdrop min-h-dvh text-fg">
      <header className={cx('sticky top-0 z-30 border-b pt-safe transition-colors transition-base', scrolled ? 'glass glass-bar border-border' : 'border-transparent')}>
        <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-5 md:px-8 lg:h-20">
          <SiteLink path="/" onNavigate={nav.onNavigate} className="outline-focus focus-visible:outline-2">
            <Wordmark lead={t('app.wordmarkLead')} accent={t('app.wordmarkAccent')} />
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
                      <span aria-hidden="true" className={cx('absolute inset-x-3 bottom-1.5 h-0.5 origin-left bg-accent transition-transform transition-base', here ? 'scale-x-100' : 'scale-x-0 group-hover:scale-x-50')} />
                    </SiteLink>
                  </li>
                );
              })}
            </ul>
          </nav>

          <div className="flex items-center gap-2">
            {actions}
            <button
              ref={menuButtonRef}
              type="button"
              aria-label={t('site.menu')}
              aria-expanded={open}
              aria-controls="site-menu"
              onClick={() => setOpen(true)}
              className="tap flex size-12 items-center justify-center rounded-round text-fg ring-1 ring-border outline-focus focus-visible:outline-2 lg:hidden"
            >
              <Icon name="menu" />
            </button>
          </div>
        </div>
      </header>

      {/* Phones and tablets: a full-screen index of the pages in the display face. */}
      {open ? (
        <div id="site-menu" role="dialog" aria-modal="true" aria-label={t('site.menu')} className="glass glass-bar fixed inset-0 z-50 flex flex-col overflow-y-auto pt-safe pb-safe lg:hidden">
          <div className="flex h-16 shrink-0 items-center justify-between px-5 md:px-8">
            <Wordmark lead={t('app.wordmarkLead')} accent={t('app.wordmarkAccent')} />
            <button
              ref={closeRef}
              type="button"
              aria-label={t('site.closeMenu')}
              onClick={() => setOpen(false)}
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
                      onNavigate={nav.onNavigate}
                      onDone={() => setOpen(false)}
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
              <Button size="lg" onClick={() => { setOpen(false); nav.onNavigate('/'); }}>{t('site.openApp')}</Button>
            ) : (
              <>
                <Button size="lg" onClick={() => { setOpen(false); nav.onJoin(); }}>{t('auth.requestMembership')}</Button>
                <Button size="lg" variant="secondary" arrow={false} onClick={() => { setOpen(false); nav.onLogin(); }}>{t('site.login')}</Button>
              </>
            )}
          </div>
        </div>
      ) : null}

      <main>{children}</main>

      {cta && !member ? (
        <section className="mx-auto max-w-6xl px-5 pb-20 md:px-8">
          <div className="on-action relative isolate flex flex-col items-start gap-6 overflow-hidden rounded-xl bg-action p-8 md:flex-row md:items-end md:justify-between md:p-12">
            <div className="flex max-w-xl flex-col gap-4">
              <h2 className="font-display ch-head text-4xl leading-none md:text-6xl">{t('site.ctaTitle')}</h2>
              <p className="text-fg-muted">{t('site.ctaBody')}</p>
            </div>
            <div className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
              <Button variant="quiet" className="on-action-button whitespace-nowrap" onClick={nav.onJoin}>{t('site.joinCreator')}</Button>
              <Button variant="quiet" className="on-action-button whitespace-nowrap" onClick={nav.onJoinBrand}>{t('site.joinBrand')}</Button>
            </div>
          </div>
        </section>
      ) : null}

      <footer className="border-t border-border pb-safe">
        <div className="mx-auto grid max-w-6xl gap-10 px-5 py-12 md:grid-cols-4 md:px-8">
          <div className="flex flex-col gap-4 md:col-span-2">
            <Wordmark lead={t('app.wordmarkLead')} accent={t('app.wordmarkAccent')} />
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
      </footer>
    </div>
  );
}

/** The opening block of an inner page: eyebrow, large title and lead, over an optional photo that fades into the page. */
export function SiteHero({ eyebrow, title, lead, photo, children }: { eyebrow: string; title: string; lead: string; photo?: string; children?: ReactNode }) {
  return (
    <div className="relative isolate -mt-16 overflow-hidden lg:-mt-20">
      {photo ? (
        <>
          <img src={photo} alt="" aria-hidden="true" className="absolute inset-0 -z-10 size-full object-cover" />
          <div aria-hidden="true" className="absolute inset-0 -z-10 bg-linear-to-r from-bg/95 via-bg/70 to-bg/30" />
          <div aria-hidden="true" className="absolute inset-x-0 bottom-0 -z-10 h-1/2 bg-linear-to-t from-bg to-transparent" />
        </>
      ) : null}
      <section className="mx-auto flex max-w-6xl flex-col items-start gap-6 px-5 pt-32 pb-16 md:px-8 md:pt-40 lg:pt-48 lg:pb-24">
        <span className="flex items-center gap-3 ch-caps text-xs text-accent">
          <span aria-hidden="true" className="h-px w-10 bg-accent" />
          {eyebrow}
        </span>
        <h1 className="max-w-4xl font-display ch-head text-5xl leading-none tracking-tight md:text-7xl">{title}</h1>
        <p className="max-w-2xl text-lg text-fg-muted">{lead}</p>
        {children}
      </section>
    </div>
  );
}

/** A section heading with its number, the way the menu numbers pages. */
export function SectionTitle({ index, title, lead, id }: { index: string; title: string; lead?: string; id?: string }) {
  return (
    <div className="mb-10 flex flex-col gap-3">
      <span aria-hidden="true" className="font-display text-sm tabular-nums text-accent">{index}</span>
      <h2 id={id} className="max-w-3xl font-display ch-head text-3xl md:text-5xl">{title}</h2>
      {lead ? <p className="max-w-2xl text-fg-muted">{lead}</p> : null}
    </div>
  );
}
