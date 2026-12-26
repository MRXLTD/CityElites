import { t } from '@collabhub/i18n';
import { Icon, Pill, cx, useToast, type IconName } from '@collabhub/ui';
import type { ReactNode } from 'react';
import { useMe } from '../session';
import { SitePlans } from '../plans/SitePlans';
import { OPENING_PHOTOS, PhotoHero, Reveal } from './blocks';
import { SiteLayout, type SiteNav } from './SiteLayout';

/** The app's own page in a store, once the admin has filled it in (Settings → Club rules); the server writes it into the page. */
function storeLink(store: 'ios' | 'android'): string | undefined {
  return document.querySelector<HTMLMetaElement>(`meta[name="store-${store}"]`)?.content || undefined;
}

/** A button as the stores draw theirs: the mark, a small line and the name under it. */
function StoreButton({ icon, small, name, web, href, onClick }: { icon: IconName; small: string; name: string; web?: boolean; href?: string; onClick?: () => void }) {
  const look = cx(
    'tap flex w-full items-center justify-center gap-3 rounded-control px-6 py-3 outline-focus transition-colors transition-base active:opacity-80 focus-visible:outline-2 focus-visible:outline-offset-2',
    // The stores' buttons are black in every theme, like their badges; the web version is ours.
    web ? 'bg-action-gradient text-action-fg shadow-glow' : 'on-dark bg-stage ring-1 ring-inset ring-border-strong hover:ring-accent',
  );
  const body: ReactNode = (
    <>
      <Icon name={icon} size="lg" />
      <span className="flex flex-col items-start text-left">
        <span className="text-2xs">{small}</span>
        <span className="font-display text-lg leading-tight">{name}</span>
      </span>
    </>
  );
  return href ? (
    <a href={href} target="_blank" rel="noreferrer" className={look}>{body}</a>
  ) : (
    <button type="button" onClick={onClick} className={look}>{body}</button>
  );
}

/**
 * /download: a low photo banner and, right under it, the three ways to use the
 * app. The stores' buttons are placeholders until the admin fills in the app's
 * page in each store: they say it is coming, and the web version is ready now.
 * Below them what brands pay for (user decision 2026-12-25).
 */
export function DownloadScreen(nav: SiteNav) {
  const me = useMe();
  const toast = useToast();
  const soon = (device: string) => () => toast.show(t('site.download.soonToast', { device }), 'info');
  const ios = storeLink('ios');
  const android = storeLink('android');
  const ways = [
    { key: 'ios', ready: !!ios, button: <StoreButton icon="appStore" small={t('site.download.iosSmall')} name={t('site.download.iosStore')} href={ios} onClick={soon(t('site.download.ios'))} /> },
    { key: 'android', ready: !!android, button: <StoreButton icon="googlePlay" small={t('site.download.androidSmall')} name={t('site.download.androidStore')} href={android} onClick={soon(t('site.download.android'))} /> },
    { key: 'web', ready: true, button: <StoreButton web icon="globe" small={t('site.download.webSmall')} name={t('site.download.webStore')} onClick={() => (me.data ? nav.onNavigate('/') : nav.onLogin())} /> },
  ] as const;

  return (
    <SiteLayout current="download" nav={nav}>
      <PhotoHero src={OPENING_PHOTOS.download} eyebrow={t('site.download.eyebrow')} title={t('site.download.title')} lead={t('site.download.lead')} />

      {/* Above the photo, which would cover the panel's top hairline. */}
      <section className="relative mx-auto max-w-7xl px-5 pb-24 md:px-8" aria-labelledby="download-options">
        <h2 id="download-options" className="sr-only">{t('site.download.options')}</h2>
        <Reveal>
          <ul className="grid divide-y divide-border overflow-hidden rounded-lg bg-surface ring-1 ring-border lg:grid-cols-3 lg:divide-x lg:divide-y-0">
            {ways.map((w) => (
              <li key={w.key} className="flex flex-col gap-3 p-6 md:p-8">
                <div className="flex items-center justify-between gap-4">
                  <h3 className="font-display text-2xl">{t(`site.download.${w.key}`)}</h3>
                  <Pill tone={w.ready ? 'accent' : 'neutral'}>{t(w.ready ? 'site.download.ready' : 'site.download.soon')}</Pill>
                </div>
                <p className="mb-3 leading-relaxed text-fg-muted">{t(`site.download.${w.key}Body`)}</p>
                <div className="mt-auto">{w.button}</div>
              </li>
            ))}
          </ul>
        </Reveal>
      </section>

      <SitePlans {...nav} />
    </SiteLayout>
  );
}
