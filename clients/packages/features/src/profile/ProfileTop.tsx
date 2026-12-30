import { en, t } from '@collabhub/i18n';
import { Avatar, Icon, PhotoDots, Pill, ProfileSquare, Rating, Strip, WaySteps, cx } from '@collabhub/ui';
import { useEffect, useRef, type ReactNode } from 'react';
import { countLine, isPlatform, platformName, platformUrl, replyShort, shortCount } from '../format';
import { isTop } from '../standing';
import type { useProfile } from './queries';

type Profile = NonNullable<ReturnType<typeof useProfile>['data']>;

/**
 * Phones: the photo fills the top of the page and sinks into it below the name.
 * It stays where it is while the page moves over it, and is blurred more and
 * more on the way, as Discover's map fades (user decisions 2026-12-26). Several
 * photos lie side by side: the strip in ProfileTop says where they are (`place`).
 */
export function ProfileCover({ photos, place }: { photos: string[]; place: React.RefObject<((at: number) => void) | null> }) {
  const cover = useRef<HTMLDivElement>(null);
  useEffect(() => {
    place.current = (at) => cover.current?.style.setProperty('--ch-cover-at', at.toFixed(4));
    return () => { place.current = null; };
  }, [place]);
  useEffect(() => {
    const el = cover.current;
    if (!el) return;
    let frame = 0;
    const follow = () => {
      frame = 0;
      // It sinks into the page's colour, half of the way over the first half of the photo, and
      // is gone before the page has passed it; the blur hardly shows at first, so that the
      // face stays a face for a while (user decisions 2026-12-26).
      const moved = Math.max(0, window.scrollY / Math.max(1, el.offsetHeight));
      el.style.setProperty('--ch-cover-dim', Math.min(1, moved < 0.5 ? moved * 0.9 : 0.45 + (moved - 0.5) * 1.4).toFixed(3));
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
        {['ch-cover-under', 'ch-cover-photo'].map((layer) => (
          <div key={layer} className={cx(layer, 'absolute inset-0')}>
            <div className="ch-cover-track">
              {photos.map((src) => <img key={src} src={src} alt="" className="size-full shrink-0 object-cover" />)}
            </div>
          </div>
        ))}
        <div className="ch-cover-dim absolute inset-0 bg-bg" />
      </div>
    </div>
  );
}

/**
 * Who it is, two ways (user decision 2026-12-26). Phones: the big photo
 * (`ProfileCover`) with the name standing on it, the numbers in a row below.
 * Tablets and desktop: a rounded square with tiny previews of the others on its
 * foot, and beside it the words, both on the same lines above and below; the
 * accounts and the numbers in rows, below both on a tablet, beside the photo on a desktop. Without a photo a phone shows a round one with the initials.
 */
export function ProfileTop({ p, guest, onPhoto, onPlaces, index, onIndex, onMove, onHand }: {
  p: Profile;
  guest?: boolean;
  /** "3 locations" opens their list. */
  onPlaces: () => void;
  /** Tapped: the photo that is open. */
  onPhoto: () => void;
  index: number;
  onIndex: (index: number) => void;
  onMove: (at: number) => void;
  /** Moved by hand: it stops sliding by itself. */
  onHand: () => void;
}) {
  const brand = p.type === 'brand';
  const top = isTop(p.standing.badge);
  const status = p.standing.label;
  const place = [`@${p.username}`, p.place].filter(Boolean).join(' · ');
  // The count and a reply bound; never a score (a brand's stars excepted, user decision 2026-12-25).
  const facts: { label: string; value: ReactNode; only?: 'wide'; seal?: boolean }[] = [
    // On a phone the status stands on the photo. Brands have none while brand statuses are off (user decision 2026-12-23).
    ...(status ? [{ label: t('standing.title'), value: status, only: 'wide' as const, seal: top }] : []),
    ...(brand ? [{ label: t('rating.brand'), value: p.rating?.label ? <Rating value={p.rating.label} /> : t('rating.brandNew') }] : []),
    { label: t('standing.collaborations'), value: p.standing.completed.toLocaleString('en-GB') },
    { label: t('standing.replies'), value: replyShort(p.reply_minutes) },
    // A brand's too, once its accounts are counted (user decision 2026-12-30).
    ...(brand && p.audience === null ? [] : [{ label: t('standing.audience'), value: shortCount(p.audience ?? 0) }]),
  ];

  const photo = (className: string, shown = false) => p.photos.map((x, i) => (
    <button
      key={x.photo_url}
      type="button"
      aria-label={p.photos.length > 1 ? t('profile.photoN', { n: i + 1 }) : p.is_me ? t('account.photo') : t('profile.viewPhoto', { name: p.name })}
      onClick={onPhoto}
      className={cx('block outline-focus focus-visible:outline-2 focus-visible:-outline-offset-4', className)}
    >
      {shown ? <img src={x.photo_url} alt="" draggable={false} className="size-full object-cover" /> : null}
    </button>
  ));
  const dots = { photos: p.photos.map((x) => x.image_url), index, onIndex: (i: number) => { onHand(); onIndex(i); }, photoLabel: (n: number) => t('profile.photoN', { n }) };

  return (
    <div className={cx('ch-profile-top relative flex flex-col px-5 md:gap-x-6 md:px-8 xl:gap-x-8', guest ? 'ch-cover-guest md:pt-6' : 'md:pt-4 xl:pt-0')}>
      {p.photos.length === 0 ? (
        <button
          type="button"
          aria-label={p.is_me ? t('profile.changePhoto') : t('profile.viewPhoto', { name: p.name })}
          disabled={!p.is_me}
          onClick={onPhoto}
          className="ch-profile-photo rounded-round outline-focus focus-visible:outline-2 max-md:mb-4 max-md:mt-2 md:rounded-lg"
        >
          <Avatar name={p.name} size="xl" elite={top} className="shadow-lg md:hidden" />
          <ProfileSquare name={p.name} elite={top} className="max-md:hidden" />
        </button>
      ) : (
        <>
          {/* Phones: nothing but room, in front of the big photo; swiping it moves the photo. */}
          <div className="ch-cover-room relative -mx-5 md:hidden">
            <Strip label={t('profile.photos', { name: p.name })} index={index} onIndex={onIndex} onMove={onMove} onHand={onHand} className="size-full">
              {photo('size-full rounded-lg')}
            </Strip>
            <div className="ch-cover-dots" style={{ '--ch-dots-below': status ? '2.25rem' : undefined } as React.CSSProperties}>
              <PhotoDots kind="photos" {...dots} />
            </div>
          </div>
          <ProfileSquare
            name={p.name}
            elite={top}
            className="ch-profile-photo max-md:hidden"
            photos={
              <Strip pull label={t('profile.photos', { name: p.name })} index={index} onIndex={onIndex} onHand={onHand} className="size-full">
                {photo('size-full', true)}
              </Strip>
            }
            previews={<PhotoDots kind="previews" {...dots} />}
          />
        </>
      )}
      <div className="ch-profile-words flex min-w-0 flex-col items-start">
        {status ? (
          <Pill tone={top ? 'elite' : 'status'} className="mb-3 gap-1.5 md:hidden">
            {top ? <Icon name="logo" size="xs" className="text-brand" /> : null}
            {status}
          </Pill>
        ) : null}
        {/* The bar's buttons float at the right: on a wide screen a long name keeps clear of them, on a tablet it begins below. */}
        <h1 data-page-title="" className={cx('max-w-full font-display ch-head leading-none tracking-tight break-words text-fg', !guest && (brand ? 'xl:pr-44' : 'xl:pr-64'), p.name.length > 18 ? 'text-4xl' : 'text-5xl')}>{p.name}</h1>
        {p.real_name ? <p className="mt-1.5 max-w-full text-lg break-words text-fg">{t('profile.realName', { name: p.real_name })}</p> : null}
        <p className="mt-1.5 max-w-full text-base break-words text-fg-muted">
          {place}
          {p.locations && p.locations.count > 1 ? (
            <>
              {' · '}
              <button type="button" aria-haspopup="dialog" onClick={onPlaces} className="tap text-fg underline decoration-border-strong underline-offset-4 outline-focus focus-visible:outline-2">
                {countLine(p.locations.count, 'profile.locationsOne', 'profile.locationsMany')}
              </button>
            </>
          ) : null}
        </p>
        {/* One line of their own (user decision 2026-12-26). */}
        {p.intro ? <p className="mt-3 max-w-2xl text-lg leading-snug break-words text-fg">{p.intro}</p> : null}
        {/* Niches as one quiet line, not pills (user decision 2026-12-18: pills take too much room). */}
        {p.niches.length ? <p className="ch-caps mt-3 text-2xs text-fg-muted">{p.niches.join(' · ')}</p> : null}
        {brand ? <Pill tone="status" className="mt-4">{countLine(p.open_invitations ?? 0, 'profile.openOne', 'profile.openMany', 'profile.openNone')}</Pill> : null}
      </div>
      <div className="ch-profile-rest min-w-0 md:max-xl:mt-3">
        {p.socials.length ? <Socials socials={p.socials as Social[]} /> : null}
        {/* One row over the whole width on every screen, as the accounts above it (user decision 2026-12-30); beside the menu a line stands above it (2026-12-26). */}
        <ul aria-label={t('standing.title')} className="mt-5 flex w-full justify-between gap-3 md:border-t md:border-border md:pt-5">
          {facts.map((x) => (
            <li key={x.label} className={cx('flex min-w-0 flex-col gap-1.5', x.only === 'wide' && 'max-md:hidden')}>
              <span className="ch-caps text-2xs text-fg-muted">{x.label}</span>
              {/* Only City Elite stands out: our own lime, with the logo's crown (user decisions 2026-12-23 and 30). */}
              <span className={cx('flex items-center gap-1.5 whitespace-nowrap font-display text-xl leading-none tracking-tight', x.seal ? 'text-elite' : 'text-fg')}>
                {x.seal ? <Icon name="logo" size="sm" className="text-brand" /> : null}
                {x.value}
              </span>
            </li>
          ))}
        </ul>
        {/* Theirs alone to see (user decision 2026-12-30). */}
        {p.next_status ? <WaySteps steps={Object.values(en.tier)} {...p.next_status} label={t('standing.way', { status: p.next_status.to })} className="mt-6" /> : null}
      </div>
    </div>
  );
}

type Social = { platform: string; username: string; followers: number | null };

/**
 * Their platforms on one line over the whole width (one or two stand together at
 * its beginning), however narrow the page: the icon and its count (rounded, see shortCount); a
 * brand's not counted yet has the platform's name in its place (five of them only the icons). What stands in it decides the size of the letters
 * (`.ch-accounts`; user decisions 2026-12-26).
 */
function Socials({ socials }: { socials: Social[] }) {
  const words = (x: Social) => (x.followers !== null ? shortCount(x.followers) : socials.length < 5 ? platformName(x.platform) : '');
  const letters = socials.reduce((n, x) => n + words(x).replace('.', '').length, 0);
  return (
    <div className={cx('ch-accounts mt-3 w-full md:mt-2', socials.length < 3 && 'ch-accounts-near')} style={{ '--ch-accounts-count': socials.length, '--ch-accounts-letters': letters } as React.CSSProperties}>
      <ul aria-label={t('profile.accounts')}>
        {socials.map((x) => {
          const url = platformUrl(x.platform, x.username);
          const label = x.followers === null
            ? t('profile.accountLabel', { platform: platformName(x.platform), handle: x.username })
            : t('profile.socialLabel', { platform: platformName(x.platform), handle: x.username, count: shortCount(x.followers) });
          const body = (
            <>
              <span className="ch-account flex items-center">
              {isPlatform(x.platform) ? <Icon name={x.platform} className="text-fg-muted" /> : <span className="ch-caps text-fg-muted">{x.platform}</span>}
              {words(x) ? <span className="font-display leading-none tracking-tight text-fg">{words(x)}</span> : null}
              </span>
              <span className="ch-account-name max-w-full truncate text-fg-muted">@{x.username}</span>
            </>
          );
          return (
            <li key={x.platform}>
              {url ? (
                <a href={url} target="_blank" rel="noopener noreferrer" aria-label={label} className="flex h-12 min-w-6 flex-col justify-center gap-0.5 outline-focus hover:text-accent focus-visible:outline-2">
                  {body}
                </a>
              ) : (
                <span aria-label={label} className="flex h-12 flex-col justify-center gap-0.5">{body}</span>
              )}
            </li>
          );
        })}
      </ul>
    </div>
  );
}
