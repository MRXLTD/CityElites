import type { ReactNode } from 'react';
import { cx } from '../cx';
import { MarkIcon } from './LogoMark';

export interface AvatarProps {
  /** Used for the image alt text and for the initials fallback. */
  name: string;
  src?: string;
  /** `xl` = the top of a phone's profile without a photo. */
  /** `chat`: on a conversation's photo. */
  size?: 'chat' | 'xs' | 'sm' | 'md' | 'lg' | 'xl';
  /** A City Elite member: the logo's crown in a bubble at the top right, everywhere (user decisions 2026-12-23; no ring: 2026-12-24). */
  elite?: boolean;
  className?: string;
}

/** Always a full circle, in every theme; only the top of a profile on a wide screen is a square (ProfileSquare). */
const sizes = {
  chat: 'size-9 text-xs',
  xs: 'size-9 text-xs md:size-12 md:text-sm',
  sm: 'size-12 text-sm',
  md: 'size-16 text-lg',
  lg: 'size-28 text-3xl md:size-36 md:text-4xl',
  xl: 'size-28 text-3xl',
} as const;

const bubbles = { chat: 'size-4', xs: 'size-4 md:size-5', sm: 'size-5', md: 'size-6', lg: 'size-8 md:size-9', xl: 'size-8' } as const;
const crowns = { chat: 'size-2.5', xs: 'size-2.5 md:size-3', sm: 'size-3', md: 'size-3.5', lg: 'size-5 md:size-5.5', xl: 'size-5' } as const;
/* On the edge of the circle: the larger the photo, the further in from its corner. */
const corners = { chat: '-right-0.5 -top-0.5', xs: '-right-0.5 -top-0.5', sm: '-right-0.5 -top-0.5', md: '-right-0.5 -top-0.5', lg: 'right-0 top-0 md:right-0.5 md:top-0.5', xl: 'right-0 top-0' } as const;

export const initials = (name: string) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() ?? '')
    .join('');

function Photo({ name, src, className }: Pick<AvatarProps, 'name' | 'src' | 'className'>) {
  return src ? (
    <img src={src} alt={name} className={cx('shrink-0 rounded-round object-cover ring-1 ring-border', className)} />
  ) : (
    <span
      role="img"
      aria-label={name}
      className={cx('inline-flex shrink-0 items-center justify-center rounded-round bg-surface-raised font-display ch-head text-fg ring-1 ring-border', className)}
    >
      {initials(name)}
    </span>
  );
}

export function Avatar({ name, src, size = 'md', elite, className }: AvatarProps) {
  if (!elite) return <Photo name={name} src={src} className={cx(sizes[size], className)} />;
  return (
    <span data-elite="" className={cx('relative inline-flex shrink-0 rounded-round', sizes[size], className)}>
      <Photo name={name} src={src} className="size-full" />
      <Crown className={cx(corners[size], bubbles[size])} mark={crowns[size]} />
    </span>
  );
}

function Crown({ className, mark }: { className: string; mark: string }) {
  return (
    <span aria-hidden="true" className={cx('absolute flex items-center justify-center rounded-round ch-elite-bubble ring-2 ring-bg', className)}>
      <MarkIcon className={mark} />
    </span>
  );
}

/** On a photo that is no Avatar: at the top right of the element around it. */
export function CrownBubble({ size = 'md' }: { size?: 'sm' | 'md' }) {
  return size === 'sm' ? <Crown className="-right-1.5 -top-1.5 size-5" mark="size-3" /> : <Crown className="-right-2 -top-2 size-8" mark="size-5" />;
}

/**
 * Two photos as one: a large rounded square and a small round one at its corner
 * (a conversation: the creator and the invitation, or the invitation and the brand).
 */
export function PhotoPair({ large, small }: { large: { name: string; src?: string | null; elite?: boolean }; small: { name: string; src?: string | null } }) {
  return (
    <span data-elite={large.elite ? '' : undefined} className="relative size-18 shrink-0">
      {large.src ? <img src={large.src} alt="" loading="lazy" className="size-full rounded-md object-cover" /> : <span aria-hidden="true" className="flex size-full items-center justify-center rounded-md bg-surface-raised font-display text-xl text-fg-muted">{initials(large.name)}</span>}
      {large.elite ? <Crown className="-right-1.5 -top-1.5 size-6" mark="size-3.5" /> : null}
      <span aria-hidden="true" className="absolute -bottom-1.5 -right-2.5 flex rounded-round bg-surface p-0.5">
        <Photo name={small.name} src={small.src ?? undefined} className={sizes.chat} />
      </span>
    </span>
  );
}

/**
 * The photo at the top of a profile on tablets and desktops: a rounded square,
 * the only photo of a person that is not a circle (user decision 2026-12-26).
 * Without photos it has the initials. `previews` lie on its foot. It grows with
 * long words beside it, so both begin and end on the same lines (U).
 */
export function ProfileSquare({ name, elite, photos, previews, className }: { name: string; elite?: boolean; photos?: ReactNode; previews?: ReactNode; className?: string }) {
  return (
    <span data-elite={elite ? '' : undefined} className={cx('relative block min-h-56 w-56 shrink-0 xl:min-h-78 xl:w-78', className)}>
      <span className="absolute inset-0 flex items-center justify-center overflow-hidden rounded-lg bg-surface-raised font-display ch-head text-4xl text-fg shadow-lg ring-1 ring-border">
        {photos ?? <span role="img" aria-label={name}>{initials(name)}</span>}
      </span>
      {previews ? <span className="pointer-events-none absolute inset-x-0 bottom-3 flex justify-center">{previews}</span> : null}
      {elite ? <Crown className="-right-2.5 -top-2.5 size-9 xl:size-10" mark="size-5.5 xl:size-6" /> : null}
    </span>
  );
}
