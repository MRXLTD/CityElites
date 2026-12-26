import type { ReactNode } from 'react';
import { cx } from '../cx';
import { MarkIcon } from './LogoMark';

export interface AvatarProps {
  /** Used for the image alt text and for the initials fallback. */
  name: string;
  src?: string;
  /** `xl` = the top of a profile, larger beside the menu (user decision 2026-12-26). */
  size?: 'xs' | 'sm' | 'md' | 'lg' | 'xl';
  /** A City Elite member: the logo's crown in a bubble at the top right, everywhere (user decisions 2026-12-23; no ring: 2026-12-24). */
  elite?: boolean;
  /** In place of the one photo: several to swipe through (Strip), in the same circle. */
  photos?: ReactNode;
  className?: string;
}

/** Always a full circle, in every theme. */
const sizes = {
  xs: 'size-9 text-xs md:size-12 md:text-sm',
  sm: 'size-12 text-sm',
  md: 'size-16 text-lg',
  lg: 'size-28 text-3xl md:size-36 md:text-4xl',
  xl: 'size-28 text-3xl md:size-40 md:text-4xl lg:size-48 xl:size-58',
} as const;

const bubbles = { xs: 'size-4 md:size-5', sm: 'size-5', md: 'size-6', lg: 'size-8 md:size-9', xl: 'size-8 md:size-9' } as const;
const crowns = { xs: 'size-2.5 md:size-3', sm: 'size-3', md: 'size-3.5', lg: 'size-5 md:size-5.5', xl: 'size-5 md:size-5.5' } as const;
/* On the edge of the circle: the larger the photo, the further in from its corner. */
const corners = { xs: '-right-0.5 -top-0.5', sm: '-right-0.5 -top-0.5', md: '-right-0.5 -top-0.5', lg: 'right-0 top-0 md:right-0.5 md:top-0.5', xl: 'right-0 top-0 md:right-1.5 md:top-1.5 lg:right-2.5 lg:top-2.5 xl:right-4 xl:top-4' } as const;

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

export function Avatar({ name, src, size = 'md', elite, photos, className }: AvatarProps) {
  const circle = photos ? <span className="flex size-full overflow-hidden rounded-round ring-1 ring-border">{photos}</span> : null;
  if (!elite) return circle ? <span className={cx('flex shrink-0 rounded-round', sizes[size], className)}>{circle}</span> : <Photo name={name} src={src} className={cx(sizes[size], className)} />;
  return (
    <span data-elite="" className={cx('relative inline-flex shrink-0 rounded-round', sizes[size], className)}>
      {circle ?? <Photo name={name} src={src} className="size-full" />}
      <span aria-hidden="true" className={cx('absolute flex items-center justify-center rounded-round bg-accent text-bg ring-2 ring-bg', corners[size], bubbles[size])}>
        <MarkIcon className={crowns[size]} />
      </span>
    </span>
  );
}
