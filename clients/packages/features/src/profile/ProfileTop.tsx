import { t } from '@collabhub/i18n';
import { Avatar, Icon, Pill, cx } from '@collabhub/ui';
import { useEffect, useRef } from 'react';
import { countLine, isPlatform, platformName, platformUrl, replyShort, shortCount } from '../format';
import { isTop } from '../standing';
import type { useProfile } from './queries';

type Profile = NonNullable<ReturnType<typeof useProfile>['data']>;

/**
 * Phones: the photo fills the top of the page and sinks into it below the name.
 * It stays where it is while the page moves over it, and is blurred more and
 * more on the way, as Discover's map fades (user decisions 2026-12-26).
 */
export function ProfileCover({ src }: { src: string }) {
  const cover = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const el = cover.current;
    if (!el) return;
    let frame = 0;
    const follow = () => {
      frame = 0;
      // It darkens over the first half of the photo; the blur takes all of it and hardly
      // shows at first, so that the face stays a face for a while (user decision 2026-12-26).
      const moved = Math.max(0, window.scrollY / Math.max(1, el.offsetHeight));
      el.style.setProperty('--ch-cover-depth', Math.min(1, moved * 2).toFixed(3));
      el.style.setProperty('--ch-cover-blur', (Math.min(1, moved) ** 1.5).toFixed(3));
    };
    const onScroll = () => { frame ||= requestAnimationFrame(follow); };
    follow();
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', onScroll);
    return () => {
      cancelAnimationFrame(frame);
      window.removeEventListener('scroll', onScroll);
      window.removeEventListener('resize', onScroll);
    };
  }, []);

  return (
    <div aria-hidden="true" className="pointer-events-none sticky top-0 h-0 md:hidden">
      <div ref={cover} className="ch-cover bar-bleed absolute inset-x-0 top-0 overflow-hidden">
        {/* A blur lets the edges go: the same photo, already blurred, lies under them. */}
        <img src={src} alt="" className="ch-cover-under absolute inset-0 size-full object-cover" />
        <img src={src} alt="" className="ch-cover-photo absolute inset-0 size-full object-cover" />
        <div className="ch-cover-dim absolute inset-0 bg-bg" />
      </div>
    </div>
  );
}

/**
 * Who it is, two ways (user decision 2026-12-26). Phones: the big photo
 * (`ProfileCover`) with the name standing on it, the numbers in a row below.
 * Tablets and desktop: a round photo, and beside it the words with the numbers
 * in one row below them. Without a photo a phone shows the round one with the initials.
 */
export function ProfileTop({ p, guest, onPhoto }: { p: Profile; guest?: boolean; onPhoto: () => void }) {
  const brand = p.type === 'brand';
  const top = isTop(p.standing.badge);
  const status = p.standing.label;
  const cities = p.locations?.cities.length ?? 0;
  const place = [`@${p.username}`, p.place, p.locations && p.locations.count > Math.max(1, cities) ? countLine(p.locations.count, 'profile.locationsOne', 'profile.locationsMany') : null];
  // The count and a reply bound; never a score (a brand's stars excepted, user decision 2026-12-25).
  const facts: { label: string; value: string; only?: 'wide'; seal?: boolean }[] = [
    // On a phone the status stands on the photo. Brands have none while brand statuses are off (user decision 2026-12-23).
    ...(status ? [{ label: t('standing.title'), value: status, only: 'wide' as const, seal: top }] : []),
    ...(brand ? [{ label: t('rating.brand'), value: p.rating?.label ?? t('rating.brandNew') }] : []),
    { label: t('standing.collaborations'), value: p.standing.completed.toLocaleString('en-GB') },
    { label: t('standing.replies'), value: replyShort(p.reply_minutes) },
    ...(brand ? [] : [{ label: t('standing.audience'), value: shortCount(p.audience ?? 0) }]),
  ];

  return (
    <div className={cx('relative flex flex-col px-5 md:flex-row md:items-center xl:items-end md:gap-6 md:px-8 xl:gap-8', guest ? 'ch-cover-guest md:pt-6' : 'md:pt-4 xl:pt-0')}>
      <button
        type="button"
        aria-label={p.is_me ? t('profile.changePhoto') : t('profile.viewPhoto', { name: p.name })}
        disabled={!p.is_me && !p.image_url}
        onClick={onPhoto}
        className={cx('shrink-0 rounded-round outline-focus focus-visible:outline-2', p.image_url ? 'ch-cover-room max-md:w-full max-md:rounded-lg' : 'max-md:mb-4 max-md:mt-2 max-md:self-start')}
      >
        <Avatar name={p.name} src={p.image_url ?? undefined} size="xl" elite={top} className={cx('shadow-lg', p.image_url && 'max-md:hidden')} />
      </button>
      <div className="flex min-w-0 flex-1 flex-col items-start">
        {status ? (
          <Pill tone={top ? 'elite' : 'status'} className="mb-3 gap-1.5 md:hidden">
            {top ? <Icon name="logo" size="xs" /> : null}
            {status}
          </Pill>
        ) : null}
        {/* The bar's buttons float at the right: on a wide screen a long name keeps clear of them, on a tablet it begins below. */}
        <h1 data-page-title="" className={cx('max-w-full font-display ch-head leading-none tracking-tight break-words text-fg', !guest && 'xl:pr-64', p.name.length > 18 ? 'text-4xl' : 'text-5xl')}>{p.name}</h1>
        {p.real_name ? <p className="mt-1.5 max-w-full text-lg break-words text-fg">{t('profile.realName', { name: p.real_name })}</p> : null}
        <p className="mt-1.5 max-w-full text-base break-words text-fg-muted">{place.filter(Boolean).join(' · ')}</p>
        {/* Niches as one quiet line, not pills (user decision 2026-12-18: pills take too much room). */}
        {p.niches.length ? <p className="ch-caps mt-3 text-2xs text-fg-muted">{p.niches.join(' · ')}</p> : null}
        {brand ? <Pill tone="status" className="mt-4">{countLine(p.open_invitations ?? 0, 'profile.openOne', 'profile.openMany', 'profile.openNone')}</Pill> : null}
        {!brand && p.socials.length ? <Socials socials={p.socials as Social[]} /> : null}
        {/* One row on every screen; beside the menu a line stands above it (user decision 2026-12-26). */}
        <ul aria-label={t('standing.title')} className="mt-5 flex w-full justify-between gap-3 md:justify-start md:gap-6 md:border-t md:border-border md:pt-5 lg:gap-8 xl:gap-11">
          {facts.map((x) => (
            <li key={x.label} className={cx('flex min-w-0 flex-col gap-1.5', x.only === 'wide' && 'max-md:hidden')}>
              <span className="ch-caps text-2xs text-fg-muted">{x.label}</span>
              {/* Only City Elite stands out: accent with the logo's crown (user decision 2026-12-23). */}
              <span className={cx('flex items-center gap-1.5 whitespace-nowrap font-display text-xl leading-none tracking-tight', x.seal ? 'text-accent' : 'text-fg')}>
                {x.seal ? <Icon name="logo" size="sm" /> : null}
                {x.value}
              </span>
            </li>
          ))}
        </ul>
      </div>
    </div>
  );
}

type Social = { platform: string; username: string; followers: number };

/**
 * A creator's platforms on one line, however many there are and however narrow
 * the page: the icon and its count (rounded, see shortCount). What stands in it
 * decides the size of the letters (`.ch-accounts`; user decision 2026-12-26).
 */
function Socials({ socials }: { socials: Social[] }) {
  const letters = socials.reduce((n, x) => n + shortCount(x.followers).replace('.', '').length, 0);
  return (
    <div className="ch-accounts mt-3 w-full md:mt-2" style={{ '--ch-accounts-count': socials.length, '--ch-accounts-letters': letters } as React.CSSProperties}>
      <ul aria-label={t('standing.audience')}>
        {socials.map((x) => {
          const url = platformUrl(x.platform, x.username);
          const label = t('profile.socialLabel', { platform: platformName(x.platform), handle: x.username, count: shortCount(x.followers) });
          const body = (
            <>
              {isPlatform(x.platform) ? <Icon name={x.platform} className="text-fg-muted" /> : <span className="ch-caps text-fg-muted">{x.platform}</span>}
              <span className="font-display leading-none tracking-tight text-fg">{shortCount(x.followers)}</span>
            </>
          );
          return (
            <li key={x.platform}>
              {url ? (
                <a href={url} target="_blank" rel="noopener noreferrer" aria-label={label} className="flex h-11 items-center outline-focus hover:text-accent focus-visible:outline-2">
                  {body}
                </a>
              ) : (
                <span aria-label={label} className="flex h-11 items-center">{body}</span>
              )}
            </li>
          );
        })}
      </ul>
    </div>
  );
}
